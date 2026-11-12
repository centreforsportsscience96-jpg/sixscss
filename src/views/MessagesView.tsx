import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { apiGetTable, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import {
  Mail,
  Send,
  Inbox,
  FileText,
  CheckCircle2,
  Clock,
  User,
  Building2,
  Search,
  Plus,
  AlertCircle
} from 'lucide-react';

interface Message {
  id: number;
  sender: string;
  sender_role: string;
  recipient: string;
  subject: string;
  body: string;
  created_at: string;
  is_read: boolean;
  priority: 'Normal' | 'High' | 'Broadcast';
}

const DEMO_MESSAGES: Message[] = [
  { id: 1, sender: 'IT Support Team', sender_role: 'IT Support', recipient: 'All Staff', subject: 'System Upgrade & Supabase Cloud Integration', body: 'The CSS platform database has been upgraded with Supabase PostgreSQL cloud sync for all departments and facilities.', created_at: '2026-11-12 09:00', is_read: false, priority: 'Broadcast' }
];

export const MessagesView: React.FC = () => {
  const { user, role } = useAuth();
  const [activeTab, setActiveTab] = useState<'inbox' | 'sent' | 'compose' | 'email' | 'templates'>('inbox');
  const [messages, setMessages] = useState<Message[]>(() => {
    try {
      const saved = localStorage.getItem('sixs_messages');
      if (saved) return JSON.parse(saved);
    } catch (e) {
      console.warn('Error reading saved messages:', e);
    }
    return DEMO_MESSAGES;
  });

  // Sync messages to localStorage
  useEffect(() => {
    try {
      localStorage.setItem('sixs_messages', JSON.stringify(messages));
    } catch (e) {
      console.warn('Error saving messages to localStorage:', e);
    }
  }, [messages]);

  // Load messages from Supabase messages table on mount
  useEffect(() => {
    let isMounted = true;
    apiGetTable('messages').then((dbMsgs) => {
      if (dbMsgs && dbMsgs.length > 0 && isMounted) {
        const formatted: Message[] = dbMsgs.map((r: any) => ({
          id: r.id,
          sender: r.sender_name || 'Staff User',
          sender_role: r.sender_role || 'Specialist',
          recipient: r.recipient_role || r.recipient_id || 'All Staff',
          subject: r.subject || 'Notice',
          body: r.body || '',
          created_at: r.created_at ? new Date(r.created_at).toISOString().replace('T', ' ').substring(0, 16) : new Date().toISOString().substring(0, 16),
          is_read: Boolean(r.is_read),
          priority: r.priority || 'Normal'
        }));
        setMessages(formatted);
      }
    }).catch(err => console.warn('Could not fetch messages from DB:', err));
    return () => { isMounted = false; };
  }, []);

  const [selectedMessage, setSelectedMessage] = useState<Message | null>(null);
  const [search, setSearch] = useState('');

  // Compose form state
  const [recipient, setRecipient] = useState('All Clinical Specialists');
  const [subject, setSubject] = useState('');
  const [body, setBody] = useState('');
  const [priority, setPriority] = useState<'Normal' | 'High' | 'Broadcast'>('Normal');
  const [isSuccess, setIsSuccess] = useState(false);

  const isITorAdmin = ['IT Support', 'Super Admin', 'Director'].includes(role);

  const handleSendMessage = (e: React.FormEvent) => {
    e.preventDefault();
    const newMsg: Message = {
      id: Date.now(),
      sender: user?.full_name || user?.name || 'Staff User',
      sender_role: role,
      recipient,
      subject,
      body,
      created_at: new Date().toISOString().replace('T', ' ').substring(0, 16),
      is_read: true,
      priority,
    };
    setMessages([newMsg, ...messages]);
    setIsSuccess(true);
    setSubject('');
    setBody('');

    // Persist to Supabase messages table
    apiInsertRecord('messages', {
      sender_name: newMsg.sender,
      recipient_role: newMsg.recipient,
      subject: newMsg.subject,
      body: newMsg.body,
      priority: newMsg.priority,
      is_read: false
    }).catch(err => console.warn('Supabase messages insert note:', err));

    setTimeout(() => {
      setIsSuccess(false);
      setActiveTab('sent');
    }, 1200);
  };

  const handleSelectMessage = (m: Message) => {
    setSelectedMessage(m);
    if (!m.is_read) {
      setMessages(prev => prev.map(msg => msg.id === m.id ? { ...msg, is_read: true } : msg));
      apiUpdateRecord('messages', m.id, { is_read: true }).catch(err => console.warn('Supabase update note:', err));
    }
  };

  const filteredInbox = messages.filter(
    (m) =>
      m.subject.toLowerCase().includes(search.toLowerCase()) ||
      m.sender.toLowerCase().includes(search.toLowerCase()) ||
      m.body.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
              <Mail className="w-5 h-5" />
            </span>
            <div>
              <h1 className="text-xl font-black text-slate-800 tracking-tight">Internal Messages & Staff Notices</h1>
              <p className="text-xs text-slate-500 mt-0.5">
                Staff communications, multi-disciplinary broadcasts, urgent clinical notices, and dispatch alerts
              </p>
            </div>
          </div>
        </div>

        <button
          onClick={() => {
            setActiveTab('compose');
            setSelectedMessage(null);
          }}
          className="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm shadow-blue-500/20"
        >
          <Plus className="w-4 h-4" />
          Compose Message
        </button>
      </div>

      {/* Tabs */}
      <div className="flex border-b border-slate-200 bg-white rounded-t-2xl px-4 pt-3 overflow-x-auto gap-2">
        <button
          onClick={() => {
            setActiveTab('inbox');
            setSelectedMessage(null);
          }}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'inbox'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Inbox className="w-4 h-4" />
          <span>Inbox ({messages.filter((m) => !m.is_read).length} unread)</span>
        </button>

        <button
          onClick={() => {
            setActiveTab('sent');
            setSelectedMessage(null);
          }}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'sent'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Send className="w-4 h-4" />
          <span>Sent Notices</span>
        </button>

        <button
          onClick={() => {
            setActiveTab('compose');
            setSelectedMessage(null);
          }}
          className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
            activeTab === 'compose'
              ? 'border-blue-600 text-blue-600'
              : 'border-transparent text-slate-500 hover:text-slate-800'
          }`}
        >
          <Plus className="w-4 h-4" />
          <span>Compose</span>
        </button>

        {isITorAdmin && (
          <>
            <button
              onClick={() => {
                setActiveTab('email');
                setSelectedMessage(null);
              }}
              className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
                activeTab === 'email'
                  ? 'border-blue-600 text-blue-600'
                  : 'border-transparent text-slate-500 hover:text-slate-800'
              }`}
            >
              <Mail className="w-4 h-4" />
              <span>Send External Email</span>
            </button>

            <button
              onClick={() => {
                setActiveTab('templates');
                setSelectedMessage(null);
              }}
              className={`px-4 py-2.5 text-xs font-bold border-b-2 transition flex items-center gap-2 ${
                activeTab === 'templates'
                  ? 'border-blue-600 text-blue-600'
                  : 'border-transparent text-slate-500 hover:text-slate-800'
              }`}
            >
              <FileText className="w-4 h-4" />
              <span>Mail Templates</span>
            </button>
          </>
        )}
      </div>

      {/* Tab 1: Inbox */}
      {activeTab === 'inbox' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <div className="relative w-full sm:w-80">
            <Search className="w-4 h-4 absolute left-3 top-3 text-slate-400" />
            <input
              type="text"
              placeholder="Search subject or sender..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="w-full pl-9 pr-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500/20"
            />
          </div>

          <div className="space-y-3">
            {filteredInbox.length === 0 ? (
              <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
                <Inbox className="w-8 h-8 text-slate-300 mx-auto mb-2" />
                <p className="text-xs font-semibold text-slate-500">No messages found in your inbox</p>
              </div>
            ) : (
              filteredInbox.map((msg) => (
                <div
                  key={msg.id}
                  onClick={() => setSelectedMessage(msg)}
                  className={`p-4 rounded-xl border transition cursor-pointer flex flex-col md:flex-row md:items-center justify-between gap-3 ${
                    selectedMessage?.id === msg.id
                      ? 'bg-blue-50/70 border-blue-300'
                      : msg.is_read
                      ? 'border-slate-200/70 hover:bg-slate-50'
                      : 'bg-white border-blue-200 shadow-xs ring-1 ring-blue-500/10'
                  }`}
                >
                  <div className="flex items-start gap-3">
                    <div
                      className={`w-9 h-9 rounded-xl flex items-center justify-center text-xs font-bold shrink-0 ${
                        msg.priority === 'Broadcast'
                          ? 'bg-purple-100 text-purple-700'
                          : msg.priority === 'High'
                          ? 'bg-red-100 text-red-700'
                          : 'bg-blue-100 text-blue-700'
                      }`}
                    >
                      {msg.sender.charAt(0)}
                    </div>
                    <div>
                      <div className="flex items-center gap-2 flex-wrap">
                        <span className="text-xs font-bold text-slate-800">{msg.sender}</span>
                        <span className="text-3xs text-slate-400 font-semibold">({msg.sender_role})</span>
                        {msg.priority !== 'Normal' && (
                          <span
                            className={`text-3xs font-black uppercase px-2 py-0.5 rounded-full ${
                              msg.priority === 'High' ? 'bg-red-100 text-red-700' : 'bg-purple-100 text-purple-700'
                            }`}
                          >
                            {msg.priority}
                          </span>
                        )}
                      </div>
                      <p className="text-xs font-semibold text-slate-900 mt-0.5">{msg.subject}</p>
                      <p className="text-2xs text-slate-500 mt-0.5 line-clamp-1">{msg.body}</p>
                    </div>
                  </div>

                  <div className="text-right shrink-0">
                    <p className="text-3xs font-semibold text-slate-400">{msg.created_at}</p>
                    {!msg.is_read && (
                      <span className="inline-block w-2 h-2 rounded-full bg-blue-600 mt-1"></span>
                    )}
                  </div>
                </div>
              ))
            )}
          </div>

          {/* Message Reader Pane */}
          {selectedMessage && (
            <div className="mt-6 p-6 rounded-2xl bg-slate-50 border border-slate-200 space-y-4">
              <div className="flex items-center justify-between border-b border-slate-200/80 pb-3">
                <div>
                  <h3 className="text-base font-bold text-slate-900">{selectedMessage.subject}</h3>
                  <p className="text-xs text-slate-500 mt-0.5">
                    From: <b>{selectedMessage.sender}</b> ({selectedMessage.sender_role}) · To: {selectedMessage.recipient}
                  </p>
                </div>
                <button
                  onClick={() => setSelectedMessage(null)}
                  className="text-slate-400 hover:text-slate-600 text-xs font-bold"
                >
                  ✕ Close
                </button>
              </div>
              <div className="text-xs text-slate-700 leading-relaxed whitespace-pre-wrap">
                {selectedMessage.body}
              </div>
            </div>
          )}
        </div>
      )}

      {/* Tab 2: Sent */}
      {activeTab === 'sent' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-3">
          <h3 className="text-sm font-bold text-slate-800">Notices Dispatched by Your Account</h3>
          {messages.length === 0 ? (
            <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
              <Send className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-500">No dispatched messages found</p>
            </div>
          ) : (
            messages.map((m) => (
              <div key={m.id} className="p-4 rounded-xl border border-slate-200/70 hover:bg-slate-50 transition">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-bold text-slate-800">To: {m.recipient}</span>
                  <span className="text-3xs text-slate-400">{m.created_at}</span>
                </div>
                <p className="text-xs font-semibold text-slate-900 mt-1">{m.subject}</p>
                <p className="text-2xs text-slate-500 mt-0.5 line-clamp-2">{m.body}</p>
              </div>
            ))
          )}
        </div>
      )}

      {/* Tab 3: Compose */}
      {activeTab === 'compose' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 max-w-2xl">
          <form onSubmit={handleSendMessage} className="space-y-4">
            {isSuccess && (
              <div className="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs font-bold flex items-center gap-2">
                <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                Message dispatched successfully across staff channels!
              </div>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Recipient Target</label>
                <select
                  value={recipient}
                  onChange={(e) => setRecipient(e.target.value)}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1 bg-white"
                >
                  <option value="All Clinical Specialists">All Clinical Specialists</option>
                  <option value="All Front Desk Admins">All Front Desk Admins</option>
                  <option value="Physiotherapy Department">Physiotherapy Department</option>
                  <option value="Strength & Conditioning Department">Strength & Conditioning</option>
                  <option value="Internship Batch Coordinators">Internship Coordinators</option>
                  <option value="All Staff (Global Broadcast)">All Staff (Global Broadcast)</option>
                </select>
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Notice Urgency</label>
                <select
                  value={priority}
                  onChange={(e) => setPriority(e.target.value as any)}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1 bg-white"
                >
                  <option value="Normal">Normal Notice</option>
                  <option value="High">High Urgency</option>
                  <option value="Broadcast">Broadcast Announcement</option>
                </select>
              </div>
            </div>

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Subject Line</label>
              <input
                type="text"
                required
                placeholder="Enter subject..."
                value={subject}
                onChange={(e) => setSubject(e.target.value)}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Message Body</label>
              <textarea
                rows={5}
                required
                placeholder="Type your notice or internal communication..."
                value={body}
                onChange={(e) => setBody(e.target.value)}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <div className="flex items-center justify-end gap-2 pt-2">
              <button
                type="submit"
                className="px-5 py-2.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm"
              >
                <Send className="w-4 h-4" />
                Dispatch Notice
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Tab 4: Send External Email */}
      {activeTab === 'email' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 max-w-2xl space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Outbound Athlete / Staff System Email</h3>
          <p className="text-xs text-slate-500">Send transactional messages directly to athlete or intern emails.</p>
          <div className="space-y-3">
            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Recipient Email Address</label>
              <input
                type="email"
                placeholder="athlete@example.com"
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>
            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Email Subject</label>
              <input
                type="text"
                placeholder="Your Centre for Sports Science Session Confirmation"
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>
            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Body</label>
              <textarea
                rows={4}
                placeholder="Enter email content..."
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>
            <button
              onClick={() => alert('Email sent via SMTP gateway!')}
              className="px-5 py-2.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition"
            >
              Send Email
            </button>
          </div>
        </div>
      )}

      {/* Tab 5: Templates */}
      {activeTab === 'templates' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Automated Notification Templates</h3>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {[
              { title: 'New Appointment Booking Confirmation', code: 'TPL_APPT_CONFIRM', trigger: 'When Front Desk or Athlete books session' },
              { title: 'Internship Onboarding & ID Card Ready', code: 'TPL_INTERN_WELCOME', trigger: 'When intern registration completes' },
              { title: 'Session Extension Athlete Consent Prompt', code: 'TPL_SESSION_EXT_PROMPT', trigger: 'When specialist requests extra 15m' },
              { title: 'Clinical Report Published to Portal', code: 'TPL_REPORT_READY', trigger: 'When specialist finalizes SOAP form' },
            ].map((tpl, i) => (
              <div key={i} className="p-4 rounded-xl border border-slate-200/70 bg-slate-50/50 space-y-2">
                <div className="flex items-center justify-between">
                  <h4 className="text-xs font-bold text-slate-800">{tpl.title}</h4>
                  <span className="font-mono text-3xs font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded-md">{tpl.code}</span>
                </div>
                <p className="text-2xs text-slate-500"><b>Trigger:</b> {tpl.trigger}</p>
                <div className="pt-2 border-t border-slate-200/60 flex items-center justify-end">
                  <button className="text-3xs font-bold text-blue-600 hover:text-blue-800">Edit Template</button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
};

