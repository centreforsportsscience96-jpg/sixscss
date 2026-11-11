import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { GraduationCap, Users, Calendar, Award, Building, BookOpen, CheckCircle, Clock, Plus, Search, Filter } from 'lucide-react';
import { DEMO_STAFF } from '../lib/supabase';

interface Intern {
  id: number;
  intern_id: string;
  name: string;
  email: string;
  phone: string;
  college: string;
  batch: string;
  assigned_mentor: string;
  department: string;
  duration_months: number;
  start_date: string;
  attendance_pct: number;
  assessment_score: number;
  status: 'Active' | 'Completed' | 'Pending Evaluation';
}

const DEMO_INTERNS: Intern[] = [
  { id: 1, intern_id: 'INT-2026-01', name: 'Kavya S.', email: 'kavya.int@sixscss.com', phone: '+91 98450 11223', college: 'Hosmat College of Physiotherapy', batch: 'Batch 2026-A', assigned_mentor: 'Dr. Arunkumar', department: 'Physiotherapy', duration_months: 6, start_date: '2026-06-01', attendance_pct: 94, assessment_score: 88, status: 'Active' },
  { id: 2, intern_id: 'INT-2026-02', name: 'Nikhil Gowda', email: 'nikhil.int@sixscss.com', phone: '+91 98450 22334', college: 'Ramaiah College of Physiotherapy', batch: 'Batch 2026-A', assigned_mentor: 'Dr. Rajesh', department: 'Biomechanics', duration_months: 6, start_date: '2026-06-01', attendance_pct: 91, assessment_score: 82, status: 'Active' },
  { id: 3, intern_id: 'INT-2026-03', name: 'Pooja Hegde', email: 'pooja.int@sixscss.com', phone: '+91 98450 33445', college: 'KMC Mangalore (Sports Medicine)', batch: 'Batch 2026-B', assigned_mentor: 'Coach Vikram', department: 'Strength & Conditioning', duration_months: 3, start_date: '2026-09-01', attendance_pct: 96, assessment_score: 92, status: 'Active' },
  { id: 4, intern_id: 'INT-2026-04', name: 'Aditya Rao', email: 'aditya.int@sixscss.com', phone: '+91 98450 44556', college: 'Padmashree Institute of Clinical Research', batch: 'Batch 2026-B', assigned_mentor: 'Dr. Sneha', department: 'Sports Nutrition', duration_months: 3, start_date: '2026-09-01', attendance_pct: 88, assessment_score: 79, status: 'Active' },
  { id: 5, intern_id: 'INT-2026-05', name: 'Snehal Patil', email: 'snehal.int@sixscss.com', phone: '+91 98450 55667', college: 'Manipal College of Health Professions', batch: 'Batch 2025-C', assigned_mentor: 'Dr. Arunkumar', department: 'Physiotherapy', duration_months: 6, start_date: '2025-11-01', attendance_pct: 98, assessment_score: 95, status: 'Completed' }
];

