import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { Building2, Users, Calendar, Plus, CheckCircle, XCircle, Clock, Send, MessageSquare, ArrowRightLeft } from 'lucide-react';
import { DEMO_DEPARTMENTS, DEMO_STAFF } from '../lib/supabase';

interface LeaveRequest {
  id: number;
  staff_name: string;
  department: string;
  start_date: string;
  end_date: string;
  reason: string;
  status: 'Pending' | 'Approved' | 'Rejected';
}

interface TransferRequest {
  id: number;
  athlete_name: string;
  from_specialist: string;
  to_specialist: string;
  reason: string;
  status: 'Pending' | 'Approved' | 'Rejected';
}

const INITIAL_LEAVES: LeaveRequest[] = [
  { id: 1, staff_name: 'Dr. Sneha Nutrition', department: 'Sports Nutrition', start_date: '2026-11-15', end_date: '2026-11-17', reason: 'Attending International Sports Nutrition Symposium', status: 'Pending' },
  { id: 2, staff_name: 'Coach Vikram S&C', department: 'Strength & Conditioning', start_date: '2026-11-20', end_date: '2026-11-21', reason: 'State Athletics Camp Duty', status: 'Approved' }
];

const INITIAL_TRANSFERS: TransferRequest[] = [
  { id: 1, athlete_name: 'Rohan Sharma', from_specialist: 'Dr. Arunkumar', to_specialist: 'Dr. Rajesh (Biomechanics)', reason: 'Patient requires force plate running analysis before completing return-to-bowling phase', status: 'Pending' }
];

