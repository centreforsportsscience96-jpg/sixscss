import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { apiGetTable, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import { 
  Clock, 
  UserCheck, 
  CheckCircle2, 
  AlertCircle, 
  Calendar, 
  Search, 
  Filter, 
  Download, 
  Plus, 
  Coffee, 
  GraduationCap, 
  Building,
  UserX,
  X
} from 'lucide-react';
import { 
  DEMO_STAFF, 
  DEMO_ATHLETES, 
  DEMO_ATTENDANCE, 
  DEMO_HOLIDAYS, 
  DEMO_SESSIONS 
} from '../lib/supabase';
import { StaffAttendanceRecord, StaffHoliday } from '../types';

export interface AttendanceViewProps {
  initialTab?: 'staff' | 'athletes' | 'interns' | 'holidays';
}

export const AttendanceView: React.FC<AttendanceViewProps> = ({ initialTab = 'staff' }) => {
  const { role, user } = useAuth();
  const [selectedDate, setSelectedDate] = useState(new Date().toISOString().slice(0, 10));
  const [activeTab, setActiveTab] = useState<'staff' | 'athletes' | 'interns' | 'holidays'>(initialTab);

  useEffect(() => {
    if (initialTab) {
      setActiveTab(initialTab);
    }
  }, [initialTab]);
  
  // Clock in widget
  const [clockedIn, setClockedIn] = useState(false);
  const [clockInTime, setClockInTime] = useState<string | null>(null);
  
  // Staff records
  const [staffRecords, setStaffRecords] = useState<StaffAttendanceRecord[]>(DEMO_ATTENDANCE);
  const [holidays, setHolidays] = useState<StaffHoliday[]>(DEMO_HOLIDAYS);
  const [showAddHolidayModal, setShowAddHolidayModal] = useState(false);
  const [holidayForm, setHolidayForm] = useState({
    date: new Date().toISOString().slice(0, 10),
    name: '',
    type: 'Centre Mandatory' as StaffHoliday['holiday_type']
  });

  // Load staff attendance and holidays from Supabase
  useEffect(() => {
    let isMounted = true;
    apiGetTable('staff_attendance').then((dbAtt) => {
      if (dbAtt && dbAtt.length > 0 && isMounted) {
        const formatted: StaffAttendanceRecord[] = dbAtt.map((r: any) => ({
          id: r.id,
          staff_id: r.staff_id || r.id,
          staff_name: r.staff_name || 'Staff Member',
          department_name: 'Sports Science & Medicine',
          date: r.date || new Date().toISOString().slice(0, 10),
          clock_in: r.clock_in ? new Date(r.clock_in).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '09:00 AM',
          clock_out: r.clock_out ? new Date(r.clock_out).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : null,
          status: (r.status as StaffAttendanceRecord['status']) || 'Present',
          total_hours: Number(r.total_hours) || 8.0,
          lunch_override: false,
          shift_hours: r.total_hours ? `${r.total_hours} hrs` : '8.0 hrs'
        }));
        setStaffRecords(formatted);
      }
    }).catch(err => console.warn('Could not fetch attendance from DB:', err));

    apiGetTable('staff_holidays').then((dbHol) => {
      if (dbHol && dbHol.length > 0 && isMounted) {
        setHolidays(dbHol);
      }
    }).catch(err => console.warn('Could not fetch holidays from DB:', err));

    return () => { isMounted = false; };
  }, []);

  // Intern records
  const [internAttendance, setInternAttendance] = useState<any[]>([]);

  // Athlete arrivals
  const [athleteCheckIns, setAthleteCheckIns] = useState(
    DEMO_SESSIONS.map(s => ({
      ...s,
      arrived: s.status === 'in_progress' || s.status === 'completed',
      arrivalTime: s.status === 'in_progress' ? '09:50 AM' : null
    }))
  );

  const handleClockIn = () => {
    const time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    setClockInTime(time);
    setClockedIn(true);
  };

  const handleClockOut = () => {
    setClockedIn(false);
  };

  const toggleLunchOverride = (staffId: number) => {
    setStaffRecords(staffRecords.map(s => 
      s.staff_id === staffId ? { ...s, lunch_override: !s.lunch_override } : s
    ));
  };

  const changeDutyStatus = (staffId: number, newStatus: StaffAttendanceRecord['status']) => {
    setStaffRecords(staffRecords.map(s =>
      s.staff_id === staffId ? { ...s, status: newStatus } : s
    ));
  };

  const toggleAthleteArrival = (sessionId: number) => {
    setAthleteCheckIns(athleteCheckIns.map(a =>
      a.id === sessionId ? { 
        ...a, 
        arrived: !a.arrived, 
        arrivalTime: !a.arrived ? new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : null 
      } : a
    ));
  };

  const handleAddHoliday = (e: React.FormEvent) => {
    e.preventDefault();
    const newHol: StaffHoliday = {
      id: holidays.length + 1,
      holiday_date: holidayForm.date,
      holiday_name: holidayForm.name,
      holiday_type: holidayForm.type
    };
    setHolidays([...holidays, newHol]);
    setShowAddHolidayModal(false);

    // Persist to Supabase staff_holidays table
    apiInsertRecord('staff_holidays', {
      holiday_date: newHol.holiday_date,
      holiday_name: newHol.holiday_name,
      holiday_type: newHol.holiday_type
    }).catch(err => console.warn('Supabase staff_holidays insert note:', err));
  };

  const exportStaffAttendanceCSV = () => {
    const headers = 'Staff ID,Name,Department,Date,Clock In,Clock Out,Status,Total Hours,Lunch Override\n';
    const rows = staffRecords.map(s => `${s.staff_id},"${s.staff_name}","${s.department_name || 'Sports Science'}",${s.date},${s.clock_in || '-'},${s.clock_out || '-'},${s.status},${s.total_hours},${s.lunch_override ? 'YES' : 'NO'}`).join('\n');
    const blob = new Blob([headers + rows], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `CSS_Staff_Attendance_${selectedDate}.csv`;
    a.click();
  };

  const exportInternAttendanceCSV = () => {
    const headers = 'ID,Name,College,Department,Clock In,Clock Out,Status,Attendance Pct\n';
    const rows = internAttendance.map(i => `${i.id},"${i.name}","${i.college}","${i.dept}",${i.clockIn || '-'},${i.clockOut || '-'},${i.status},${i.attendancePct}%`).join('\n');
    const blob = new Blob([headers + rows], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `CSS_Intern_Attendance_${selectedDate}.csv`;
    a.click();
  };

  return (
    <div className="space-y-6">
      {/* Top Banner / Clock In Widget */}
      <div className="bg-gradient-to-r from-blue-700 via-blue-600 to-indigo-700 rounded-3xl p-6 text-white shadow-xl flex flex-col md:flex-row items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2 mb-1">
            <Clock className="w-5 h-5 text-blue-200" />
            <h2 className="text-xl font-extrabold tracking-tight">Biometric & Duty Attendance Hub</h2>
          </div>
          <p className="text-xs text-blue-100 max-w-xl">
            Record specialist clinic duty shifts, lunch breaks, intern punches, and athlete appointment arrivals.
          </p>
        </div>

        <div className="flex items-center gap-4 bg-white/10 backdrop-blur-md p-3.5 rounded-2xl border border-white/20">
          <div>
            <p className="text-3xs uppercase tracking-wider text-blue-200 font-extrabold">My Duty Status</p>
            <p className="text-sm font-black">{clockedIn ? `Clocked In (${clockInTime})` : 'Not Clocked In'}</p>
          </div>
          {clockedIn ? (
            <button
              onClick={handleClockOut}
              className="px-4 py-2 bg-rose-500 hover:bg-rose-600 text-white rounded-xl text-xs font-bold transition shadow-sm"
            >
              Clock Out
            </button>
          ) : (
            <button
              onClick={handleClockIn}
              className="px-4 py-2 bg-emerald-500 hover:bg-emerald-600 text-white rounded-xl text-xs font-bold transition shadow-sm"
            >
              Clock In Now
            </button>
          )}
        </div>
      </div>

      {/* Tabs and Date Bar (Legacy PHP Style) */}
      <div className="flex flex-col sm:flex-row items-center justify-between gap-4">
        <div className="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1 shadow-xs">
          <button
            onClick={() => setActiveTab('staff')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'staff'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <UserCheck className="w-3.5 h-3.5" />
            Specialists ({staffRecords.length})
          </button>

          <button
            onClick={() => setActiveTab('athletes')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'athletes'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Calendar className="w-3.5 h-3.5" />
            Patient Check-Ins ({athleteCheckIns.length})
          </button>

          <button
            onClick={() => setActiveTab('interns')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'interns'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <GraduationCap className="w-3.5 h-3.5" />
            Intern Punches ({internAttendance.length})
          </button>

          <button
            onClick={() => setActiveTab('holidays')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'holidays'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Building className="w-3.5 h-3.5" />
            Holidays ({holidays.length})
          </button>
        </div>

        <div className="flex items-center gap-2 bg-white/90 backdrop-blur-2xl border border-white/50 px-3 py-1.5 rounded-xl text-xs shadow-xs">
          <Calendar className="w-4 h-4 text-slate-400" />
          <input
            type="date"
            value={selectedDate}
            onChange={(e) => setSelectedDate(e.target.value)}
            className="outline-none text-slate-700 font-bold"
          />
        </div>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* TAB 1: STAFF & SPECIALISTS ATTENDANCE */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'staff' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Specialist Duty Rosters & Daily Shift Records</h3>
            <button
              onClick={exportStaffAttendanceCSV}
              className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
            >
              <Download className="w-3.5 h-3.5" /> Export Staff Attendance CSV
            </button>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Staff Member</th>
                <th className="px-5 py-3.5">Department</th>
                <th className="px-5 py-3.5">Clock In</th>
                <th className="px-5 py-3.5">Duty Status</th>
                <th className="px-5 py-3.5">Shift Hours</th>
                <th className="px-5 py-3.5">Lunch Break Override</th>
                <th className="px-5 py-3.5 text-right">Quick Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {staffRecords.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-5 py-8 text-center text-slate-400">
                    <UserCheck className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No staff attendance records logged for this date</p>
                  </td>
                </tr>
              ) : (
                staffRecords.map(rec => (
                  <tr key={rec.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-bold text-slate-900">{rec.staff_name}</td>
                    <td className="px-5 py-3.5 text-slate-600">{rec.department_name || 'Physiotherapy'}</td>
                    <td className="px-5 py-3.5 font-mono text-slate-700">{rec.clock_in || '-'}</td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold ${
                        rec.status === 'Present' ? 'bg-emerald-100 text-emerald-800' :
                        rec.status === 'On Duty' ? 'bg-blue-100 text-blue-800' :
                        rec.status === 'Late' ? 'bg-amber-100 text-amber-800' :
                        'bg-rose-100 text-rose-800'
                      }`}>
                        {rec.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 font-mono font-bold text-slate-800">{rec.total_hours} hrs</td>
                    <td className="px-5 py-3.5">
                      <button
                        onClick={() => toggleLunchOverride(rec.staff_id)}
                        className={`px-2.5 py-1 rounded-lg text-3xs font-bold transition flex items-center gap-1 ${
                          rec.lunch_override 
                            ? 'bg-purple-100 text-purple-800 border border-purple-200' 
                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                        }`}
                      >
                        <Coffee className="w-3 h-3" />
                        {rec.lunch_override ? 'Exempt / Active Duty' : 'Standard 45m'}
                      </button>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <select
                        value={rec.status}
                        onChange={(e) => changeDutyStatus(rec.staff_id, e.target.value as any)}
                        className="text-2xs bg-slate-50 border border-slate-200 rounded-lg p-1 font-bold text-slate-700"
                      >
                        <option value="Present">Present</option>
                        <option value="On Duty">On Duty (Camp)</option>
                        <option value="Late">Late</option>
                        <option value="Half-day">Half-day</option>
                        <option value="Absent">Absent</option>
                      </select>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 2: ATHLETE & PATIENT SESSION CHECK-IN */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'athletes' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="font-extrabold text-sm text-slate-900">Today's Scheduled Consultations & Arrival Register</h3>
            <span className="text-2xs font-bold text-slate-400">
              {athleteCheckIns.filter(a => a.arrived).length} of {athleteCheckIns.length} Arrived
            </span>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Athlete / Patient</th>
                <th className="px-5 py-3.5">Department</th>
                <th className="px-5 py-3.5">Specialist</th>
                <th className="px-5 py-3.5">Slot Time</th>
                <th className="px-5 py-3.5">Arrival Timestamp</th>
                <th className="px-5 py-3.5">Session Status</th>
                <th className="px-5 py-3.5 text-right">Frontdesk Check-in</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {athleteCheckIns.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-5 py-8 text-center text-slate-400">
                    <Calendar className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No athlete consultation check-ins scheduled for today</p>
                  </td>
                </tr>
              ) : (
                athleteCheckIns.map(item => (
                  <tr key={item.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5">
                      <p className="font-bold text-slate-900">{item.athlete_name}</p>
                      <p className="text-3xs text-slate-400 font-mono">{item.athlete_uid}</p>
                    </td>
                    <td className="px-5 py-3.5 text-slate-600">{item.department_name}</td>
                    <td className="px-5 py-3.5 font-bold text-slate-800">{item.specialist_name}</td>
                    <td className="px-5 py-3.5 font-mono text-slate-700">{item.scheduled_time}</td>
                    <td className="px-5 py-3.5 font-mono text-emerald-600 font-bold">
                      {item.arrivalTime || 'Awaiting Arrival'}
                    </td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2 py-0.5 rounded text-3xs font-bold ${
                        item.status === 'in_progress' ? 'bg-emerald-100 text-emerald-800 animate-pulse' :
                        item.status === 'completed' ? 'bg-blue-100 text-blue-800' :
                        'bg-slate-100 text-slate-600'
                      }`}>
                        {item.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <button
                        onClick={() => toggleAthleteArrival(item.id)}
                        className={`px-3 py-1.5 rounded-xl text-xs font-bold transition ${
                          item.arrived
                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                            : 'bg-blue-600 text-white hover:bg-blue-700 shadow-xs'
                        }`}
                      >
                        {item.arrived ? '✓ Check-in Confirmed' : 'Mark Arrived'}
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 3: INTERN ATTENDANCE & BIOMETRIC LOG */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'interns' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Clinical Intern Daily Biometric Attendance</h3>
              <p className="text-3xs text-slate-400">Internship certification requires minimum 85% attendance across clinical postings</p>
            </div>
            <button
              onClick={exportInternAttendanceCSV}
              className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
            >
              <Download className="w-3.5 h-3.5" /> Export Intern Attendance CSV
            </button>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Intern Name</th>
                <th className="px-5 py-3.5">Affiliated College</th>
                <th className="px-5 py-3.5">Clinical Posting</th>
                <th className="px-5 py-3.5">Punch In</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5">Cumulative Attendance</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {internAttendance.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-5 py-8 text-center text-slate-400">
                    <GraduationCap className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No intern attendance logs recorded for this date</p>
                  </td>
                </tr>
              ) : (
                internAttendance.map(intern => (
                  <tr key={intern.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-bold text-slate-900">{intern.name}</td>
                    <td className="px-5 py-3.5 text-slate-600">{intern.college}</td>
                    <td className="px-5 py-3.5 font-bold text-blue-600">{intern.dept}</td>
                    <td className="px-5 py-3.5 font-mono text-slate-700">{intern.clockIn || '-'}</td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2.5 py-1 rounded-lg text-3xs font-extrabold ${
                        intern.status === 'Present' ? 'bg-emerald-100 text-emerald-800' :
                        intern.status === 'Late' ? 'bg-amber-100 text-amber-800' :
                        'bg-purple-100 text-purple-800'
                      }`}>
                        {intern.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5">
                      <div className="flex items-center gap-2">
                        <span className={`font-black font-mono ${
                          intern.attendancePct >= 90 ? 'text-emerald-600' :
                          intern.attendancePct >= 85 ? 'text-blue-600' :
                          'text-rose-600'
                        }`}>
                          {intern.attendancePct}%
                        </span>
                        {intern.attendancePct < 85 && (
                          <span className="px-1.5 py-0.5 bg-rose-50 text-rose-700 text-3xs font-bold rounded border border-rose-200">
                            Below Min Criteria
                          </span>
                        )}
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 4: OFFICIAL HOLIDAY CALENDAR */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'holidays' && (
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Centre Official Holiday Calendar</h3>
              <p className="text-3xs text-slate-400">Scheduled clinical closures, state gazetted holidays, and national festivals</p>
            </div>
            {['Admin', 'Super Admin', 'Director', 'Centre Head'].includes(role) && (
              <button
                onClick={() => setShowAddHolidayModal(true)}
                className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5"
              >
                <Plus className="w-3.5 h-3.5" /> Add Official Holiday
              </button>
            )}
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
            {holidays.map(hol => (
              <div key={hol.id} className="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                <span className="text-3xs uppercase font-extrabold text-blue-600">{hol.holiday_type}</span>
                <h4 className="font-bold text-slate-900 text-sm">{hol.holiday_name}</h4>
                <p className="text-xs font-mono text-slate-500 flex items-center gap-1">
                  <Calendar className="w-3.5 h-3.5 text-slate-400" />
                  {hol.holiday_date}
                </p>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: ADD HOLIDAY */}
      {/* ------------------------------------------------------------- */}
      {showAddHolidayModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Calendar className="w-4 h-4 text-blue-600" />
                Add Centre Official Holiday
              </h3>
              <button onClick={() => setShowAddHolidayModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleAddHoliday} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Holiday Name</label>
                <input
                  type="text"
                  required
                  value={holidayForm.name}
                  onChange={(e) => setHolidayForm({ ...holidayForm, name: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Date</label>
                <input
                  type="date"
                  required
                  value={holidayForm.date}
                  onChange={(e) => setHolidayForm({ ...holidayForm, date: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Holiday Classification</label>
                <select
                  value={holidayForm.type}
                  onChange={(e) => setHolidayForm({ ...holidayForm, type: e.target.value as any })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  <option value="Centre Mandatory">Centre Mandatory Closure</option>
                  <option value="National">National Holiday</option>
                  <option value="Festival">Festival Holiday</option>
                </select>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowAddHolidayModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700"
                >
                  Save Holiday
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