export const InternsView: React.FC = () => {
  const { role } = useAuth();
  const [interns, setInterns] = useState<Intern[]>(DEMO_INTERNS);
  const [activeSubTab, setActiveSubTab] = useState<'roster' | 'mentors' | 'assessments' | 'colleges'>('roster');
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedBatch, setSelectedBatch] = useState('All');

  const filteredInterns = interns.filter(i => {
    const matchesSearch = i.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
                          i.college.toLowerCase().includes(searchQuery.toLowerCase()) ||
                          i.intern_id.toLowerCase().includes(searchQuery.toLowerCase());
    const matchesBatch = selectedBatch === 'All' || i.batch === selectedBatch;
    return matchesSearch && matchesBatch;
  });

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <GraduationCap className="w-6 h-6 text-blue-600" />
            <h2 className="text-xl font-bold text-slate-900">Internship Management & Learning Hub</h2>
          </div>
          <p className="text-xs text-slate-500">
            Monitor clinical intern batches, mentor rotation, competency evaluations, and college credentials.
          </p>
        </div>
        {['Super Admin', 'Director', 'Centre Head', 'Intern Coordinator'].includes(role) && (
          <button className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-sm">
            <Plus className="w-4 h-4" /> Enroll New Intern
          </button>
        )}
      </div>

      {/* KPI Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Active Interns</span>
            <div className="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
              <Users className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{interns.filter(i => i.status === 'Active').length}</p>
          <p className="text-3xs text-slate-400 mt-1">Across 4 departments</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Partner Colleges</span>
            <div className="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold">
              <Building className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">6 Colleges</p>
          <p className="text-3xs text-slate-400 mt-1">Physiotherapy & Sports Med</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Avg Attendance</span>
            <div className="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
              <Clock className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-emerald-600 mt-2">93.4%</p>
          <p className="text-3xs text-slate-400 mt-1">Biometric verified</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Avg Evaluation</span>
            <div className="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
              <Award className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-purple-600 mt-2">87.2 / 100</p>
          <p className="text-3xs text-slate-400 mt-1">Case study & bedside viva</p>
        </div>
      </div>

      {/* Sub Tabs */}
      <div className="flex flex-col sm:flex-row items-center justify-between gap-4 border-b border-slate-200 pb-3">
        <div className="flex items-center gap-2">
          <button
            onClick={() => setActiveSubTab('roster')}
            className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
              activeSubTab === 'roster'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }`}
          >
            Intern Roster
          </button>
          <button
            onClick={() => setActiveSubTab('mentors')}
            className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
              activeSubTab === 'mentors'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }`}
          >
            Mentor Assignments
          </button>
          <button
            onClick={() => setActiveSubTab('assessments')}
            className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
              activeSubTab === 'assessments'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }`}
          >
            Assessments & Grading
          </button>
          <button
            onClick={() => setActiveSubTab('colleges')}
            className={`px-4 py-2 rounded-xl text-xs font-bold transition ${
              activeSubTab === 'colleges'
                ? 'bg-blue-600 text-white shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }`}
          >
            Affiliated Colleges
          </button>
        </div>

        <div className="flex items-center gap-3 w-full sm:w-auto">
          <div className="relative flex-1 sm:w-64">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
            <input
              type="text"
              placeholder="Search intern, college..."
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              className="w-full pl-9 pr-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs outline-none focus:border-blue-600"
            />
          </div>
          <select
            value={selectedBatch}
            onChange={(e) => setSelectedBatch(e.target.value)}
            className="px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs outline-none text-slate-700 font-semibold"
          >
            <option value="All">All Batches</option>
            <option value="Batch 2026-A">Batch 2026-A</option>
            <option value="Batch 2026-B">Batch 2026-B</option>
            <option value="Batch 2025-C">Batch 2025-C</option>
          </select>
        </div>
      </div>

      {/* Content Rendering Based on SubTab */}
      {activeSubTab === 'roster' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Intern Name</th>
                <th className="px-5 py-3.5">Batch</th>
                <th className="px-5 py-3.5">College / Institution</th>
                <th className="px-5 py-3.5">Assigned Mentor</th>
                <th className="px-5 py-3.5">Attendance</th>
                <th className="px-5 py-3.5">Evaluation</th>
                <th className="px-5 py-3.5">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredInterns.map((intern) => (
                <tr key={intern.id} className="hover:bg-slate-50/80 transition">
                  <td className="px-5 py-3.5 font-bold text-slate-900 flex items-center gap-2.5">
                    <div className="w-7 h-7 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-2xs">
                      {intern.name.charAt(0)}
                    </div>
                    <div>
                      <p>{intern.name}</p>
                      <p className="text-3xs text-slate-400 font-mono">{intern.intern_id}</p>
                    </div>
                  </td>
                  <td className="px-5 py-3.5 font-semibold text-slate-700">{intern.batch}</td>
                  <td className="px-5 py-3.5 text-slate-600 max-w-xs truncate">{intern.college}</td>
                  <td className="px-5 py-3.5 font-medium text-blue-700">{intern.assigned_mentor}</td>
                  <td className="px-5 py-3.5">
                    <span className="font-bold text-slate-800">{intern.attendance_pct}%</span>
                  </td>
                  <td className="px-5 py-3.5">
                    <span className="font-bold text-slate-800">{intern.assessment_score} / 100</span>
                  </td>
                  <td className="px-5 py-3.5">
                    <span className={`px-2.5 py-1 rounded-full text-3xs font-bold ${
                      intern.status === 'Active'
                        ? 'bg-blue-100 text-blue-800'
                        : 'bg-emerald-100 text-emerald-800'
                    }`}>
                      {intern.status}
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {activeSubTab === 'mentors' && (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {DEMO_STAFF.map((staff) => (
            <div key={staff.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-3">
              <div className="flex items-center justify-between">
                <h3 className="font-bold text-slate-900 text-sm">{staff.full_name}</h3>
                <span className="px-2 py-0.5 rounded-full text-3xs font-bold bg-blue-100 text-blue-800">
                  Mentor
                </span>
              </div>
              <p className="text-2xs text-slate-500">{staff.department_name}</p>
              <div className="pt-3 border-t border-slate-100 text-2xs space-y-1.5">
                <div className="flex justify-between">
                  <span className="text-slate-500">Mentees Mapped:</span>
                  <span className="font-bold text-slate-800">
                    {interns.filter(i => i.assigned_mentor === staff.full_name).length} Interns
                  </span>
                </div>
                <div className="flex justify-between">
                  <span className="text-slate-500">Contact:</span>
                  <span className="text-slate-600">{staff.email}</span>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {activeSubTab === 'assessments' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-4">
          <div className="flex items-center justify-between">
            <h3 className="font-bold text-slate-900 text-sm">Clinical Competency Assessments</h3>
            <button className="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-bold">
              + New Evaluation Scorecard
            </button>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div className="p-3 bg-slate-50 rounded-xl border border-slate-200">
              <p className="font-bold text-slate-800">Module 1: Subjective History & Assessment</p>
              <p className="text-2xs text-slate-500 mt-1">Passing standard: 75% • Weightage: 25%</p>
            </div>
            <div className="p-3 bg-slate-50 rounded-xl border border-slate-200">
              <p className="font-bold text-slate-800">Module 2: ROM, MMT & Special Ortho Tests</p>
              <p className="text-2xs text-slate-500 mt-1">Passing standard: 80% • Weightage: 35%</p>
            </div>
            <div className="p-3 bg-slate-50 rounded-xl border border-slate-200">
              <p className="font-bold text-slate-800">Module 3: Clinical Reasoning & Ethics</p>
              <p className="text-2xs text-slate-500 mt-1">Passing standard: 80% • Weightage: 40%</p>
            </div>
          </div>
        </div>
      )}

      {activeSubTab === 'colleges' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-4">
          <h3 className="font-bold text-slate-900 text-sm">Affiliated Colleges & Institutions</h3>
          <div className="divide-y divide-slate-100 text-xs">
            <div className="py-3 flex justify-between items-center">
              <div>
                <p className="font-bold text-slate-800">Hosmat College of Physiotherapy</p>
                <p className="text-2xs text-slate-500">MOU Active • 10 Seats per batch • Coordinator: Dr. Sharan</p>
              </div>
              <span className="px-2.5 py-1 rounded-full text-3xs font-bold bg-emerald-100 text-emerald-800">Active MOU</span>
            </div>
            <div className="py-3 flex justify-between items-center">
              <div>
                <p className="font-bold text-slate-800">Ramaiah College of Physiotherapy</p>
                <p className="text-2xs text-slate-500">MOU Active • 8 Seats per batch • Coordinator: Dr. Geetha</p>
              </div>
              <span className="px-2.5 py-1 rounded-full text-3xs font-bold bg-emerald-100 text-emerald-800">Active MOU</span>
            </div>
            <div className="py-3 flex justify-between items-center">
              <div>
                <p className="font-bold text-slate-800">Manipal College of Health Professions</p>
                <p className="text-2xs text-slate-500">MOU Active • 6 Seats per batch • Coordinator: Dr. Vinod</p>
              </div>
              <span className="px-2.5 py-1 rounded-full text-3xs font-bold bg-emerald-100 text-emerald-800">Active MOU</span>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
