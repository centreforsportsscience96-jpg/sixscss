import React, { useState } from 'react';
import { X, ArrowLeft, Package } from 'lucide-react';
import {
  formatCategoryLabel,
  formatLegacyDateRegistered,
  formatLegacyDayAndSlot,
  formatLegacyPurposeSport,
  generateAppointmentSlots,
  WalkinNoteEntry,
} from '../lib/walkinWorkflowService';
import { DEMO_PACKAGES } from '../lib/supabase';
import { staffWorksInDepartment } from '../lib/staffDepartments';
import { closedDayError, useClosedDays } from '../lib/useClosedDays';
import { ClosedDayNotice } from './ClosedDayNotice';

/** Blocks a booking popup on closed days and shows why a booking was not saved. */
function useBookingGuard(date: string) {
  const { closedMessage } = useClosedDays();
  const [saveError, setSaveError] = useState<string | null>(null);
  const closed = closedMessage(date);

  const save = async (book: () => Promise<void>) => {
    setSaveError(null);
    try {
      const nowClosed = await closedDayError(date);
      if (nowClosed) setSaveError(nowClosed);
      else await book();
    } catch (err: any) {
      setSaveError(err?.message || 'The appointment was not saved. Please try again.');
    }
  };

  return { closed, notice: closed || saveError, save };
}

// -----------------------------------------------------------------------------
// 1. REGISTRATION DETAILS FULL-SCREEN WINDOW (legacy-php lines 2939-3125)
// -----------------------------------------------------------------------------
interface RegistrationDetailsModalProps {
  athlete: any;
  departmentsList: any[];
  staffList: any[];
  isVip: boolean;
  onToggleVip: (athlete: any) => void;
  onAssignPackage: (athlete: any, pkgPayload: any) => Promise<void>;
  onClose: () => void;
}

