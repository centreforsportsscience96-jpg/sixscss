import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { apiGetTableResult, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import {
  countOpenTicketsFromList,
  filterTicketsForViewer,
  isItSupportRole,
  IT_TICKETS_STORAGE_KEY,
  notifyTicketsUpdated,
  readLocalTickets,
} from '../lib/ticketsService';
import {
  Ticket,
  Plus,
  Search,
  CheckCircle2,
  Clock,
  AlertCircle,
  HelpCircle,
  MessageSquare,
  Building2,
  Send,
  ShieldAlert
} from 'lucide-react';

interface ITTicket {
  id: number;
  ticket_number: string;
  subject: string;
  category: 'Hardware' | 'Software' | 'Network' | 'Account' | 'Report Unlock' | 'Other';
  priority: 'Urgent' | 'High' | 'Medium' | 'Low';
  status: 'Open' | 'In Progress' | 'Resolved' | 'Closed';
  submitted_by: string;
  requester_email?: string;
  user_role: string;
  branch_name: string;
  description: string;
  resolution_remarks?: string;
  created_at: string;
  resolved_at?: string;
}

const DEMO_TICKETS: ITTicket[] = [];

export const TicketsView: React.FC = () => {
  const { user, role, activeBranch } = useAuth();
  const isItSupport = isItSupportRole(role);
  const [activeTab, setActiveTab] = useState<'open' | 'my_tickets' | 'resolved'>(
    isItSupportRole(role) ? 'open' : 'my_tickets'
  );
  const [tickets, setTickets] = useState<ITTicket[]>(() => readLocalTickets());
  const [hasLoadedTickets, setHasLoadedTickets] = useState(false);

  useEffect(() => {
    setActiveTab(isItSupport ? 'open' : 'my_tickets');
  }, [isItSupport]);

  // Sync tickets mirror to localStorage & notify IT Support badge listeners
  useEffect(() => {
    if (!hasLoadedTickets) return;
    try {
      localStorage.setItem(IT_TICKETS_STORAGE_KEY, JSON.stringify(tickets));
    } catch (e) {
      console.warn('Error saving tickets to localStorage:', e);
    }
    notifyTicketsUpdated(countOpenTicketsFromList(tickets));
  }, [tickets, hasLoadedTickets]);

  // Load tickets from Supabase it_tickets table on mount (authoritative DB state)
  useEffect(() => {
    let isMounted = true;
    apiGetTableResult<any>('it_tickets', { orderBy: 'id', ascending: false }).then((res) => {
      if (!isMounted) return;
      if (res.success) {
        const formatted: ITTicket[] = res.data.map((r: any) => ({
          id: r.id,
          ticket_number: r.ticket_code || `TCK-2026-${r.id}`,
          subject: r.title || r.subject || 'IT Support Ticket',
          category: r.category || 'Hardware',
          priority: r.priority || 'Medium',
          status: r.status || 'Open',
          submitted_by: r.requester_name || r.submitted_by || 'Staff',
          requester_email: r.requester_email || undefined,
          user_role: r.assigned_to || 'Staff',
          branch_name: r.department || activeBranch?.name || 'Bengaluru - Main High Performance Centre',
          description: r.description || '',
          resolution_remarks: r.resolution_notes || r.resolution_remarks,
          created_at: r.created_at ? new Date(r.created_at).toISOString().replace('T', ' ').substring(0, 16) : new Date().toISOString().substring(0, 16)
        }));
        setTickets(formatted);
        notifyTicketsUpdated(countOpenTicketsFromList(formatted));
      } else {
        const cached = readLocalTickets();
        setTickets(cached);
        notifyTicketsUpdated(countOpenTicketsFromList(cached));
      }
      setHasLoadedTickets(true);
    }).catch((err) => {
      console.warn('Could not fetch tickets from DB:', err);
      if (isMounted) setHasLoadedTickets(true);
    });
    return () => { isMounted = false; };
  }, [activeBranch?.name]);

  const [search, setSearch] = useState('');
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [selectedTicket, setSelectedTicket] = useState<ITTicket | null>(null);
  const [resolveRemarks, setResolveRemarks] = useState('');

  const [newTicket, setNewTicket] = useState({
    subject: '',
    category: 'Hardware' as ITTicket['category'],
    priority: 'Medium' as ITTicket['priority'],
    description: '',
  });

  // Visibility rule:
  // - IT Support dashboard sees all tickets raised by anyone across the clinic.
  // - All other role dashboards see only tickets raised from their own account.
  const visibleBaseTickets = filterTicketsForViewer(tickets, {
    role,
    userName: user?.full_name || user?.name,
    userUsername: (user as any)?.username,
    userEmail: user?.email,
  });

  const filteredTickets = visibleBaseTickets.filter((t) => {
    const matchesSearch =
      t.subject.toLowerCase().includes(search.toLowerCase()) ||
      t.ticket_number.toLowerCase().includes(search.toLowerCase()) ||
      t.submitted_by.toLowerCase().includes(search.toLowerCase());
    const matchesBranch = !activeBranch || activeBranch.id === 0 || t.branch_name === activeBranch.name;

    if (activeTab === 'open') {
      return matchesSearch && matchesBranch && (t.status === 'Open' || t.status === 'In Progress');
    }
    if (activeTab === 'resolved') {
      return matchesSearch && matchesBranch && (t.status === 'Resolved' || t.status === 'Closed');
    }
    // my_tickets: for non-IT roles, shows their active/open raised tickets; for IT Support, shows tickets they personally submitted
    return isItSupport
      ? matchesSearch && matchesBranch && filterTicketsForViewer([t], {
          role: 'Requester',
          userName: user?.full_name || user?.name,
          userUsername: (user as any)?.username,
          userEmail: user?.email,
        }).length > 0
      : matchesSearch && matchesBranch && (t.status === 'Open' || t.status === 'In Progress');
  });

  const handleCreateTicket = async (e: React.FormEvent) => {
    e.preventDefault();
    const ticketNumber = `TCK-2026-${Math.floor(100 + Math.random() * 900)}`;
    const submittedBy = user?.full_name || user?.name || (user as any)?.username || 'Staff User';
    const branchName = activeBranch?.name || 'Bengaluru - Main High Performance Centre';

    const dbRes = await apiInsertRecord<any>('it_tickets', {
      ticket_code: ticketNumber,
      title: newTicket.subject,
      description: newTicket.description,
      category: newTicket.category,
      priority: newTicket.priority,
      status: 'Open',
      requester_name: submittedBy,
      requester_email: user?.email || null,
      department: branchName
    });

    const created: ITTicket = {
      id: dbRes.data?.id ?? Date.now(),
      ticket_number: ticketNumber,
      subject: newTicket.subject,
      category: newTicket.category,
      priority: newTicket.priority,
      status: 'Open',
      submitted_by: submittedBy,
      requester_email: user?.email || undefined,
      user_role: role,
      branch_name: branchName,
      description: newTicket.description,
      created_at: new Date().toISOString().replace('T', ' ').substring(0, 16),
    };
    const nextTickets = [created, ...tickets];
    setTickets(nextTickets);
    setHasLoadedTickets(true);
    notifyTicketsUpdated(countOpenTicketsFromList(nextTickets));
    setIsModalOpen(false);
    setNewTicket({ subject: '', category: 'Hardware', priority: 'Medium', description: '' });
  };

  const handleResolveTicket = (ticketId: number) => {
    const remarks = resolveRemarks || 'Resolved by IT Support Staff.';
    const nextTickets = tickets.map((t) =>
      t.id === ticketId
        ? {
            ...t,
            status: 'Resolved' as const,
            resolution_remarks: remarks,
            resolved_at: new Date().toISOString().replace('T', ' ').substring(0, 16),
          }
        : t
    );
    setTickets(nextTickets);
    setHasLoadedTickets(true);
    notifyTicketsUpdated(countOpenTicketsFromList(nextTickets));
    setSelectedTicket(null);
    setResolveRemarks('');

    // Persist to Supabase it_tickets table
    apiUpdateRecord('it_tickets', ticketId, {
      status: 'Resolved',
      resolution_notes: remarks
    }).catch(err => console.warn('Supabase it_tickets update note:', err));
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
              <Ticket className="w-5 h-5" />
            </span>
            <div>
              <h1 className="text-xl font-black text-slate-800 tracking-tight">IT Support & Technical Helpdesk</h1>
              <p className="text-xs text-slate-500 mt-0.5">
                Raise technical tickets, request report unlock access, track equipment issues, and resolve system anomalies
              </p>
            </div>
          </div>
        </div>

        <button
          onClick={() => setIsModalOpen(true)}
          className="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm shadow-blue-500/20"
        >
          <Plus className="w-4 h-4" />
          Raise Support Ticket
        </button>
      </div>

      {/* KPI Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
          <div>
            <p className="text-3xs uppercase font-bold text-slate-400 tracking-wider">
              {isItSupport ? 'Active Open Queue' : 'My Open Tickets'}
            </p>
            <p className="text-2xl font-black text-amber-600 mt-1">
              {visibleBaseTickets.filter((t) => t.status === 'Open' || t.status === 'In Progress').length}
            </p>
            <p className="text-2xs text-slate-500 mt-0.5">Awaiting resolution</p>
          </div>
          <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
            <Clock className="w-5 h-5" />
          </div>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
          <div>
            <p className="text-3xs uppercase font-bold text-slate-400 tracking-wider">
              {isItSupport ? 'Resolved Tickets' : 'My Resolved Tickets'}
            </p>
            <p className="text-2xl font-black text-emerald-600 mt-1">
              {visibleBaseTickets.filter((t) => t.status === 'Resolved' || t.status === 'Closed').length}
            </p>
            <p className="text-2xs text-slate-500 mt-0.5">Average SLA: 2.4 hours</p>
          </div>
          <div className="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
            <CheckCircle2 className="w-5 h-5" />
          </div>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
          <div>
            <p className="text-3xs uppercase font-bold text-slate-400 tracking-wider">High / Urgent Priority</p>
            <p className="text-2xl font-black text-red-600 mt-1">
              {visibleBaseTickets.filter((t) => (t.priority === 'Urgent' || t.priority === 'High') && t.status !== 'Resolved').length}
            </p>
            <p className="text-2xs text-red-500 font-semibold mt-0.5">Lab hardware & live clinical</p>
          </div>
          <div className="w-10 h-10 rounded-xl bg-red-50 text-red-600 flex items-center justify-center">
            <ShieldAlert className="w-5 h-5" />
          </div>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex border-b border-slate-200 bg-white rounded-t-2xl px-4 pt-3 overflow-x-auto gap-2">
        {isItSupport && (
          <button
            onClick={() => setActiveTab('open')}
            className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
              activeTab === 'open'
                ? 'border-blue-600 text-blue-600'
                : 'border-transparent text-slate-500 hover:text-slate-800'
            }`}
          >
            <Clock className="w-4 h-4" />
            <span>Active Tickets Queue</span>
          </button>
        )}

        <button
          onClick={() => setActiveTab('my_tickets')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'my_tickets'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Ticket className="w-4 h-4" />
          <span>{isItSupport ? 'Submitted by Me' : 'My Raised Tickets'}</span>
        </button>

        <button
          onClick={() => setActiveTab('resolved')}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'resolved'
              ? 'border-emerald-600 text-emerald-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <CheckCircle2 className="w-4 h-4" />
          <span>Resolved History</span>
        </button>
      </div>

      {/* Ticket List Panel */}
      <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
        <div className="relative w-full sm:w-80">
          <Search className="w-4 h-4 absolute left-3 top-3 text-slate-400" />
          <input
            type="text"
            placeholder="Search tickets by ID, title, or submitter..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-full pl-9 pr-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500/20"
          />
        </div>

        <div className="space-y-3">
          {filteredTickets.length === 0 ? (
            <div className="text-center py-10 text-slate-400">
              <Ticket className="w-8 h-8 mx-auto mb-2 opacity-40" />
              <p className="text-xs font-semibold">No tickets found in this tab.</p>
            </div>
          ) : (
            filteredTickets.map((ticket) => (
              <div
                key={ticket.id}
                className="p-5 rounded-2xl border border-slate-200/80 hover:border-blue-200 transition space-y-3"
              >
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div className="flex items-center gap-2 flex-wrap">
                    <span className="font-mono text-xs font-bold text-slate-700 bg-slate-100 px-2 py-0.5 rounded-lg">
                      {ticket.ticket_number}
                    </span>
                    <span
                      className={`text-3xs font-black uppercase tracking-wider px-2.5 py-0.5 rounded-full ${
                        ticket.priority === 'Urgent'
                          ? 'bg-red-100 text-red-700'
                          : ticket.priority === 'High'
                          ? 'bg-amber-100 text-amber-700'
                          : 'bg-blue-100 text-blue-700'
                      }`}
                    >
                      {ticket.priority} Priority
                    </span>
                    <span className="text-3xs font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">
                      {ticket.category}
                    </span>
                    <span className="text-3xs text-slate-500">
                      Branch: <b>{ticket.branch_name}</b>
                    </span>
                  </div>

                  <span
                    className={`text-3xs font-black uppercase tracking-wider px-2.5 py-0.5 rounded-full self-start sm:self-auto ${
                      ticket.status === 'Resolved'
                        ? 'bg-emerald-100 text-emerald-700'
                        : ticket.status === 'In Progress'
                        ? 'bg-blue-100 text-blue-700'
                        : 'bg-amber-100 text-amber-700'
                    }`}
                  >
                    {ticket.status}
                  </span>
                </div>

                <div>
                  <h3 className="text-sm font-bold text-slate-900">{ticket.subject}</h3>
                  <p className="text-xs text-slate-600 mt-1">{ticket.description}</p>
                </div>

                {ticket.resolution_remarks && (
                  <div className="p-3 bg-emerald-50/60 rounded-xl border border-emerald-100 text-xs">
                    <span className="font-bold text-emerald-800">Resolution Remarks: </span>
                    <span className="text-emerald-700">{ticket.resolution_remarks}</span>
                    <p className="text-3xs text-emerald-600 mt-1">Resolved at {ticket.resolved_at}</p>
                  </div>
                )}

                <div className="pt-2 border-t border-slate-100 flex items-center justify-between text-2xs text-slate-500">
                  <span>
                    Reported by <b>{ticket.submitted_by}</b> ({ticket.user_role}) on {ticket.created_at}
                  </span>

                  {isItSupport && ticket.status !== 'Resolved' && (
                    <button
                      onClick={() => setSelectedTicket(ticket)}
                      className="px-3 py-1 bg-emerald-600 text-white rounded-lg text-3xs font-bold uppercase hover:bg-emerald-700 transition"
                    >
                      Resolve Ticket
                    </button>
                  )}
                </div>
              </div>
            ))
          )}
        </div>
      </div>

      {/* Raise Ticket Modal */}
      {isModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-lg w-full p-6 space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="text-sm font-bold text-slate-800">Submit IT Support Helpdesk Ticket</h3>
              <button onClick={() => setIsModalOpen(false)} className="text-slate-400 hover:text-slate-600 text-sm font-bold">✕</button>
            </div>

            <form onSubmit={handleCreateTicket} className="space-y-3">
              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Issue Subject</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Force plate disconnect or Report unlock request"
                  value={newTicket.subject}
                  onChange={(e) => setNewTicket({ ...newTicket, subject: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Issue Category</label>
                  <select
                    value={newTicket.category}
                    onChange={(e) => setNewTicket({ ...newTicket, category: e.target.value as any })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1 bg-white"
                  >
                    <option value="Hardware">Hardware / Equipment</option>
                    <option value="Software">Software / Portal Bug</option>
                    <option value="Report Unlock">Report Unlock Request</option>
                    <option value="Network">Network / Wi-Fi</option>
                    <option value="Account">Account Access / Password</option>
                    <option value="Other">Other</option>
                  </select>
                </div>

                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Urgency Level</label>
                  <select
                    value={newTicket.priority}
                    onChange={(e) => setNewTicket({ ...newTicket, priority: e.target.value as any })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1 bg-white"
                  >
                    <option value="Low">Low - General query</option>
                    <option value="Medium">Medium - Normal operational</option>
                    <option value="High">High - Impeding clinical workflow</option>
                    <option value="Urgent">Urgent - Complete lab downtime</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Detailed Description & Error Details</label>
                <textarea
                  rows={4}
                  required
                  placeholder="Provide details of what happened, device names, or report ID..."
                  value={newTicket.description}
                  onChange={(e) => setNewTicket({ ...newTicket, description: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>

              <div className="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setIsModalOpen(false)}
                  className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 shadow-sm"
                >
                  Submit Ticket
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Resolve Ticket Modal */}
      {selectedTicket && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-md w-full p-6 space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="text-sm font-bold text-slate-800">Resolve Ticket: {selectedTicket.ticket_number}</h3>
              <button onClick={() => setSelectedTicket(null)} className="text-slate-400 hover:text-slate-600 text-sm font-bold">✕</button>
            </div>

            <div className="space-y-3">
              <p className="text-xs text-slate-700"><b>Subject:</b> {selectedTicket.subject}</p>
              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Resolution Remarks / Action Taken</label>
                <textarea
                  rows={3}
                  required
                  placeholder="Explain how the ticket was resolved..."
                  value={resolveRemarks}
                  onChange={(e) => setResolveRemarks(e.target.value)}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>
            </div>

            <div className="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
              <button
                onClick={() => setSelectedTicket(null)}
                className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50"
              >
                Cancel
              </button>
              <button
                onClick={() => handleResolveTicket(selectedTicket.id)}
                className="px-4 py-2 bg-emerald-600 text-white rounded-xl text-xs font-bold hover:bg-emerald-700 shadow-sm"
              >
                Mark as Resolved
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