export const ManagementView: React.FC = () => {
  const { role } = useAuth();
  const [departments] = useState(DEMO_DEPARTMENTS);
  const [staffList] = useState(DEMO_STAFF);
  const [leaves, setLeaves] = useState<LeaveRequest[]>(INITIAL_LEAVES);
  const [transfers, setTransfers] = useState<TransferRequest[]>(INITIAL_TRANSFERS);
  const [activeTab, setActiveTab] = useState<'departments' | 'leaves' | 'transfers' | 'meetings'>('departments');

  const handleLeaveAction = (id: number, action: 'Approved' | 'Rejected') => {
    setLeaves(leaves.map(l => l.id === id ? { ...l, status: action } : l));
  };

  const handleTransferAction = (id: number, action: 'Approved' | 'Rejected') => {
    setTransfers(transfers.map(t => t.id === id ? { ...t, status: action } : t));
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-bold text-slate-900">Centre Head & Department Governance</h2>
          <p className="text-xs text-slate-500">
            Multi-department specialist mapping, leave approvals, cross-department meetings, and specialist patient transfer oversight.
          </p>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <button
          onClick={() => setActiveTab('departments')}
          className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
            activeTab === 'departments'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          Departments & HODs
        </button>
        <button
          onClick={() => setActiveTab('leaves')}
          className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
            activeTab === 'leaves'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          Specialist Leave Requests ({leaves.filter(l => l.status === 'Pending').length} Pending)
        </button>
        <button
          onClick={() => setActiveTab('transfers')}
          className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
            activeTab === 'transfers'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          Patient Transfer Approvals ({transfers.filter(t => t.status === 'Pending').length} Pending)
        </button>
        <button
          onClick={() => setActiveTab('meetings')}
          className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
            activeTab === 'meetings'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          Cross-Department Meetings
        </button>
      </div>

      {activeTab === 'departments' && (
        <div className="space-y-6">
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {departments.map((dept) => (
              <div key={dept.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4 hover:shadow-md transition">
                <div className="flex items-start justify-between">
                  <div className="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                    <Building2 className="w-5 h-5" />
                  </div>
                  <span className="px-2 py-0.5 rounded-full text-3xs font-bold bg-emerald-100 text-emerald-800">
                    Active
                  </span>
                </div>
                <div>
                  <h3 className="font-bold text-slate-900 text-sm">{dept.name}</h3>
                  <p className="text-2xs text-slate-500 mt-1">{dept.description}</p>
                </div>
                <div className="pt-3 border-t border-slate-100 space-y-2 text-2xs">
                  <div className="flex justify-between">
                    <span className="text-slate-500">Head of Department:</span>
                    <span className="font-semibold text-slate-800">{dept.hod_name}</span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-slate-500">Department Code:</span>
                    <span className="font-mono font-bold text-blue-600">{dept.code}</span>
                  </div>
                </div>
              </div>
            ))}
          </div>

          <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs">
            <h3 className="font-bold text-slate-900 text-sm mb-4">Multi-Department Specialist Mapping</h3>
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3">Specialist</th>
                  <th className="px-4 py-3">Primary Dept</th>
                  <th className="px-4 py-3">Cross-Assigned Depts</th>
                  <th className="px-4 py-3">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {staffList.map((s) => (
                  <tr key={s.id}>
                    <td className="px-4 py-3 font-semibold text-slate-800">{s.full_name}</td>
                    <td className="px-4 py-3 text-slate-600">{s.department_name}</td>
                    <td className="px-4 py-3 text-slate-500">
                      {s.mapped_department_ids && s.mapped_department_ids.length > 1
                        ? 'Biomechanics, Physiotherapy'
                        : 'Single Department'}
                    </td>
                    <td className="px-4 py-3">
                      <span className="px-2 py-0.5 rounded-full text-3xs font-bold bg-emerald-100 text-emerald-800">
                        Active
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {activeTab === 'leaves' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Specialist</th>
                <th className="px-5 py-3.5">Department</th>
                <th className="px-5 py-3.5">Dates</th>
                <th className="px-5 py-3.5">Reason</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5">Centre Head Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {leaves.map((l) => (
                <tr key={l.id}>
                  <td className="px-5 py-3.5 font-bold text-slate-900">{l.staff_name}</td>
                  <td className="px-5 py-3.5 text-slate-600">{l.department}</td>
                  <td className="px-5 py-3.5 text-slate-700 font-medium">{l.start_date} to {l.end_date}</td>
                  <td className="px-5 py-3.5 text-slate-600 max-w-xs">{l.reason}</td>
                  <td className="px-5 py-3.5">
                    <span className={`px-2.5 py-1 rounded-full text-3xs font-bold ${
                      l.status === 'Approved' ? 'bg-emerald-100 text-emerald-800' :
                      l.status === 'Rejected' ? 'bg-rose-100 text-rose-800' :
                      'bg-amber-100 text-amber-800'
                    }`}>
                      {l.status}
                    </span>
                  </td>
                  <td className="px-5 py-3.5">
                    {l.status === 'Pending' ? (
                      <div className="flex gap-2">
                        <button
                          onClick={() => handleLeaveAction(l.id, 'Approved')}
                          className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-3xs font-bold transition flex items-center gap-1"
                        >
                          <CheckCircle className="w-3 h-3" /> Approve
                        </button>
                        <button
                          onClick={() => handleLeaveAction(l.id, 'Rejected')}
                          className="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-3xs font-bold transition flex items-center gap-1"
                        >
                          <XCircle className="w-3 h-3" /> Reject
                        </button>
                      </div>
                    ) : (
                      <span className="text-slate-400 text-3xs">Decision recorded</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {activeTab === 'transfers' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Athlete / Patient</th>
                <th className="px-5 py-3.5">From Specialist</th>
                <th className="px-5 py-3.5">To Specialist</th>
                <th className="px-5 py-3.5">Clinical Rationale</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {transfers.map((t) => (
                <tr key={t.id}>
                  <td className="px-5 py-3.5 font-bold text-slate-900">{t.athlete_name}</td>
                  <td className="px-5 py-3.5 text-slate-600">{t.from_specialist}</td>
                  <td className="px-5 py-3.5 font-medium text-blue-700">{t.to_specialist}</td>
                  <td className="px-5 py-3.5 text-slate-600 max-w-xs">{t.reason}</td>
                  <td className="px-5 py-3.5">
                    <span className={`px-2.5 py-1 rounded-full text-3xs font-bold ${
                      t.status === 'Approved' ? 'bg-emerald-100 text-emerald-800' :
                      t.status === 'Rejected' ? 'bg-rose-100 text-rose-800' :
                      'bg-amber-100 text-amber-800'
                    }`}>
                      {t.status}
                    </span>
                  </td>
                  <td className="px-5 py-3.5">
                    {t.status === 'Pending' ? (
                      <div className="flex gap-2">
                        <button
                          onClick={() => handleTransferAction(t.id, 'Approved')}
                          className="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-3xs font-bold transition flex items-center gap-1"
                        >
                          <CheckCircle className="w-3 h-3" /> Approve
                        </button>
                        <button
                          onClick={() => handleTransferAction(t.id, 'Rejected')}
                          className="px-2.5 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-3xs font-bold transition flex items-center gap-1"
                        >
                          <XCircle className="w-3 h-3" /> Reject
                        </button>
                      </div>
                    ) : (
                      <span className="text-slate-400 text-3xs">Transfer finalized</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {activeTab === 'meetings' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-4">
          <div className="flex items-center justify-between">
            <h3 className="font-bold text-slate-900 text-sm">Scheduled Multi-Department Case Conferences</h3>
            <button className="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-bold">
              + Schedule Case Conference
            </button>
          </div>
          <div className="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-2 text-xs">
            <div className="flex justify-between items-center">
              <p className="font-bold text-slate-900">Complex ACL Rehabilitation & Biomechanical Return to Sport</p>
              <span className="px-2.5 py-0.5 rounded-full text-3xs font-bold bg-blue-100 text-blue-800">
                Friday, 03:00 PM
              </span>
            </div>
            <p className="text-slate-600 text-2xs">
              Attending Departments: Physiotherapy, Strength & Conditioning, Biomechanics
            </p>
            <p className="text-slate-500 text-2xs">
              Agenda: Review 3D motion capture joint torque data for badminton athlete Ananya Verma.
            </p>
          </div>
        </div>
      )}
    </div>
  );
};
