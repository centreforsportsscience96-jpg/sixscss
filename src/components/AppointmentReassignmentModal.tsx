import React, { useEffect, useState } from 'react';
import {
  AlertTriangle,
  ArrowRightLeft,
  Calendar,
  CheckCircle2,
  Inbox,
  ShieldAlert,
  User,
  X
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import {
  EligibleReplacementCandidate,
  findEligibleReplacementSpecialists,
  loadSpecialistDepartmentMappings,
  reassignAppointment,
  waitlistAppointment
} from '../lib/departmentManagement';
import { loadDayAttendanceMap, SpecialistDayAttendanceState } from '../lib/attendanceService';
import { LeaveRequest, SessionAllocation, SpecialistDepartmentMapping, SpecialistStaff } from '../types';

interface AppointmentReassignmentModalProps {
  isOpen: boolean;
  onClose: () => void;
  appointment: SessionAllocation | null;
  allStaff: SpecialistStaff[];
  allSessions: SessionAllocation[];
  allLeaves?: LeaveRequest[];
  onReassigned: (updatedSession: SessionAllocation) => void;
}

export const AppointmentReassignmentModal: React.FC<AppointmentReassignmentModalProps> = ({
  isOpen,
  onClose,
  appointment,
  allStaff,
  allSessions,
  allLeaves = [],
  onReassigned
}) => {
  const { user, role } = useAuth();
  const [mappings, setMappings] = useState<SpecialistDepartmentMapping[]>([]);
  const [selectedStaffId, setSelectedStaffId] = useState<number | null>(null);
  const [reason, setReason] = useState('Specialist on approved medical leave');
  const [loading, setLoading] = useState(false);
  const [statusMsg, setStatusMsg] = useState<{ text: string; error?: boolean } | null>(null);
  const [attendanceMap, setAttendanceMap] = useState<Map<number, SpecialistDayAttendanceState>>(new Map());

  useEffect(() => {
    if (isOpen && appointment) {
      loadSpecialistDepartmentMappings().then(setMappings);
      loadDayAttendanceMap(appointment.scheduled_date).then(setAttendanceMap);
      setSelectedStaffId(null);
      setStatusMsg(null);
    }
  }, [isOpen, appointment]);

  if (!isOpen || !appointment) return null;

  const candidates: EligibleReplacementCandidate[] = findEligibleReplacementSpecialists({
    appointment,
    allStaff,
    mappings,
    allLeaves,
    allSessions
  });

  const availableCount = candidates.filter((c) => c.isAvailable).length;

  const handleConfirmReassign = async () => {
    if (!selectedStaffId) {
      setStatusMsg({ text: 'Please select a replacement specialist.', error: true });
      return;
    }
    const chosen = candidates.find((c) => c.staff.id === selectedStaffId);
    if (!chosen || !chosen.isAvailable) {
      setStatusMsg({ text: 'Selected specialist is unavailable for this session.', error: true });
      return;
    }
    if (!reason.trim()) {
      setStatusMsg({ text: 'Please provide a clinical/administrative reason.', error: true });
      return;
    }

    setLoading(true);
    setStatusMsg(null);

    const result = await reassignAppointment({
      appointment,
      replacementSpecialist: chosen.staff,
      reason,
      reassigned_by_user_id: user?.id,
      reassigned_by_name: user?.full_name || 'Admin Coordinator',
      reassigned_by_role: role,
      allSessions,
      setSessions: () => {}
    });

    setLoading(false);
    if (result.success) {
      onReassigned({
        ...appointment,
        staff_id: chosen.staff.id,
        specialist_name: chosen.staff.full_name,
        status: 'scheduled',
        reassigned_from_staff_id: appointment.staff_id,
        reassignment_reason: reason
      });
      onClose();
    } else {
      setStatusMsg({ text: result.message, error: true });
    }
  };

  const handleWaitlist = async () => {
    setLoading(true);
    const result = await waitlistAppointment({
      appointment,
      reason: reason || 'No replacement specialist available at this time slot',
      actor_name: user?.full_name || 'Admin',
      actor_role: role,
      allSessions,
      setSessions: () => {}
    });
    setLoading(false);
    if (result.success) {
      onReassigned({
        ...appointment,
        status: 'reassignment_required',
        reassignment_reason: `Waitlisted: ${reason}`
      });
      onClose();
    } else {
      setStatusMsg({ text: result.message, error: true });
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm animate-in fade-in duration-150">
      <div className="bg-white rounded-3xl max-w-xl w-full p-6 shadow-2xl border border-slate-100 space-y-4 max-h-[92vh] overflow-y-auto">
        {/* Header */}
        <div className="flex items-center justify-between border-b border-slate-100 pb-3">
          <div className="flex items-center gap-2.5">
            <div className="w-10 h-10 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center">
              <ArrowRightLeft className="w-5 h-5" />
            </div>
            <div>
              <h3 className="font-black text-sm text-slate-900">Admin Appointment Reassignment Wizard</h3>
              <p className="text-3xs text-slate-400">
                Department validation, cross-schedule check &amp; read-only grant automation
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-400 hover:text-slate-600 transition"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Appointment Card */}
        <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2 text-xs">
          <div className="flex items-center justify-between">
            <span className="text-[10px] font-black uppercase tracking-wider text-slate-400">
              Session Details
            </span>
            <span className="px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-black uppercase">
              {appointment.status.replace(/_/g, ' ')}
            </span>
          </div>

          <div className="grid grid-cols-2 gap-3 pt-1">
            <div>
              <p className="text-3xs text-slate-400">Athlete</p>
              <p className="font-bold text-slate-800">{appointment.athlete_name} ({appointment.athlete_uid})</p>
            </div>
            <div>
              <p className="text-3xs text-slate-400">Department</p>
              <p className="font-bold text-slate-800">{appointment.department_name}</p>
            </div>
            <div>
              <p className="text-3xs text-slate-400">Scheduled Slot</p>
              <p className="font-bold text-slate-800 flex items-center gap-1">
                <Calendar className="w-3 h-3 text-blue-600" /> {appointment.scheduled_date} · {appointment.scheduled_time}
              </p>
            </div>
            <div>
              <p className="text-3xs text-slate-400">Current Assigned Specialist</p>
              <p className="font-bold text-slate-800 flex items-center gap-1">
                <User className="w-3 h-3 text-slate-500" /> {appointment.specialist_name}
              </p>
            </div>
          </div>

          {appointment.reassignment_reason && (
            <div className="pt-2 border-t border-slate-200/60 text-3xs text-rose-700 font-semibold flex items-center gap-1">
              <AlertTriangle className="w-3 h-3" />
              <span>Flag Reason: {appointment.reassignment_reason}</span>
            </div>
          )}
        </div>

        {/* Eligible Specialists List */}
        <div className="space-y-2">
          <div className="flex items-center justify-between">
            <label className="text-xs font-black text-slate-800">
              Select Replacement Specialist ({availableCount} Available)
            </label>
            <span className="text-3xs text-slate-400">Filtered by mapped department &amp; free slot</span>
          </div>

          {candidates.length === 0 ? (
            <div className="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-800 text-xs text-center font-medium">
              No other specialists are currently mapped to {appointment.department_name}. You can place this appointment in the waitlist below.
            </div>
          ) : (
            <div className="space-y-2 max-h-48 overflow-y-auto pr-1">
              {candidates.map(({ staff, isAvailable, unavailabilityReason }) => {
                const isSelected = selectedStaffId === staff.id;
                return (
                  <button
                    key={staff.id}
                    type="button"
                    disabled={!isAvailable}
                    onClick={() => setSelectedStaffId(staff.id)}
                    className={`w-full p-3 rounded-2xl border text-left flex items-center justify-between transition ${
                      !isAvailable
                        ? 'bg-slate-100/60 border-slate-200 opacity-60 cursor-not-allowed'
                        : isSelected
                        ? 'bg-blue-50/80 border-blue-500 ring-2 ring-blue-500/20'
                        : 'bg-white border-slate-200 hover:border-blue-300'
                    }`}
                  >
                    <div className="flex items-center gap-2.5">
                      <div className={`w-8 h-8 rounded-xl flex items-center justify-center font-bold text-xs ${
                        isSelected ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
                      }`}>
                        {staff.full_name.charAt(0)}
                      </div>
                      <div>
                        <div className="flex items-center gap-1.5">
                          <p className="text-xs font-bold text-slate-900">{staff.full_name}</p>
                          {(() => {
                            const att = attendanceMap.get(staff.id);
                            const isToday = appointment.scheduled_date === new Date().toISOString().split('T')[0];
                            if (!isToday || !att) return null;
                            if (att.status === 'in_office') {
                              return <span className="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-4xs font-bold">🟢 In Office</span>;
                            }
                            if (att.status === 'out_of_office') {
                              return <span className="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-4xs font-bold">🟡 Out of Office</span>;
                            }
                            if (att.status === 'completed') {
                              return <span className="px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 text-4xs font-bold">🔴 Workday Ended</span>;
                            }
                            return <span className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-4xs font-medium">⚪ Not Clocked In</span>;
                          })()}
                        </div>
                        <p className="text-3xs text-slate-500">{staff.designation || 'Specialist'}</p>
                      </div>
                    </div>

                    <div>
                      {isAvailable ? (
                        <span className="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-black flex items-center gap-1">
                          <CheckCircle2 className="w-3 h-3" /> Available
                        </span>
                      ) : (
                        <span className="px-2.5 py-0.5 rounded-full bg-slate-200/80 text-slate-600 text-[10px] font-semibold flex items-center gap-1">
                          <ShieldAlert className="w-3 h-3" /> {unavailabilityReason}
                        </span>
                      )}
                    </div>
                  </button>
                );
              })}
            </div>
          )}
        </div>

        {/* Reason Input */}
        <div>
          <label className="block text-xs font-bold text-slate-700 mb-1">
            Reassignment Reason / Administrative Note
          </label>
          <input
            type="text"
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            placeholder="e.g. Primary specialist on approved sick leave"
            className="w-full px-3 py-2 text-xs rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-500 outline-none font-medium"
          />
        </div>

        {statusMsg && (
          <div
            className={`p-3 rounded-xl text-xs font-bold ${
              statusMsg.error ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700'
            }`}
          >
            {statusMsg.text}
          </div>
        )}

        {/* Action Buttons */}
        <div className="flex items-center justify-between pt-2 border-t border-slate-100">
          <button
            type="button"
            onClick={handleWaitlist}
            disabled={loading}
            className="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition flex items-center gap-1.5"
          >
            <Inbox className="w-3.5 h-3.5" /> Place in Waitlist
          </button>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={onClose}
              disabled={loading}
              className="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition"
            >
              Cancel
            </button>
            <button
              type="button"
              onClick={handleConfirmReassign}
              disabled={loading || !selectedStaffId}
              className="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-black shadow-sm transition disabled:opacity-50 flex items-center gap-1.5"
            >
              <ArrowRightLeft className="w-3.5 h-3.5" />
              {loading ? 'Processing...' : 'Confirm Reassignment'}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};