export const RegistrationDetailsModal: React.FC<RegistrationDetailsModalProps> = ({
  athlete,
  departmentsList,
  staffList,
  isVip,
  onToggleVip,
  onAssignPackage,
  onClose,
}) => {
  const [selectedPackageId, setSelectedPackageId] = useState<string>('');
  const [startDate, setStartDate] = useState<string>(new Date().toISOString().slice(0, 10));
  const [months, setMonths] = useState<number>(1);
  const [discount, setDiscount] = useState<number>(0);
  const [totalSessions, setTotalSessions] = useState<number>(10);
  const [customPkgName, setCustomPkgName] = useState<string>('');
  const [customAmount, setCustomAmount] = useState<string>('5000');
  const [assignedSpecialistId, setAssignedSpecialistId] = useState<string>('');
  const [isSubmitting, setIsSubmitting] = useState(false);

  const selectedPkg = DEMO_PACKAGES.find((p) => String(p.id) === selectedPackageId);
  const isCustom = selectedPackageId === 'custom_package';
  const basePrice = isCustom ? Number(customAmount) || 0 : selectedPkg?.price || 0;
  const finalAmount = Math.max(0, basePrice * (1 - (Number(discount) || 0) / 100));

  const deptObj = departmentsList.find((d) => Number(d.id) === Number(athlete.allotted_department_id));
  const staffObj = staffList.find(
    (s) => Number(s.id) === Number(athlete.allotted_staff_id || athlete.counsellor_staff_id)
  );

  const handlePkgChange = (val: string) => {
    setSelectedPackageId(val);
    const pkg = DEMO_PACKAGES.find((p) => String(p.id) === val);
    if (pkg) {
      setTotalSessions(pkg.total_sessions || 10);
    }
  };

  const handleSubmitPackage = async () => {
    if (!selectedPackageId) return;
    setIsSubmitting(true);
    try {
      await onAssignPackage(athlete, {
        package_id: isCustom ? null : Number(selectedPackageId),
        package_name: isCustom ? customPkgName.trim() || 'Custom Package' : selectedPkg?.display_name || 'Package',
        total_sessions: Number(totalSessions) || 10,
        months,
        start_date: startDate,
        final_amount: finalAmount,
        assigned_specialist_id: assignedSpecialistId ? Number(assignedSpecialistId) : null,
      });
      setSelectedPackageId('');
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 overflow-y-auto bg-gradient-to-br from-[#f8fafc] via-[#edf3f8] to-[#e0eaf5] p-4 md:p-6 lg:p-8"
      aria-modal="true"
      role="dialog"
    >
      <div className="max-w-7xl mx-auto bg-white rounded-2xl shadow-sm border border-slate-200/80 p-6 md:p-8 flex flex-col min-h-full">
        {/* Top Bar */}
        <div className="flex items-center justify-between border-b border-slate-100 pb-4 mb-6 gap-4">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={onClose}
              className="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition shadow-sm"
            >
              <ArrowLeft className="w-4 h-4" />
              Back to Dashboard
            </button>
            <h3 className="text-xl md:text-2xl font-bold leading-6 text-[#0a192f] flex items-center gap-2">
              <span>Registration Details</span>
              {isVip && (
                <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-700 border border-amber-300 text-[10px] font-black uppercase tracking-wider">
                  👑 VIP
                </span>
              )}
            </h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-400 hover:text-slate-600 flex items-center justify-center transition"
            title="Close"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Details Content */}
        <div className="space-y-6 flex-1">
          <div className="p-5 bg-slate-50 rounded-2xl border border-slate-200/80 grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Full Name</span>
              <span className="text-sm font-black text-slate-900">{athlete.full_name}</span>
              <p className="text-[11px] font-mono text-slate-500 mt-0.5">{athlete.athlete_uid}</p>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Category</span>
              <span className="font-bold text-slate-800">{formatCategoryLabel(athlete.category)}</span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Purpose / Sport</span>
              <span className="font-bold text-slate-800">{formatLegacyPurposeSport(athlete)}</span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Contact</span>
              <span className="font-mono font-bold text-slate-800">{athlete.phone || '—'}</span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Email</span>
              <span className="font-medium text-slate-700">{athlete.email || '—'}</span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Date Registered</span>
              <span className="font-medium text-slate-700">{formatLegacyDateRegistered(athlete.reg_date || athlete.created_at)}</span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Day &amp; Slot</span>
              <span className="font-bold text-slate-800">{formatLegacyDayAndSlot(athlete)}</span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Referred To / Dept</span>
              <span className="font-bold text-cyan-600">{athlete.referred_to_department || deptObj?.name || '—'}</span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Specialist / Counsellor</span>
              <span className="font-bold text-slate-800">
                {athlete.specialist_name || staffObj?.full_name || 'Not assigned yet'}
              </span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Gender / Blood Group</span>
              <span className="font-medium text-slate-700">
                {athlete.gender || '—'} · {athlete.blood_group || '—'}
              </span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Counselling Status</span>
              <span className="font-bold text-slate-800">
                {athlete.counselling_completed ? 'Completed & Cleared' : athlete.counsellor_staff_id ? 'With Counsellor' : 'Pending'}
              </span>
            </div>
            <div>
              <span className="text-slate-400 font-bold uppercase text-[10px] block">Billing / Payment</span>
              <span className="font-bold text-slate-800">
                {Number(athlete.amount_paid) > 0 ? `Paid (₹${athlete.amount_paid})` : 'Pending'}
              </span>
            </div>
          </div>

          {athlete.counselling_notes && (
            <div className="p-4 bg-amber-50/70 border border-amber-200 rounded-xl text-xs">
              <span className="text-[10px] font-black uppercase text-amber-700 block mb-1">Latest Counselling Notes</span>
              <p className="text-slate-700 whitespace-pre-wrap">{athlete.counselling_notes}</p>
            </div>
          )}
        </div>

        {/* Footer Actions Section */}
        <div className="mt-8 pt-6 border-t border-slate-200 flex flex-col md:flex-row md:items-start justify-between gap-4">
          <div className="flex-1 w-full space-y-3">
            <div className="flex flex-col sm:flex-row items-center gap-2">
              <select
                value={selectedPackageId}
                onChange={(e) => handlePkgChange(e.target.value)}
                className="block w-full rounded-lg border-0 py-2 px-3 text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:text-sm"
              >
                <option value="">— Select Package —</option>
                {DEMO_PACKAGES.map((pkg) => (
                  <option key={pkg.id} value={String(pkg.id)}>
                    {pkg.display_name} — {pkg.total_sessions} Sessions — Rs.{pkg.price}
                  </option>
                ))}
                <option value="custom_package">Custom Package</option>
              </select>
              <button
                type="button"
                disabled={!selectedPackageId || isSubmitting}
                onClick={handleSubmitPackage}
                className="inline-flex w-full justify-center items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-500 sm:w-auto transition whitespace-nowrap disabled:opacity-50"
              >
                <Package className="w-4 h-4" />
                {isSubmitting ? 'Assigning...' : 'Assign Package'}
              </button>
            </div>

            {selectedPackageId && (
              <div className="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-3">
                <h5 className="text-xs font-black text-slate-500 uppercase tracking-wider">
                  {isCustom ? 'Custom Package Options' : 'Package Configuration'}
                </h5>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
                  {isCustom && (
                    <div>
                      <label className="block text-xs font-bold text-slate-500 mb-1">Package Name</label>
                      <input
                        type="text"
                        value={customPkgName}
                        onChange={(e) => setCustomPkgName(e.target.value)}
                        placeholder="e.g. Special Rehab Package"
                        className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold"
                      />
                    </div>
                  )}
                  <div>
                    <label className="block text-xs font-bold text-slate-500 mb-1">Sessions Start Date</label>
                    <input
                      type="date"
                      value={startDate}
                      onChange={(e) => setStartDate(e.target.value)}
                      className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-bold text-slate-500 mb-1">Duration (Months)</label>
                    <select
                      value={months}
                      onChange={(e) => setMonths(Number(e.target.value))}
                      className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold"
                    >
                      {[1, 2, 3, 4, 5, 6, 9, 12].map((m) => (
                        <option key={m} value={m}>
                          {m} Month{m > 1 ? 's' : ''}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div>
                    <label className="block text-xs font-bold text-slate-500 mb-1">Total Sessions</label>
                    <input
                      type="number"
                      min={1}
                      value={totalSessions}
                      onChange={(e) => setTotalSessions(Number(e.target.value))}
                      className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold"
                    />
                  </div>
                  {isCustom ? (
                    <div>
                      <label className="block text-xs font-bold text-slate-500 mb-1">Package Amount (Rs.)</label>
                      <input
                        type="number"
                        step="0.01"
                        value={customAmount}
                        onChange={(e) => setCustomAmount(e.target.value)}
                        className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold"
                      />
                    </div>
                  ) : (
                    <>
                      <div>
                        <label className="block text-xs font-bold text-slate-500 mb-1">Discount (%)</label>
                        <input
                          type="number"
                          min={0}
                          max={100}
                          value={discount}
                          onChange={(e) => setDiscount(Number(e.target.value))}
                          className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold"
                        />
                      </div>
                      <div>
                        <label className="block text-xs font-bold text-slate-500 mb-1">
                          Final Amount (Rs.) <span className="text-green-600">Auto</span>
                        </label>
                        <input
                          type="text"
                          readOnly
                          value={finalAmount.toFixed(2)}
                          className="w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 text-xs font-bold text-green-700"
                        />
                      </div>
                    </>
                  )}
                  <div className="sm:col-span-2">
                    <label className="block text-xs font-bold text-slate-500 mb-1">
                      Assign Specialist (Credits revenue to specialist)
                    </label>
                    <select
                      value={assignedSpecialistId}
                      onChange={(e) => setAssignedSpecialistId(e.target.value)}
                      className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold"
                    >
                      <option value="">— Select Specialist —</option>
                      {staffList.map((sp) => (
                        <option key={sp.id} value={sp.id}>
                          {sp.full_name} ({sp.department_name || sp.designation})
                        </option>
                      ))}
                    </select>
                  </div>
                </div>
              </div>
            )}
          </div>

          <div className="flex items-center gap-3 shrink-0">
            <button
              type="button"
              onClick={() => onToggleVip(athlete)}
              className={`inline-flex justify-center rounded-lg px-4 py-2 text-sm font-semibold text-white shadow-sm transition ${
                isVip ? 'bg-slate-500 hover:bg-slate-600' : 'bg-amber-500 hover:bg-amber-600'
              }`}
            >
              {isVip ? 'Remove VIP Status' : 'Mark as VIP'}
            </button>
            <button
              type="button"
              onClick={onClose}
              className="inline-flex justify-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 transition"
            >
              Close
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

// -----------------------------------------------------------------------------
// 2. EXPRESS BOOKING / SAME-DAY WALK-IN ASSIGNMENT (legacy-php lines 3365-3537)
// -----------------------------------------------------------------------------
interface ExpressBookingModalProps {
  athlete: any;
  departmentsList: any[];
  staffList: any[];
  onConfirm: (payload: {
    departmentId: number;
    staffId: number | null;
    date: string;
    time: string;
    appointmentType: 'In-Person' | 'Online';
    meetingPlatform?: string;
    meetingLink?: string;
  }) => Promise<void>;
  onClose: () => void;
}

export const ExpressBookingModal: React.FC<ExpressBookingModalProps> = ({
  athlete,
  departmentsList,
  staffList,
  onConfirm,
  onClose,
}) => {
  const today = new Date().toISOString().slice(0, 10);
  const [departmentId, setDepartmentId] = useState<string>('');
  const [appointmentType, setAppointmentType] = useState<'In-Person' | 'Online'>('In-Person');
  const [meetingPlatform, setMeetingPlatform] = useState<string>('Google Meet');
  const [meetingLink, setMeetingLink] = useState<string>('');
  const [unlockPrevious, setUnlockPrevious] = useState(false);
  const [selectedTime, setSelectedTime] = useState<string>('');
  const [selectedStaffId, setSelectedStaffId] = useState<string>('');
  const [isSubmitting, setIsSubmitting] = useState(false);

  const { closed, notice, save } = useBookingGuard(today);

  const slots = departmentId && !closed ? generateAppointmentSlots(30, today, unlockPrevious) : [];
  const specialistsToDisplay = staffList.filter((s) => staffWorksInDepartment(s, departmentId));

  const canSubmit = Boolean(departmentId && selectedTime && !closed && !isSubmitting);

  const handleSubmit = async () => {
    if (!canSubmit) return;
    setIsSubmitting(true);
    try {
      await save(() =>
        onConfirm({
          departmentId: Number(departmentId),
          staffId: selectedStaffId ? Number(selectedStaffId) : null,
          date: today,
          time: selectedTime,
          appointmentType,
          meetingPlatform: appointmentType === 'Online' ? meetingPlatform : undefined,
          meetingLink: appointmentType === 'Online' ? (meetingLink.trim() || undefined) : undefined,
        })
      );
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 overflow-y-auto" aria-modal="true" role="dialog">
      <div className="flex min-h-full items-center justify-center p-4">
        <div className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onClick={onClose} />
        <div className="relative bg-white/95 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
          <div className="p-6 border-b border-slate-100">
            <h3 className="text-xl font-bold text-[#0a192f]">Same-Day Walk-In Assignment</h3>
            <p className="text-slate-500 text-sm mt-1">{athlete.full_name}</p>
            <div className="mt-4 p-3 bg-amber-50 border border-amber-200 rounded-lg">
              <p className="text-[11px] text-amber-800 leading-relaxed">
                <strong>Disclaimer:</strong> Use this Appointment Booking Module only to book appointments for people who have not yet been assigned to a specialist or in case of an emergency.
              </p>
              <p className="text-[11px] text-amber-800 leading-relaxed mt-2">
                <strong>Note:</strong> By making use of this module to book appointment, you are assigning a specialist to the person without HOD intervention.
              </p>
            </div>
          </div>

          <div className="p-6 space-y-4">
            <ClosedDayNotice message={notice} />
            <div className="flex gap-2 border-b border-slate-200">
              <button
                type="button"
                onClick={() => setAppointmentType('In-Person')}
                className={`px-3 py-2 text-xs font-extrabold uppercase tracking-wider border-b-2 transition ${
                  appointmentType === 'In-Person'
                    ? 'border-blue-600 text-blue-700'
                    : 'border-transparent text-slate-500 hover:text-blue-600'
                }`}
              >
                🏢 In-Person Visit
              </button>
              <button
                type="button"
                onClick={() => setAppointmentType('Online')}
                className={`px-3 py-2 text-xs font-extrabold uppercase tracking-wider border-b-2 transition ${
                  appointmentType === 'Online'
                    ? 'border-violet-600 text-violet-700'
                    : 'border-transparent text-slate-500 hover:text-violet-600'
                }`}
              >
                📹 Online (Video Call)
              </button>
            </div>

            {appointmentType === 'Online' && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-xl bg-violet-50/70 border border-violet-200">
                <div>
                  <label className="block text-[10px] font-bold uppercase text-violet-700 mb-1">Platform</label>
                  <select
                    value={meetingPlatform}
                    onChange={(e) => setMeetingPlatform(e.target.value)}
                    className="w-full bg-white border border-violet-200 rounded-lg px-2.5 py-1.5 text-xs font-semibold"
                  >
                    <option value="Google Meet">Google Meet</option>
                    <option value="Zoom">Zoom</option>
                    <option value="Microsoft Teams">Microsoft Teams</option>
                  </select>
                </div>
                <div>
                  <label className="block text-[10px] font-bold uppercase text-violet-700 mb-1">Video Link</label>
                  <input
                    type="url"
                    value={meetingLink}
                    onChange={(e) => setMeetingLink(e.target.value)}
                    placeholder="https://meet.google.com/..."
                    className="w-full bg-white border border-violet-200 rounded-lg px-2.5 py-1.5 text-xs"
                  />
                </div>
              </div>
            )}

            <div className="space-y-3">
              <div className="flex items-center justify-between">
                <label className="block text-sm font-medium text-slate-500">Select department</label>
                <label className="flex items-center gap-2 text-[10px] font-bold text-slate-500 cursor-pointer hover:text-blue-500 transition">
                  <input
                    type="checkbox"
                    checked={unlockPrevious}
                    onChange={(e) => setUnlockPrevious(e.target.checked)}
                    className="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                  />
                  Unlock Previous Slots
                </label>
              </div>

              <select
                value={departmentId}
                onChange={(e) => {
                  setDepartmentId(e.target.value);
                  setSelectedStaffId('');
                }}
                className="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none text-xs font-semibold"
              >
                <option value="">— Choose department —</option>
                {departmentsList.map((d) => (
                  <option key={d.id} value={d.id}>
                    {d.name}
                  </option>
                ))}
              </select>

              <div>
                <label className="block text-sm font-medium text-slate-500 mb-1">Select time slot</label>
                <div className="grid grid-cols-4 gap-2 max-h-40 overflow-y-auto rounded-lg border border-slate-300 p-2 bg-slate-50 shadow-inner">
                  {!departmentId ? (
                    <div className="col-span-4 text-center text-slate-400 text-[10px] py-4">
                      Please select a department to see slots
                    </div>
                  ) : slots.length === 0 ? (
                    <div className="col-span-4 text-center text-slate-400 text-[10px] py-4">
                      No upcoming slots today. Check &quot;Unlock Previous Slots&quot; to override.
                    </div>
                  ) : (
                    slots.map((slot) => (
                      <button
                        key={slot.value}
                        type="button"
                        onClick={() => setSelectedTime(slot.value)}
                        className={`px-2 py-1.5 rounded-lg border text-[11px] font-bold transition ${
                          selectedTime === slot.value
                            ? 'border-blue-500 bg-blue-900/10 text-blue-600'
                            : 'border-slate-200 bg-white text-slate-600 hover:border-blue-300'
                        }`}
                      >
                        {slot.label}
                      </button>
                    ))
                  )}
                </div>

                <div className="mt-2">
                  <label className="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">
                    Confirm/Edit Start Time
                  </label>
                  <input
                    type="time"
                    value={selectedTime}
                    onChange={(e) => setSelectedTime(e.target.value)}
                    className="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none text-xs"
                  />
                </div>
              </div>

              <div>
                <label className="block text-sm font-medium text-slate-500 mb-1">Available specialists</label>
                <div className="space-y-2 max-h-40 overflow-y-auto rounded-lg border border-slate-300 p-2 bg-slate-50 shadow-inner">
                  {!departmentId ? (
                    <p className="text-center text-slate-400 text-[10px] py-3">Select department first</p>
                  ) : specialistsToDisplay.length === 0 ? (
                    <p className="text-slate-500 text-xs py-2">
                      No specialist is assigned to this department yet. IT can add one in User &amp; Access.
                    </p>
                  ) : (
                    specialistsToDisplay.map((sp) => (
                      <label
                        key={sp.id}
                        className={`flex items-center justify-between p-2 rounded-lg border cursor-pointer transition text-xs ${
                          selectedStaffId === String(sp.id)
                            ? 'border-blue-500 bg-blue-50 text-blue-800 font-bold'
                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                        }`}
                      >
                        <div className="flex items-center gap-2">
                          <input
                            type="radio"
                            name="express_specialist"
                            value={sp.id}
                            checked={selectedStaffId === String(sp.id)}
                            onChange={(e) => setSelectedStaffId(e.target.value)}
                            className="text-blue-600"
                          />
                          <span>{sp.full_name}</span>
                        </div>
                        <span className="text-[10px] text-slate-400">{sp.designation}</span>
                      </label>
                    ))
                  )}
                </div>
              </div>
            </div>
          </div>

          <div className="p-6 border-t border-slate-100 flex justify-end gap-2">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition text-xs font-bold"
            >
              Cancel
            </button>
            <button
              type="button"
              disabled={!canSubmit}
              onClick={handleSubmit}
              className="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition text-xs font-bold disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {isSubmitting ? 'Booking...' : 'Book Appointment'}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

// -----------------------------------------------------------------------------
// 3. ASSIGN FOR COUNSELLING MODAL (legacy-php lines 3541-3649)
// -----------------------------------------------------------------------------
interface AssignCounsellorModalProps {
  athlete: any;
  staffList: any[];
  onConfirm: (payload: { staffId: number; date: string; time: string }) => Promise<void>;
  onClose: () => void;
}

export const AssignCounsellorModal: React.FC<AssignCounsellorModalProps> = ({
  athlete,
  staffList,
  onConfirm,
  onClose,
}) => {
  const today = new Date().toISOString().slice(0, 10);
  const [date, setDate] = useState<string>(athlete.counselling_scheduled_date || today);
  const [staffId, setStaffId] = useState<string>(
    athlete.counsellor_staff_id ? String(athlete.counsellor_staff_id) : ''
  );
  const [unlockPrevious, setUnlockPrevious] = useState(false);
  const [selectedTime, setSelectedTime] = useState<string>(athlete.counselling_scheduled_time || '');
  const [isSubmitting, setIsSubmitting] = useState(false);

  const { closed, notice, save } = useBookingGuard(date);

  const slots = staffId && date && !closed ? generateAppointmentSlots(35, date, unlockPrevious) : [];
  const canAssign = Boolean(date && staffId && selectedTime && !closed && !isSubmitting);

  const handleAssign = async () => {
    if (!canAssign) return;
    setIsSubmitting(true);
    try {
      await save(() => onConfirm({ staffId: Number(staffId), date, time: selectedTime }));
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 overflow-y-auto" aria-modal="true" role="dialog">
      <div className="flex min-h-full items-center justify-center p-4">
        <div className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onClick={onClose} />
        <div className="relative bg-white/95 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
          <div className="p-6 border-b border-slate-100">
            <h3 className="text-xl font-bold text-[#0a192f]">Assign for counselling</h3>
            <p className="text-slate-500 text-sm mt-1">{athlete.full_name}</p>
          </div>

          <div className="p-6 space-y-4 overflow-y-auto flex-1">
            <ClosedDayNotice message={notice} />
            <div>
              <label className="block text-sm font-medium text-slate-500 mb-1">Counselling date</label>
              <input
                type="date"
                value={date}
                onChange={(e) => {
                  setDate(e.target.value);
                  setSelectedTime('');
                }}
                className="w-full max-w-xs bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-indigo-500 outline-none text-xs font-semibold"
              />
            </div>

            <div>
              <label className="block text-sm font-medium text-slate-500 mb-2">Select specialist (counsellor)</label>
              <select
                value={staffId}
                onChange={(e) => {
                  setStaffId(e.target.value);
                  setSelectedTime('');
                }}
                className="w-full max-w-md bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-indigo-500 outline-none text-xs font-semibold"
              >
                <option value="">— Choose specialist —</option>
                {staffList.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.full_name} – {s.department_name || s.designation || 'Specialist'}
                  </option>
                ))}
              </select>
              <p className="text-slate-500 text-xs mt-2">
                Only specialists marked <strong>In Office</strong> today are listed.
              </p>
            </div>

            {staffId && (
              <div>
                <label className="block text-sm font-medium text-slate-500 mb-2">
                  Time slot <span className="text-red-400">*</span>
                </label>
                <label className="flex items-center gap-2 mb-3 p-3 bg-amber-50 border border-amber-200 rounded-lg cursor-pointer">
                  <input
                    type="checkbox"
                    checked={unlockPrevious}
                    onChange={(e) => setUnlockPrevious(e.target.checked)}
                    className="w-4 h-4 rounded border-amber-300 text-amber-600 focus:ring-amber-500"
                  />
                  <span className="text-sm font-medium text-amber-800">Unlock Previous Slots</span>
                </label>

                <div className="grid grid-cols-3 gap-3 max-h-56 overflow-y-auto rounded-lg border border-slate-300 p-3 bg-slate-50 shadow-inner">
                  {slots.length === 0 ? (
                    <p className="col-span-3 text-slate-500 text-xs py-3 text-center">
                      No available slots for this date. Past and already booked slots are hidden.
                    </p>
                  ) : (
                    slots.map((slot) => (
                      <button
                        key={slot.value}
                        type="button"
                        onClick={() => setSelectedTime(slot.value)}
                        className={`px-3 py-2 rounded-lg border text-xs font-bold transition ${
                          selectedTime === slot.value
                            ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                            : 'bg-white text-slate-700 border-slate-200 hover:border-indigo-400'
                        }`}
                      >
                        {slot.label}
                      </button>
                    ))
                  )}
                </div>
                <p className="text-slate-500 text-xs mt-2">
                  30-minute slots, 5-min break. For today, only slots after the current time are shown.
                </p>
              </div>
            )}
          </div>

          <div className="p-6 border-t border-slate-100 flex justify-end gap-2">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition text-xs font-bold"
            >
              Cancel
            </button>
            <button
              type="button"
              disabled={!canAssign}
              onClick={handleAssign}
              className="px-4 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-500 transition text-xs font-bold disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {isSubmitting ? 'Assigning...' : 'Assign'}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

// -----------------------------------------------------------------------------
// 4. BOOK AGAIN MODAL (legacy-php lines 3701-3860)
// -----------------------------------------------------------------------------
interface BookAgainModalProps {
  athlete: any;
  departmentsList: any[];
  staffList: any[];
  onConfirm: (payload: {
    appointmentType: 'In-Person' | 'Online';
    meetingPlatform?: string;
    meetingLink?: string;
    departmentId: number;
    staffId: number | null;
    date: string;
    time: string;
  }) => Promise<void>;
  onClose: () => void;
}

export const BookAgainModal: React.FC<BookAgainModalProps> = ({
  athlete,
  departmentsList,
  staffList,
  onConfirm,
  onClose,
}) => {
  const today = new Date().toISOString().slice(0, 10);
  const [activeTab, setActiveTab] = useState<'regular' | 'video_call'>('regular');
  const [meetingPlatform, setMeetingPlatform] = useState<string>('Google Meet');
  const [meetingLink, setMeetingLink] = useState<string>('');
  const [departmentId, setDepartmentId] = useState<string>(
    athlete.allotted_department_id ? String(athlete.allotted_department_id) : ''
  );
  const [altStaffId, setAltStaffId] = useState<string>(
    athlete.allotted_staff_id ? String(athlete.allotted_staff_id) : ''
  );
  const [date, setDate] = useState<string>(today);
  const [unlockPrevious, setUnlockPrevious] = useState(false);
  const [time, setTime] = useState<string>('');
  const [isSubmitting, setIsSubmitting] = useState(false);

  const { closed, notice, save } = useBookingGuard(date);

  const slots = closed ? [] : generateAppointmentSlots(30, date, unlockPrevious);
  const assignedSpec = staffList.find((s) => Number(s.id) === Number(athlete.allotted_staff_id));
  const deptSpecialists = staffList.filter((s) => staffWorksInDepartment(s, departmentId));
  // The previous specialist only carries over when they also work in the chosen department
  const chosenStaffId = deptSpecialists.some((s) => String(s.id) === altStaffId) ? Number(altStaffId) : null;

  const canBook = Boolean(departmentId && chosenStaffId && date && time && !closed && !isSubmitting);

  const handleBook = async () => {
    if (!canBook) return;
    setIsSubmitting(true);
    try {
      await save(() =>
        onConfirm({
          appointmentType: activeTab === 'video_call' ? 'Online' : 'In-Person',
          meetingPlatform: activeTab === 'video_call' ? meetingPlatform : undefined,
          meetingLink: activeTab === 'video_call' ? (meetingLink.trim() || undefined) : undefined,
          departmentId: Number(departmentId),
          staffId: chosenStaffId,
          date,
          time,
        })
      );
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 overflow-y-auto" aria-modal="true" role="dialog">
      <div className="flex min-h-full items-center justify-center p-4">
        <div className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onClick={onClose} />
        <div className="relative bg-white/95 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
          <div className="p-6 border-b border-slate-100">
            <h3 className="text-xl font-bold text-[#0a192f]">Book Again</h3>
            <p className="text-slate-500 text-sm mt-1">{athlete.full_name}</p>
          </div>

          <div className="px-6 pt-3 pb-0 border-b border-slate-200 bg-slate-50/50">
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => setActiveTab('regular')}
                className={`pb-2.5 px-3.5 text-xs uppercase tracking-wider font-extrabold border-b-2 transition flex items-center gap-1.5 ${
                  activeTab === 'regular'
                    ? 'border-blue-600 text-blue-600'
                    : 'border-transparent text-slate-500 hover:text-blue-600'
                }`}
              >
                <span>🏢</span> Regular Appointments
              </button>
              <button
                type="button"
                onClick={() => setActiveTab('video_call')}
                className={`pb-2.5 px-3.5 text-xs uppercase tracking-wider font-extrabold border-b-2 transition flex items-center gap-1.5 ${
                  activeTab === 'video_call'
                    ? 'border-blue-600 text-blue-600'
                    : 'border-transparent text-slate-500 hover:text-blue-600'
                }`}
              >
                <span>📹</span> Video Call Appointments
              </button>
            </div>
          </div>

          <div className="p-6 space-y-4">
            <ClosedDayNotice message={notice} />
            {activeTab === 'video_call' && (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-xl bg-violet-50/70 border border-violet-200">
                <div>
                  <label className="block text-[10px] font-bold uppercase text-violet-700 mb-1">Video Platform</label>
                  <select
                    value={meetingPlatform}
                    onChange={(e) => setMeetingPlatform(e.target.value)}
                    className="w-full bg-white border border-violet-200 rounded-lg px-2.5 py-1.5 text-xs font-semibold"
                  >
                    <option value="Google Meet">Google Meet</option>
                    <option value="Zoom">Zoom</option>
                    <option value="Microsoft Teams">Microsoft Teams</option>
                  </select>
                </div>
                <div>
                  <label className="block text-[10px] font-bold uppercase text-violet-700 mb-1">Meeting Link</label>
                  <input
                    type="url"
                    value={meetingLink}
                    onChange={(e) => setMeetingLink(e.target.value)}
                    placeholder="https://meet.google.com/..."
                    className="w-full bg-white border border-violet-200 rounded-lg px-2.5 py-1.5 text-xs"
                  />
                </div>
              </div>
            )}

            <div>
              <label className="block text-sm font-medium text-slate-500 mb-1.5">Department</label>
              <select
                value={departmentId}
                onChange={(e) => setDepartmentId(e.target.value)}
                className="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none text-xs font-semibold"
              >
                <option value="">— Choose department —</option>
                {departmentsList.map((d) => (
                  <option key={d.id} value={d.id}>
                    {d.name}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label className="block text-sm font-medium text-slate-500 mb-1.5">Assigned specialist</label>
              <input
                type="text"
                readOnly
                value={athlete.specialist_name || assignedSpec?.full_name || 'Not assigned yet'}
                className="w-full bg-slate-100 border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm outline-none text-xs"
              />
              <select
                value={chosenStaffId ?? ''}
                onChange={(e) => setAltStaffId(e.target.value)}
                className="mt-2 w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none text-xs font-semibold"
              >
                <option value="">— Choose / reassign specialist —</option>
                {deptSpecialists.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.full_name} ({s.designation})
                  </option>
                ))}
              </select>
              {departmentId && !chosenStaffId && (
                <p className="mt-1.5 text-xs text-amber-700">
                  {deptSpecialists.length > 0
                    ? 'Choose a specialist from this department to book.'
                    : 'No specialist is assigned to this department yet. IT can add one in User & Access.'}
                </p>
              )}
            </div>

            <div>
              <div className="flex items-center justify-between mb-1.5">
                <label className="block text-sm font-medium text-slate-500">Date</label>
                <label className="flex items-center gap-2 text-[10px] font-bold text-slate-500 cursor-pointer hover:text-blue-500 transition">
                  <input
                    type="checkbox"
                    checked={unlockPrevious}
                    onChange={(e) => setUnlockPrevious(e.target.checked)}
                    className="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                  />
                  Unlock Previous Slots
                </label>
              </div>
              <input
                type="date"
                value={date}
                onChange={(e) => setDate(e.target.value)}
                className="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none text-xs font-semibold"
              />
            </div>

            <div>
              <label className="block text-sm font-medium text-slate-500 mb-1.5">Time slots</label>
              <div className="flex flex-wrap gap-2 max-h-40 overflow-y-auto rounded-lg border border-slate-300 p-2 bg-slate-50 shadow-inner">
                {slots.length === 0 ? (
                  <p className="text-slate-500 text-xs py-2">No available slots for selected date.</p>
                ) : (
                  slots.map((slot) => (
                    <button
                      key={slot.value}
                      type="button"
                      onClick={() => setTime(slot.value)}
                      className={`px-2.5 py-1.5 rounded-lg border text-[11px] font-bold transition ${
                        time === slot.value
                          ? 'bg-blue-600 text-white border-blue-600'
                          : 'bg-white text-slate-700 border-slate-200 hover:border-blue-400'
                      }`}
                    >
                      {slot.label}
                    </button>
                  ))
                )}
              </div>
            </div>

            <div>
              <label className="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">
                Confirm/Edit Start Time
              </label>
              <input
                type="time"
                value={time}
                onChange={(e) => setTime(e.target.value)}
                className="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-[#0a192f] shadow-sm focus:border-blue-500 outline-none text-xs"
              />
            </div>
          </div>

          <div className="p-6 border-t border-slate-100 flex justify-end gap-2">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition text-xs font-bold"
            >
              Cancel
            </button>
            <button
              type="button"
              disabled={!canBook}
              onClick={handleBook}
              className="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition text-xs font-bold disabled:opacity-50"
            >
              {isSubmitting ? 'Booking...' : 'Book Appointment'}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

// -----------------------------------------------------------------------------
// 5. COUNSELLING NOTES MODAL (legacy-php lines 3653-3697 & 7389-7530)
// -----------------------------------------------------------------------------
interface CounsellingNotesModalProps {
  athlete: any;
  departmentsList: any[];
  isVip: boolean;
  onSave: (payload: {
    noteText: string;
    referToDept: string;
    counsellingCompleted: boolean;
  }) => Promise<void>;
  onClose: () => void;
}

export const CounsellingNotesModal: React.FC<CounsellingNotesModalProps> = ({
  athlete,
  departmentsList,
  isVip,
  onSave,
  onClose,
}) => {
  const [noteText, setNoteText] = useState<string>(athlete.counselling_notes || '');
  const [referToDept, setReferToDept] = useState<string>(athlete.referred_to_department || '');
  const [completed, setCompleted] = useState<boolean>(Boolean(athlete.counselling_completed));
  const [isSaving, setIsSaving] = useState(false);

  const history: WalkinNoteEntry[] = Array.isArray(athlete.counselling_notes_history)
    ? athlete.counselling_notes_history
    : [];

  const handleSave = async () => {
    setIsSaving(true);
    try {
      await onSave({
        noteText,
        referToDept,
        counsellingCompleted: completed,
      });
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 overflow-y-auto" aria-modal="true" role="dialog">
      <div className="flex min-h-full items-center justify-center p-4">
        <div className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" onClick={onClose} />
        <div className="relative bg-white/95 backdrop-blur-2xl border border-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
          <div className="p-6 border-b border-slate-100 flex justify-between items-center">
            <div>
              <h3 className="text-xl font-bold text-[#0a192f]">Counselling notes</h3>
              <p className="text-slate-500 text-sm mt-1 flex items-center gap-2">
                <span>{athlete.full_name}</span>
                {isVip && (
                  <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 border border-amber-300 text-[10px] font-black uppercase tracking-wider">
                    👑 VIP
                  </span>
                )}
              </p>
            </div>
            <button
              type="button"
              onClick={onClose}
              className="text-slate-500 hover:text-slate-800 p-1 rounded"
            >
              ✕
            </button>
          </div>

          <div className="p-6 overflow-y-auto flex-1 space-y-5">
            {/* Registration summary matching lines 7456-7473 */}
            <div className="p-4 bg-slate-50 border border-slate-300 rounded-xl text-sm shadow-inner">
              <div className="font-medium text-slate-500 uppercase tracking-wider text-xs mb-2">Registration</div>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-2 text-slate-600 text-xs">
                <div>
                  <span className="text-slate-500">Category:</span> {formatCategoryLabel(athlete.category)}
                </div>
                {athlete.sport_type && (
                  <div>
                    <span className="text-slate-500">Sport:</span> {athlete.sport_type}
                  </div>
                )}
                {athlete.visit_purpose && (
                  <div>
                    <span className="text-slate-500">Visit purpose:</span> {athlete.visit_purpose}
                  </div>
                )}
                {athlete.referred_to_department && (
                  <div>
                    <span className="text-cyan-600 font-semibold">Referred to:</span> {athlete.referred_to_department}
                  </div>
                )}
              </div>
            </div>

            {/* Notes History */}
            {history.length > 0 && (
              <div className="space-y-3">
                {history.map((n) => (
                  <div key={n.id} className="p-4 rounded-xl border border-slate-200 bg-white text-xs space-y-1.5">
                    <div className="flex justify-between items-center text-slate-400">
                      <span className="font-bold text-slate-700">Counsellor: {n.specialist_name}</span>
                      <span>{n.note_date}</span>
                    </div>
                    {n.refer_to_department && (
                      <div className="text-cyan-600 font-semibold">Referred to: {n.refer_to_department}</div>
                    )}
                    <p className="text-slate-700 whitespace-pre-wrap">{n.note_text}</p>
                  </div>
                ))}
              </div>
            )}

            {/* Add / Update Counselling Note */}
            <div className="space-y-3 pt-2 border-t border-slate-100 text-xs">
              <div>
                <label className="block text-[10px] font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                  Refer to Department (Referred to)
                </label>
                <select
                  value={referToDept}
                  onChange={(e) => setReferToDept(e.target.value)}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800 outline-none focus:ring-2 focus:ring-blue-500/20"
                >
                  <option value="">— No Referral Selected —</option>
                  {departmentsList.map((d) => (
                    <option key={d.id} value={d.name}>
                      {d.name}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-[10px] font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                  Counselling Observations, Goals &amp; Clearance Note
                </label>
                <textarea
                  rows={4}
                  value={noteText}
                  onChange={(e) => setNoteText(e.target.value)}
                  placeholder="Record counselling notes, specialist recommendation, package summary..."
                  className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 outline-none focus:ring-2 focus:ring-blue-500/20"
                />
              </div>

              <label className="flex items-center gap-2 cursor-pointer select-none">
                <input
                  type="checkbox"
                  checked={completed}
                  onChange={(e) => setCompleted(e.target.checked)}
                  className="rounded text-green-600 focus:ring-green-500 w-4 h-4"
                />
                <span className="text-xs font-bold text-slate-700">
                  Mark Counselling Phase Complete &amp; Cleared (turns Notes green &amp; enables Proceed to pay)
                </span>
              </label>
            </div>
          </div>

          <div className="p-4 border-t border-slate-100 flex items-center justify-end gap-2">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition text-xs font-bold"
            >
              Close
            </button>
            <button
              type="button"
              disabled={isSaving}
              onClick={handleSave}
              className="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white transition text-xs font-bold disabled:opacity-50"
            >
              {isSaving ? 'Saving...' : 'Save Notes'}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};
