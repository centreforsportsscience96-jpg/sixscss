import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { 
  Building2, 
  Users, 
  Calendar, 
  Plus, 
  CheckCircle, 
  XCircle, 
  Clock, 
  Send, 
  MessageSquare, 
  ArrowRightLeft,
  Award,
  TrendingUp,
  FileText,
  X
} from 'lucide-react';
import { 
  DEMO_DEPARTMENTS, 
  DEMO_STAFF, 
  DEMO_LEAVE_REQUESTS, 
  DEMO_TRANSFERS, 
  DEMO_MEETINGS, 
  DEMO_PROMOTIONS 
} from '../lib/supabase';
import { LeaveRequest, TransferRequest, CrossDepartmentMeeting, PromotionRecord } from '../types';

export const ManagementView: React.FC = () => {
  const { role } = useAuth();
  const [activeTab, setActiveTab] = useState<'departments' | 'leaves' | 'transfers' | 'meetings' | 'promotions'>('departments');

  // State
  const [departments] = useState(DEMO_DEPARTMENTS);
  const [staffList] = useState(DEMO_STAFF);
  const [leaves, setLeaves] = useState<LeaveRequest[]>(DEMO_LEAVE_REQUESTS);
  const [transfers, setTransfers] = useState<TransferRequest[]>(DEMO_TRANSFERS);
  const [meetings, setMeetings] = useState<CrossDepartmentMeeting[]>(DEMO_MEETINGS);
  const [promotions, setPromotions] = useState<PromotionRecord[]>(DEMO_PROMOTIONS);

  // Modals
  const [showMeetingModal, setShowMeetingModal] = useState(false);
  const [meetingForm, setMeetingForm] = useState({
    title: '',
    meeting_at: '2026-11-15 03:00 PM',
    location: 'Conference Boardroom A',
    departments: ['Physiotherapy', 'Strength & Conditioning'],
    notes: '',
    host_name: 'Centre Head'
  });

  const [showPromotionModal, setShowPromotionModal] = useState(false);
  const [promoForm, setPromoForm] = useState({
    staff_id: DEMO_STAFF[0]?.id || 1,
    proposed_designation: '',
    proposed_salary: '',
    reason: ''
  });

  const handleLeaveAction = (id: number, action: 'Approved' | 'Rejected') => {
    setLeaves(leaves.map(l => l.id === id ? { ...l, status: action } : l));
  };

  const handleTransferAction = (id: number, action: 'Approved' | 'Rejected') => {
    setTransfers(transfers.map(t => t.id === id ? { ...t, status: action } : t));
  };

  const handleCreateMeeting = (e: React.FormEvent) => {
    e.preventDefault();
    if (!meetingForm.title) return;

    const newMtg: CrossDepartmentMeeting = {
      id: meetings.length + 1,
      title: meetingForm.title,
      meeting_at: meetingForm.meeting_at,
      location: meetingForm.location,
      departments: meetingForm.departments,
      notes: meetingForm.notes,
      host_name: meetingForm.host_name
    };

    setMeetings([...meetings, newMtg]);
    setShowMeetingModal(false);
    setMeetingForm({
      title: '',
      meeting_at: '2026-11-15 03:00 PM',
      location: 'Conference Boardroom A',
      departments: ['Physiotherapy', 'Strength & Conditioning'],
      notes: '',
      host_name: 'Centre Head'
    });
  };

  const handleCreatePromotion = (e: React.FormEvent) => {
    e.preventDefault();
    const staff = DEMO_STAFF.find(s => s.id === Number(promoForm.staff_id)) || DEMO_STAFF[0];

    const newPromo: PromotionRecord = {
      id: promotions.length + 1,
      staff_id: staff.id,
      staff_name: staff.full_name,
      current_designation: staff.designation,
      proposed_designation: promoForm.proposed_designation || 'Lead Clinical Specialist',
      current_salary: 80000,
      proposed_salary: Number(promoForm.proposed_salary) || 95000,
      reason: promoForm.reason,
      status: 'Pending',
      date: new Date().toISOString().split('T')[0]
    };

    setPromotions([...promotions, newPromo]);
    setShowPromotionModal(false);
    alert(`Promotion proposal for ${staff.full_name} submitted to Director.`);
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <Building2 className="w-5 h-5 text-blue-600" />
            Centre Head & Department Governance
          </h2>
          <p className="text-2xs text-slate-500 mt-0.5">
            Specialist leave approvals, multi-disciplinary case conferences, patient transfer oversight, and staff promotions
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => setShowMeetingModal(true)}
            className="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
          >
            <Calendar className="w-3.5 h-3.5" />
            + Case Conference
          </button>
          <button
            onClick={() => setShowPromotionModal(true)}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
          >
            <Award className="w-4 h-4" />
            Appraisal / Promotion
          </button>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <button
          onClick={() => setActiveTab('departments')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'departments'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Building2 className="w-4 h-4" />
          Departments & HODs ({departments.length})
        </button>

        <button
          onClick={() => setActiveTab('leaves')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'leaves'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Clock className="w-4 h-4" />
          Specialist Leave Approvals ({leaves.filter(l => l.status === 'Pending').length} Pending)
        </button>

        <button
          onClick={() => setActiveTab('transfers')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'transfers'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <ArrowRightLeft className="w-4 h-4" />
          Patient Transfer Approvals ({transfers.filter(t => t.status === 'Pending').length} Pending)
        </button>

        <button
          onClick={() => setActiveTab('meetings')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'meetings'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <MessageSquare className="w-4 h-4" />
          Multi-Disciplinary Conferences ({meetings.length})
        </button>

        <button
          onClick={() => setActiveTab('promotions')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeTab === 'promotions'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Award className="w-4 h-4" />
          Staff Promotions ({promotions.length})
        </button>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* TAB 1: DEPARTMENTS & HODs */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'departments' && (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {departments.map(dept => {
            const specialists = staffList.filter(s => s.primary_department_id === dept.id);
            return (
              <div key={dept.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-4">
                <div className="flex items-center justify-between">
                  <span className="font-mono text-3xs font-extrabold uppercase px-2 py-0.5 bg-blue-50 text-blue-700 rounded border border-blue-200">
                    {dept.code}
                  </span>
                  <span className="w-2.5 h-2.5 rounded-full bg-emerald-500" />
                </div>

                <div>
                  <h3 className="font-extrabold text-slate-900 text-base">{dept.name}</h3>
                  <p className="text-3xs text-slate-400 mt-0.5">{dept.description}</p>
                </div>

                <div className="p-3 bg-slate-50 rounded-xl space-y-1 text-xs">
                  <span className="text-3xs uppercase font-extrabold text-slate-400">Head of Department (HOD)</span>
                  <p className="font-bold text-slate-800">{dept.hod_name}</p>
                </div>

                <div className="space-y-1 pt-1 border-t border-slate-100">
                  <span className="text-3xs uppercase font-extrabold text-slate-400">
                    Active Specialists ({specialists.length})
                  </span>
                  <div className="flex flex-wrap gap-1">
                    {specialists.map(s => (
                      <span key={s.id} className="px-2 py-0.5 bg-slate-100 text-slate-700 text-3xs font-semibold rounded">
                        {s.full_name}
                      </span>
                    ))}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 2: SPECIALIST LEAVE REQUESTS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'leaves' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Specialist Clinical Leave Applications</h3>
            <span className="text-2xs font-bold text-slate-400">
              {leaves.filter(l => l.status === 'Pending').length} Pending Review
            </span>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Specialist</th>
                <th className="px-5 py-3.5">Department</th>
                <th className="px-5 py-3.5">Date Range</th>
                <th className="px-5 py-3.5">Leave Type</th>
                <th className="px-5 py-3.5">Reason</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5 text-right">Decision</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {leaves.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-5 py-8 text-center text-slate-400">
                    <Clock className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No clinical leave applications found</p>
                  </td>
                </tr>
              ) : (
                leaves.map(l => (
                  <tr key={l.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-bold text-slate-900">{l.staff_name}</td>
                    <td className="px-5 py-3.5 text-slate-600">{l.department || 'Physiotherapy'}</td>
                    <td className="px-5 py-3.5 font-mono text-slate-700">{l.start_date} to {l.end_date}</td>
                    <td className="px-5 py-3.5">
                      <span className="px-2 py-0.5 bg-blue-50 text-blue-700 text-3xs font-bold rounded">
                        {l.leave_type}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-slate-600 max-w-xs">{l.reason}</td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold ${
                        l.status === 'Approved' ? 'bg-emerald-100 text-emerald-800' :
                        l.status === 'Rejected' ? 'bg-rose-100 text-rose-800' :
                        'bg-amber-100 text-amber-800'
                      }`}>
                        {l.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      {l.status === 'Pending' ? (
                        <div className="flex items-center justify-end gap-2">
                          <button
                            onClick={() => handleLeaveAction(l.id, 'Approved')}
                            className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-2xs font-bold transition"
                          >
                            Approve
                          </button>
                          <button
                            onClick={() => handleLeaveAction(l.id, 'Rejected')}
                            className="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-2xs font-bold transition"
                          >
                            Reject
                          </button>
                        </div>
                      ) : (
                        <span className="text-3xs text-slate-400 italic">Completed</span>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 3: PATIENT TRANSFER APPROVALS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'transfers' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Inter-Specialist Patient Transfer Applications</h3>
            <span className="text-2xs font-bold text-slate-400">
              {transfers.filter(t => t.status === 'Pending').length} Pending
            </span>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Athlete / Patient</th>
                <th className="px-5 py-3.5">From Specialist</th>
                <th className="px-5 py-3.5">To Specialist</th>
                <th className="px-5 py-3.5">Clinical Justification</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5 text-right">Decision</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {transfers.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-5 py-8 text-center text-slate-400">
                    <ArrowRightLeft className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No inter-specialist transfer applications pending</p>
                  </td>
                </tr>
              ) : (
                transfers.map(t => (
                  <tr key={t.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-bold text-slate-900">{t.athlete_name}</td>
                    <td className="px-5 py-3.5 text-slate-700">{t.from_specialist}</td>
                    <td className="px-5 py-3.5 font-bold text-blue-600">{t.to_specialist}</td>
                    <td className="px-5 py-3.5 text-slate-600 max-w-sm">{t.reason}</td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold ${
                        t.status === 'Approved' ? 'bg-emerald-100 text-emerald-800' :
                        t.status === 'Rejected' ? 'bg-rose-100 text-rose-800' :
                        'bg-amber-100 text-amber-800'
                      }`}>
                        {t.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      {t.status === 'Pending' ? (
                        <div className="flex items-center justify-end gap-2">
                          <button
                            onClick={() => handleTransferAction(t.id, 'Approved')}
                            className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-2xs font-bold transition"
                          >
                            Approve Transfer
                          </button>
                          <button
                            onClick={() => handleTransferAction(t.id, 'Rejected')}
                            className="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-2xs font-bold transition"
                          >
                            Decline
                          </button>
                        </div>
                      ) : (
                        <span className="text-3xs text-slate-400 italic">Completed</span>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 4: CASE CONFERENCES & MEETINGS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'meetings' && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Multi-Disciplinary Case Conferences</h3>
            <button
              onClick={() => setShowMeetingModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1"
            >
              <Plus className="w-3.5 h-3.5" /> Schedule Conference
            </button>
          </div>

          {meetings.length === 0 ? (
            <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
              <Calendar className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-500">No multidisciplinary case conferences scheduled</p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {meetings.map(m => (
                <div key={m.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
                  <div className="flex items-center justify-between">
                    <span className="font-mono text-2xs font-bold text-blue-600">{m.meeting_at}</span>
                    <span className="px-2 py-0.5 bg-slate-100 text-slate-700 text-3xs font-semibold rounded">
                      Host: {m.host_name}
                    </span>
                  </div>

                  <h4 className="font-extrabold text-slate-900 text-base">{m.title}</h4>
                  <p className="text-2xs text-slate-500 font-semibold">{m.location}</p>

                  <div className="flex flex-wrap gap-1.5 pt-1">
                    {m.departments.map((d, i) => (
                      <span key={i} className="px-2 py-0.5 bg-blue-50 text-blue-700 text-3xs font-bold rounded-lg border border-blue-200">
                        {d}
                      </span>
                    ))}
                  </div>

                  <p className="text-xs text-slate-600 bg-slate-50 p-3 rounded-xl border border-slate-200">
                    {m.notes}
                  </p>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 5: STAFF PROMOTIONS */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'promotions' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Staff Appraisals & Promotion Recommendations</h3>
              <p className="text-3xs text-slate-400">Formal career progression submissions sent to Executive Director for approval</p>
            </div>
            <button
              onClick={() => setShowPromotionModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1"
            >
              <Plus className="w-3.5 h-3.5" /> Submit Promotion
            </button>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="p-3">Staff Member</th>
                <th className="p-3">Current Role</th>
                <th className="p-3">Proposed Designation</th>
                <th className="p-3">Proposed Salary</th>
                <th className="p-3">Appraisal Justification</th>
                <th className="p-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {promotions.length === 0 ? (
                <tr>
                  <td colSpan={6} className="p-8 text-center text-slate-400">
                    <Award className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No promotion recommendations submitted</p>
                  </td>
                </tr>
              ) : (
                promotions.map(p => (
                  <tr key={p.id} className="hover:bg-slate-50/50">
                    <td className="p-3 font-bold text-slate-900">{p.staff_name}</td>
                    <td className="p-3 text-slate-600">{p.current_designation}</td>
                    <td className="p-3 font-bold text-blue-600">{p.proposed_designation}</td>
                    <td className="p-3 font-mono font-bold text-slate-900">₹{p.proposed_salary.toLocaleString()}</td>
                    <td className="p-3 text-slate-600 max-w-sm">{p.reason}</td>
                    <td className="p-3">
                      <span className="px-2.5 py-1 bg-amber-100 text-amber-800 text-3xs font-extrabold rounded-lg">
                        {p.status}
                      </span>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 1: SCHEDULE CASE CONFERENCE */}
      {/* ------------------------------------------------------------- */}
      {showMeetingModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Calendar className="w-4 h-4 text-blue-600" />
                Schedule Multi-Disciplinary Case Conference
              </h3>
              <button onClick={() => setShowMeetingModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreateMeeting} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Conference Title / Case Topic</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Return-to-Play Multidisciplinary Sync"
                  value={meetingForm.title}
                  onChange={(e) => setMeetingForm({ ...meetingForm, title: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Date & Time</label>
                <input
                  type="text"
                  value={meetingForm.meeting_at}
                  onChange={(e) => setMeetingForm({ ...meetingForm, meeting_at: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Venue / Room</label>
                <input
                  type="text"
                  value={meetingForm.location}
                  onChange={(e) => setMeetingForm({ ...meetingForm, location: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Clinical Discussion Points & Agenda</label>
                <textarea
                  rows={3}
                  value={meetingForm.notes}
                  onChange={(e) => setMeetingForm({ ...meetingForm, notes: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowMeetingModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700"
                >
                  Schedule Conference
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 2: SUBMIT PROMOTION */}
      {/* ------------------------------------------------------------- */}
      {showPromotionModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Award className="w-4 h-4 text-blue-600" />
                Submit Staff Promotion Recommendation
              </h3>
              <button onClick={() => setShowPromotionModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleCreatePromotion} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Staff Member</label>
                <select
                  value={promoForm.staff_id}
                  onChange={(e) => setPromoForm({ ...promoForm, staff_id: Number(e.target.value) })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                >
                  {DEMO_STAFF.map(s => (
                    <option key={s.id} value={s.id}>{s.full_name} ({s.designation})</option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Proposed Designation</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Lead Clinical Specialist & HOD"
                  value={promoForm.proposed_designation}
                  onChange={(e) => setPromoForm({ ...promoForm, proposed_designation: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Proposed Monthly Salary (₹)</label>
                <input
                  type="number"
                  placeholder="e.g. 105000"
                  value={promoForm.proposed_salary}
                  onChange={(e) => setPromoForm({ ...promoForm, proposed_salary: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Appraisal Justification / Merits</label>
                <textarea
                  rows={3}
                  required
                  placeholder="Clinical outcomes, research contributions, intern mentoring track record..."
                  value={promoForm.reason}
                  onChange={(e) => setPromoForm({ ...promoForm, reason: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowPromotionModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm"
                >
                  Submit to Director
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
