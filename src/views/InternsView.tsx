import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { 
  GraduationCap, 
  Users, 
  Calendar, 
  Award, 
  Building, 
  BookOpen, 
  CheckCircle, 
  Clock, 
  Plus, 
  Search, 
  Filter, 
  Printer, 
  Download, 
  RotateCw, 
  Star,
  FileCheck,
  ShieldCheck,
  X
} from 'lucide-react';
import { 
  DEMO_STAFF, 
  DEMO_INTERN_MENTORS, 
  DEMO_WEEKLY_EVALUATIONS 
} from '../lib/supabase';
import { InternMentorAssignment, InternWeeklyEvaluation } from '../types';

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

const DEMO_INTERNS: Intern[] = [];

export interface InternsViewProps {
  initialSubTab?: 'roster' | 'mentors' | 'evaluations' | 'batch_link' | 'feedback' | 'colleges' | 'certificate' | 'rules';
}

export const InternsView: React.FC<InternsViewProps> = ({ initialSubTab = 'roster' }) => {
  const { role } = useAuth();
  const [interns, setInterns] = useState<Intern[]>(DEMO_INTERNS);
  const [mentors, setMentors] = useState<InternMentorAssignment[]>(DEMO_INTERN_MENTORS);
  const [evaluations, setEvaluations] = useState<InternWeeklyEvaluation[]>(DEMO_WEEKLY_EVALUATIONS);
  const [activeSubTab, setActiveSubTab] = useState<'roster' | 'mentors' | 'evaluations' | 'batch_link' | 'feedback' | 'colleges' | 'certificate' | 'rules'>(initialSubTab);
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedBatch, setSelectedBatch] = useState('All');

  // Synchronize with navigation prop
  React.useEffect(() => {
    if (initialSubTab) {
      setActiveSubTab(initialSubTab);
    }
  }, [initialSubTab]);

  // Partner Colleges State (Legacy manage_colleges.php)
  const [collegesList, setCollegesList] = useState([
    { id: 1, name: 'Hosmat College of Physiotherapy', coordinator: 'Annie', phone: '8660781904', email: 'hhei.bng@gmail.com' },
    { id: 2, name: 'The Oxford College of Physiotherapy', coordinator: 'Janani Radhakrishnan', phone: '8825934550', email: 'jananiradhakrishnan11@gmail.com' },
    { id: 3, name: 'Acharya Institute', coordinator: 'Dr. Meghana (PT)', phone: '8617449290', email: 'meghana@acharya.ac.in' },
    { id: 4, name: 'Sanjay Gandhi Institute', coordinator: 'Academic Office', phone: '080-26564516', email: 'info@sgi-edu.in' },
    { id: 5, name: 'R V College of Physiotherapy', coordinator: 'HOD Clinical', phone: '080-26561122', email: 'rvphysio@rvei.edu.in' },
    { id: 6, name: 'Hillside College of Physiotherapy', coordinator: 'Placement Cell', phone: '080-26642312', email: 'info@hillside.edu.in' }
  ]);

  // Batch Link & Quotas State (Legacy batch_link.php)
  const [batchCodes, setBatchCodes] = useState([
    { code: '001/11/26', startDate: '2026-11-01', cap: 50, enrolled: 0, status: 'Active (Accepting Registrations)' },
    { code: '002/10/26', startDate: '2026-10-01', cap: 50, enrolled: 0, status: 'In Progress' }
  ]);
  const [newBatchStartDate, setNewBatchStartDate] = useState('2026-12-01');

  // Evaluation Modal State (Legacy save_specialist_intern_assessment.php)
  const [showEvalModal, setShowEvalModal] = useState(false);
  const [evalForm, setEvalForm] = useState({
    intern_name: '',
    week_number: 1,
    mentor_name: 'Rahul A S (Physiotherapy)',
    clinical_score: 4,
    professionalism_score: 5,
    documentation_score: 4,
    feedback: ''
  });

  // Add Partner College Modal State (Legacy manage_colleges.php)
  const [showAddCollegeModal, setShowAddCollegeModal] = useState(false);
  const [collegeForm, setCollegeForm] = useState({
    name: '',
    coordinator: '',
    phone: '',
    email: ''
  });

  const handleSaveEvaluation = (e: React.FormEvent) => {
    e.preventDefault();
    if (!evalForm.intern_name) return;

    const newEval: InternWeeklyEvaluation = {
      id: Date.now(),
      intern_id: 1,
      intern_name: evalForm.intern_name,
      week_number: Number(evalForm.week_number),
      mentor_name: evalForm.mentor_name,
      clinical_score: Number(evalForm.clinical_score),
      professionalism_score: Number(evalForm.professionalism_score),
      documentation_score: Number(evalForm.documentation_score),
      feedback: evalForm.feedback || 'Demonstrates strong clinical reasoning and patient care.',
      date: new Date().toISOString().slice(0, 10)
    };

    setEvaluations([newEval, ...evaluations]);
    setShowEvalModal(false);
    setEvalForm({
      intern_name: '',
      week_number: 1,
      mentor_name: 'Rahul A S (Physiotherapy)',
      clinical_score: 4,
      professionalism_score: 5,
      documentation_score: 4,
      feedback: ''
    });
  };

  const handleAddCollege = (e: React.FormEvent) => {
    e.preventDefault();
    if (!collegeForm.name) return;

    const newCollege = {
      id: collegesList.length + 1,
      name: collegeForm.name,
      coordinator: collegeForm.coordinator || 'Academic Coordinator',
      phone: collegeForm.phone || '080-XXXXXXXX',
      email: collegeForm.email || 'info@college.edu.in'
    };

    setCollegesList([...collegesList, newCollege]);
    setShowAddCollegeModal(false);
    setCollegeForm({ name: '', coordinator: '', phone: '', email: '' });
  };

  // Feedback State (Legacy intern_feedback_responses.php)
  const [feedbackResponses] = useState<any[]>([]);
  
  const collegeCount = new Set(interns.map(i => i.college)).size;
  const avgAttendance = interns.length > 0 
    ? (interns.reduce((s, i) => s + i.attendance_pct, 0) / interns.length).toFixed(1) + '%' 
    : '0.0%';
  
  // Certificate Preview Modal
  const [certIntern, setCertIntern] = useState<Intern | null>(null);

  // Enroll Modal
  const [showEnrollModal, setShowEnrollModal] = useState(false);
  const [enrollForm, setEnrollForm] = useState({
    name: '',
    email: '',
    phone: '',
    college: 'Hosmat College of Physiotherapy',
    batch: 'Batch 2026-B',
    department: 'Physiotherapy',
    mentor: 'Dr. Arunkumar',
    duration_months: 6
  });

  const handleEnroll = (e: React.FormEvent) => {
    e.preventDefault();
    if (!enrollForm.name) return;

    const newId = interns.length + 1;
    const newIntern: Intern = {
      id: newId,
      intern_id: `INT-2026-0${newId}`,
      name: enrollForm.name,
      email: enrollForm.email || `${enrollForm.name.toLowerCase().replace(/\s+/g, '')}@sixscss.com`,
      phone: enrollForm.phone || '+91 98000 00000',
      college: enrollForm.college,
      batch: enrollForm.batch,
      assigned_mentor: enrollForm.mentor,
      department: enrollForm.department,
      duration_months: Number(enrollForm.duration_months),
      start_date: new Date().toISOString().split('T')[0],
      attendance_pct: 100,
      assessment_score: 85,
      status: 'Active'
    };

    setInterns([...interns, newIntern]);
    setShowEnrollModal(false);
  };

  const filteredInterns = interns.filter(i => {
    const matchesSearch = i.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
                          i.college.toLowerCase().includes(searchQuery.toLowerCase()) ||
                          i.intern_id.toLowerCase().includes(searchQuery.toLowerCase());
    const matchesBatch = selectedBatch === 'All' || i.batch === selectedBatch;
    return matchesSearch && matchesBatch;
  });

  const exportMentorsCSV = () => {
    const headers = 'ID,Intern,Mentor,Department,Rotation Start,Rotation End,Status\n';
    const rows = mentors.map(m => `${m.id},"${m.intern_name}","${m.mentor_name}","${m.department}",${m.rotation_start},${m.rotation_end},${m.status}`).join('\n');
    const blob = new Blob([headers + rows], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `CSS_Mentor_Rotation_Schedule.csv`;
    a.click();
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <GraduationCap className="w-6 h-6 text-blue-600" />
            <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">Internship Management & Learning Hub</h2>
          </div>
          <p className="text-2xs text-slate-500 mt-0.5">
            Monitor clinical intern batches, specialist mentor rotations, weekly competency evaluations, and issue graduation certificates
          </p>
        </div>

        <button
          onClick={() => setShowEnrollModal(true)}
          className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
        >
          <Plus className="w-4 h-4" /> Enroll New Intern
        </button>
      </div>

      {/* KPI Overview */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Active Interns</span>
            <div className="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
              <Users className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{interns.filter(i => i.status === 'Active').length}</p>
          <p className="text-3xs text-slate-400 mt-1">Across 4 sports departments</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Affiliated Colleges</span>
            <div className="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold">
              <Building className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-slate-900 mt-2">{collegeCount} Universities</p>
          <p className="text-3xs text-slate-400 mt-1">Accredited university partners</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Avg Attendance</span>
            <div className="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
              <Clock className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-emerald-600 mt-2">{avgAttendance}</p>
          <p className="text-3xs text-slate-400 mt-1">Biometric verified requirement: 85%</p>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs">
          <div className="flex items-center justify-between">
            <span className="text-2xs font-bold uppercase tracking-wider text-slate-500">Graduation Certified</span>
            <div className="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold">
              <Award className="w-4 h-4" />
            </div>
          </div>
          <p className="text-2xl font-black text-purple-600 mt-2">
            {interns.filter(i => i.status === 'Completed').length} Certified
          </p>
          <p className="text-3xs text-slate-400 mt-1">Official certificate issued</p>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <button
          onClick={() => setActiveSubTab('roster')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeSubTab === 'roster'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Users className="w-4 h-4" />
          Intern Roster & Batches ({interns.length})
        </button>

        <button
          onClick={() => setActiveSubTab('mentors')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeSubTab === 'mentors'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <RotateCw className="w-4 h-4" />
          Mentor Rotation Matrix ({mentors.length})
        </button>

        <button
          onClick={() => setActiveSubTab('evaluations')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeSubTab === 'evaluations'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <FileCheck className="w-4 h-4" />
          Weekly Competency Reviews ({evaluations.length})
        </button>

        <button
          onClick={() => setActiveSubTab('certificate')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeSubTab === 'certificate'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Award className="w-4 h-4" />
          Certificate Issuer & Preview
        </button>

        <button
          onClick={() => setActiveSubTab('rules')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeSubTab === 'rules'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <BookOpen className="w-4 h-4" />
          Clinical Guidelines & FAQ
        </button>

        <button
          onClick={() => setActiveSubTab('batch_link')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeSubTab === 'batch_link'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Building className="w-4 h-4" />
          Batch Link & Quotas
        </button>

        <button
          onClick={() => setActiveSubTab('colleges')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeSubTab === 'colleges'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Users className="w-4 h-4" />
          Partner Colleges ({collegesList.length})
        </button>

        <button
          onClick={() => setActiveSubTab('feedback')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 ${
            activeSubTab === 'feedback'
              ? 'bg-blue-600 text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Star className="w-4 h-4" />
          Intern Feedback
        </button>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* SUB-TAB 1: ROSTER & BATCHES */}
      {/* ------------------------------------------------------------- */}
      {activeSubTab === 'roster' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div className="relative w-full sm:w-72">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
              <input
                type="text"
                placeholder="Search intern, college..."
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                className="w-full text-xs pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
              />
            </div>

            <div className="flex items-center gap-2 w-full sm:w-auto">
              <span className="text-2xs font-bold text-slate-400 uppercase">Batch:</span>
              <select
                value={selectedBatch}
                onChange={(e) => setSelectedBatch(e.target.value)}
                className="text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 font-bold text-slate-700 outline-none"
              >
                <option value="All">All Batches</option>
                <option value="Batch 2026-A">Batch 2026-A</option>
                <option value="Batch 2026-B">Batch 2026-B</option>
                <option value="Batch 2025-C">Batch 2025-C</option>
              </select>
            </div>
          </div>

          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Intern ID</th>
                <th className="px-5 py-3.5">Name</th>
                <th className="px-5 py-3.5">Affiliated College</th>
                <th className="px-5 py-3.5">Posting / Dept</th>
                <th className="px-5 py-3.5">Assigned Mentor</th>
                <th className="px-5 py-3.5">Attendance</th>
                <th className="px-5 py-3.5">Clinical Score</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredInterns.length === 0 ? (
                <tr>
                  <td colSpan={9} className="px-5 py-8 text-center text-slate-400">
                    <GraduationCap className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No interns currently registered</p>
                  </td>
                </tr>
              ) : (
                filteredInterns.map(i => (
                  <tr key={i.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-mono font-bold text-blue-600">{i.intern_id}</td>
                    <td className="px-5 py-3.5 font-bold text-slate-900">{i.name}</td>
                    <td className="px-5 py-3.5 text-slate-600">{i.college}</td>
                    <td className="px-5 py-3.5 font-semibold text-slate-800">{i.department}</td>
                    <td className="px-5 py-3.5 text-slate-700">{i.assigned_mentor}</td>
                    <td className="px-5 py-3.5 font-mono font-bold text-emerald-600">{i.attendance_pct}%</td>
                    <td className="px-5 py-3.5 font-mono font-bold text-slate-900">{i.assessment_score}/100</td>
                    <td className="px-5 py-3.5">
                      <span className={`px-2 py-0.5 rounded text-3xs font-extrabold ${
                        i.status === 'Active' ? 'bg-emerald-100 text-emerald-800' :
                        i.status === 'Completed' ? 'bg-purple-100 text-purple-800' :
                        'bg-amber-100 text-amber-800'
                      }`}>
                        {i.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <button
                        onClick={() => setCertIntern(i)}
                        className="px-2.5 py-1 bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-600 font-bold rounded-lg text-2xs transition inline-flex items-center gap-1"
                      >
                        <Award className="w-3 h-3" /> Certificate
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
      {/* SUB-TAB 2: MENTOR ROTATIONS */}
      {/* ------------------------------------------------------------- */}
      {activeSubTab === 'mentors' && (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden p-5 space-y-4">
          <div className="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Intern Mentor Assignment & Clinical Rotation Schedule</h3>
              <p className="text-3xs text-slate-400">Pair clinical interns with senior specialists across physiotherapy, S&C, and biomechanics</p>
            </div>
            <button
              onClick={exportMentorsCSV}
              className="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
            >
              <Download className="w-3.5 h-3.5" /> Export Schedule CSV
            </button>
          </div>

          <table className="w-full text-left text-xs border border-slate-200 rounded-xl overflow-hidden">
            <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
              <tr>
                <th className="px-5 py-3.5">Intern Name</th>
                <th className="px-5 py-3.5">Clinical Specialist Mentor</th>
                <th className="px-5 py-3.5">Assigned Department</th>
                <th className="px-5 py-3.5">Rotation Window</th>
                <th className="px-5 py-3.5">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {mentors.length === 0 ? (
                <tr>
                  <td colSpan={5} className="px-5 py-8 text-center text-slate-400">
                    <Users className="w-8 h-8 mx-auto mb-2 opacity-40" />
                    <p className="font-semibold text-xs">No mentor rotation assignments active</p>
                  </td>
                </tr>
              ) : (
                mentors.map(m => (
                  <tr key={m.id} className="hover:bg-slate-50/50">
                    <td className="px-5 py-3.5 font-bold text-slate-900">{m.intern_name}</td>
                    <td className="px-5 py-3.5 font-bold text-blue-600">{m.mentor_name}</td>
                    <td className="px-5 py-3.5 text-slate-700">{m.department}</td>
                    <td className="px-5 py-3.5 font-mono text-slate-600">{m.rotation_start} to {m.rotation_end}</td>
                    <td className="px-5 py-3.5">
                      <span className="px-2 py-0.5 bg-emerald-100 text-emerald-800 text-3xs font-bold rounded">
                        {m.status}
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
      {/* SUB-TAB 3: WEEKLY COMPETENCY EVALUATIONS */}
      {/* ------------------------------------------------------------- */}
      {activeSubTab === 'evaluations' && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900">Weekly Clinical Competency Evaluation Rubric</h3>
              <p className="text-3xs text-slate-500">Multidisciplinary clinical assessment (save_specialist_intern_assessment.php)</p>
            </div>
            <button
              type="button"
              onClick={() => setShowEvalModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
            >
              <Plus className="w-3.5 h-3.5" /> Evaluate Intern
            </button>
          </div>

          {evaluations.length === 0 ? (
            <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
              <FileCheck className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-500">No weekly evaluations logged</p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {evaluations.map(ev => (
                <div key={ev.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
                  <div className="flex items-center justify-between">
                    <span className="font-mono text-2xs font-extrabold text-blue-600">Week {ev.week_number} Review</span>
                    <span className="text-3xs text-slate-400">{ev.date}</span>
                  </div>

                  <div>
                    <h4 className="font-extrabold text-slate-900 text-base">{ev.intern_name}</h4>
                    <p className="text-xs text-slate-600">Evaluating Specialist: <span className="font-bold text-slate-800">{ev.mentor_name}</span></p>
                  </div>

                  <div className="grid grid-cols-3 gap-2 p-3 bg-slate-50 rounded-xl border border-slate-200 text-center text-xs">
                    <div>
                      <span className="text-3xs uppercase font-extrabold text-slate-400">Clinical Skills</span>
                      <p className="font-black text-slate-900 mt-0.5">{ev.clinical_score} / 5</p>
                    </div>
                    <div>
                      <span className="text-3xs uppercase font-extrabold text-slate-400">Professionalism</span>
                      <p className="font-black text-slate-900 mt-0.5">{ev.professionalism_score} / 5</p>
                    </div>
                    <div>
                      <span className="text-3xs uppercase font-extrabold text-slate-400">Documentation</span>
                      <p className="font-black text-slate-900 mt-0.5">{ev.documentation_score} / 5</p>
                    </div>
                  </div>

                  <div>
                    <span className="text-2xs font-bold text-slate-500 uppercase">Mentor Feedback & Coaching Cues:</span>
                    <p className="text-xs text-slate-700 italic mt-1 bg-blue-50/50 p-2.5 rounded-xl border border-blue-100">
                      "{ev.feedback}"
                    </p>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-TAB 4: CERTIFICATE ISSUER */}
      {/* ------------------------------------------------------------- */}
      {activeSubTab === 'certificate' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
          <div className="border-b border-slate-100 pb-3">
            <h3 className="font-extrabold text-sm text-slate-900">Official Internship Completion Certificate Generation</h3>
            <p className="text-3xs text-slate-400">Certificates are issued to interns who have maintained ≥85% biometric attendance and passed clinical assessments</p>
          </div>

          {interns.length === 0 ? (
            <div className="p-8 text-center bg-slate-50/50 rounded-xl border border-dashed border-slate-200">
              <Award className="w-8 h-8 text-slate-300 mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-500">No intern certificate records found</p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {interns.map(intern => (
                <div key={intern.id} className="p-4 bg-slate-50 rounded-2xl border border-slate-200 flex items-center justify-between">
                  <div>
                    <p className="font-extrabold text-slate-900 text-sm">{intern.name}</p>
                    <p className="text-3xs text-slate-500">{intern.college} • {intern.batch}</p>
                    <p className="text-2xs text-emerald-600 font-bold mt-1">Score: {intern.assessment_score}% • Attendance: {intern.attendance_pct}%</p>
                  </div>
                  <button
                    onClick={() => setCertIntern(intern)}
                    className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                  >
                    <Award className="w-3.5 h-3.5" /> Render Certificate
                  </button>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-TAB 5: CLINICAL RULES & GUIDELINES */}
      {/* ------------------------------------------------------------- */}
      {activeSubTab === 'rules' && (
        <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
          <h3 className="font-extrabold text-sm text-slate-900 border-b border-slate-100 pb-3">
            Clinical Internship Guidelines, Dress Code & Regulations
          </h3>

          <div className="space-y-3 text-xs text-slate-700">
            <div className="p-3 bg-blue-50/60 rounded-xl border border-blue-200 space-y-1">
              <span className="font-bold text-blue-900">1. Attendance & Shift Punctuality</span>
              <p className="text-2xs text-blue-800">
                Interns must maintain a mandatory minimum of 85% attendance across all clinical postings. Shifts begin at 08:30 AM sharp. Late punches beyond 09:00 AM incur half-day deductions.
              </p>
            </div>

            <div className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
              <span className="font-bold text-slate-900">2. Clinical Uniform & Identification</span>
              <p className="text-2xs text-slate-600">
                Navy blue hospital scrubs or CSS white clinical coat with official photo ID badge visible at all times within clinical bays and gym facilities.
              </p>
            </div>

            <div className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
              <span className="font-bold text-slate-900">3. Patient Confidentiality & Medical Records</span>
              <p className="text-2xs text-slate-600">
                All athlete medical imaging, SOAP notes, and physiological tests are strictly protected by medical confidentiality. No unauthorized photography or external transmission of testee data.
              </p>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-TAB 6: BATCH LINK & QUOTAS (Legacy batch_link.php) */}
      {/* ------------------------------------------------------------- */}
      {activeSubTab === 'batch_link' && (
        <div className="space-y-6">
          <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Building className="w-4 h-4 text-blue-600" />
                Batch Registration Link & Capacity Quotas
              </h3>
              <p className="text-3xs text-slate-500 mt-1">
                Generate dedicated cohort onboarding links with an automatic 50-student quota cap (matching legacy batch_link.php).
              </p>
            </div>

            <div className="flex items-center gap-2">
              <input
                type="date"
                value={newBatchStartDate}
                onChange={(e) => setNewBatchStartDate(e.target.value)}
                className="text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 font-bold text-slate-700 outline-none"
              />
              <button
                onClick={() => {
                  const [y, m] = newBatchStartDate.split('-');
                  const newCode = `00${batchCodes.length + 1}/${m}/${y.slice(2)}`;
                  setBatchCodes([...batchCodes, {
                    code: newCode,
                    startDate: newBatchStartDate,
                    cap: 50,
                    enrolled: 0,
                    status: 'Active (Accepting Registrations)'
                  }]);
                  alert(`Batch ${newCode} generated with Day 1 starting on ${newBatchStartDate}.`);
                }}
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
              >
                <Plus className="w-3.5 h-3.5" />
                Create Batch Link
              </button>
            </div>
          </div>

          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                <tr>
                  <th className="px-5 py-3.5">Batch Code</th>
                  <th className="px-5 py-3.5">Program Start Date</th>
                  <th className="px-5 py-3.5">Capacity / Quota</th>
                  <th className="px-5 py-3.5">Batch Status</th>
                  <th className="px-5 py-3.5 text-right">Share Link</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {batchCodes.map((b) => (
                  <tr key={b.code} className="hover:bg-slate-50/80">
                    <td className="px-5 py-4 font-mono font-bold text-blue-600">{b.code}</td>
                    <td className="px-5 py-4 font-medium text-slate-700">{b.startDate}</td>
                    <td className="px-5 py-4 font-bold text-slate-800">
                      {b.enrolled} / {b.cap} enrolled
                      <div className="w-24 bg-slate-100 rounded-full h-1.5 mt-1 overflow-hidden">
                        <div
                          className="bg-blue-600 h-1.5 rounded-full"
                          style={{ width: `${(b.enrolled / b.cap) * 100}%` }}
                        />
                      </div>
                    </td>
                    <td className="px-5 py-4">
                      <span className="px-2.5 py-1 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full text-3xs font-black uppercase">
                        {b.status}
                      </span>
                    </td>
                    <td className="px-5 py-4 text-right">
                      <button
                        onClick={() => {
                          const url = `${window.location.origin}/join?batch=${encodeURIComponent(b.code)}`;
                          navigator.clipboard.writeText(url);
                          alert(`Copied link to clipboard: ${url}`);
                        }}
                        className="px-3 py-1.5 bg-slate-100 hover:bg-blue-50 hover:text-blue-600 text-slate-700 rounded-xl text-3xs font-bold transition inline-flex items-center gap-1.5"
                      >
                        Copy Shareable Link
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-TAB 7: PARTNER COLLEGES DIRECTORY (Legacy manage_colleges.php) */}
      {/* ------------------------------------------------------------- */}
      {activeSubTab === 'colleges' && (
        <div className="space-y-6">
          <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <Users className="w-4 h-4 text-blue-600" />
                Affiliated Colleges & Universities Directory
              </h3>
              <p className="text-3xs text-slate-500 mt-1">
                Institutions linked to CSS internship rotations and coordinator contact matrix (manage_colleges.php).
              </p>
            </div>
            <button
              type="button"
              onClick={() => setShowAddCollegeModal(true)}
              className="px-3.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
            >
              <Plus className="w-3.5 h-3.5" /> Add Partner College
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {collegesList.map((col) => (
              <div key={col.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
                <div className="flex items-start justify-between">
                  <div className="p-2 bg-blue-50 text-blue-600 rounded-xl">
                    <GraduationCap className="w-4 h-4" />
                  </div>
                  <span className="text-3xs font-black uppercase text-slate-400">ID #{col.id}</span>
                </div>
                <div>
                  <h4 className="font-bold text-xs text-slate-900">{col.name}</h4>
                  <p className="text-3xs text-slate-500 mt-0.5">Coordinator: <strong className="text-slate-700">{col.coordinator}</strong></p>
                </div>
                <div className="pt-2 border-t border-slate-100 flex flex-col gap-1 text-3xs text-slate-600 font-mono">
                  <span>📞 {col.phone}</span>
                  <span>✉️ {col.email || 'None on record'}</span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* SUB-TAB 8: INTERN FEEDBACK (Legacy intern_feedback_responses.php) */}
      {/* ------------------------------------------------------------- */}
      {activeSubTab === 'feedback' && (
        <div className="space-y-6">
          <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs">
            <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
              <Star className="w-4 h-4 text-amber-500" />
              Intern Feedback Responses & Exit Ratings
            </h3>
            <p className="text-3xs text-slate-500 mt-1">
              Confidential student reviews on mentorship, clinical exposure, and facility infrastructure (intern_feedback_responses.php).
            </p>
          </div>

          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-8 text-center">
            <div className="w-12 h-12 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center mx-auto mb-3">
              <Star className="w-6 h-6" />
            </div>
            <h4 className="font-bold text-slate-800 text-sm">No Pending Feedback Submissions</h4>
            <p className="text-xs text-slate-500 max-w-md mx-auto mt-1">
              Intern feedback surveys are unlocked automatically during the final 14 days of an intern cohort rotation.
            </p>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 1: ENROLL INTERN */}
      {/* ------------------------------------------------------------- */}
      {showEnrollModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <GraduationCap className="w-4 h-4 text-blue-600" />
                Enroll Clinical Intern
              </h3>
              <button onClick={() => setShowEnrollModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleEnroll} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Full Name</label>
                <input
                  type="text"
                  required
                  placeholder="Intern Name"
                  value={enrollForm.name}
                  onChange={(e) => setEnrollForm({ ...enrollForm, name: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">College / University</label>
                <input
                  type="text"
                  required
                  value={enrollForm.college}
                  onChange={(e) => setEnrollForm({ ...enrollForm, college: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Batch</label>
                  <select
                    value={enrollForm.batch}
                    onChange={(e) => setEnrollForm({ ...enrollForm, batch: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    <option value="Batch 2026-A">Batch 2026-A</option>
                    <option value="Batch 2026-B">Batch 2026-B</option>
                  </select>
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Department</label>
                  <select
                    value={enrollForm.department}
                    onChange={(e) => setEnrollForm({ ...enrollForm, department: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  >
                    <option value="Physiotherapy">Physiotherapy</option>
                    <option value="Biomechanics">Biomechanics</option>
                    <option value="Strength & Conditioning">S&C</option>
                    <option value="Sports Nutrition">Sports Nutrition</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Assigned Mentor</label>
                <select
                  value={enrollForm.mentor}
                  onChange={(e) => setEnrollForm({ ...enrollForm, mentor: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                >
                  {DEMO_STAFF.map(s => (
                    <option key={s.id} value={s.full_name}>{s.full_name} ({s.designation})</option>
                  ))}
                </select>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowEnrollModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm"
                >
                  Confirm Enrollment
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL 2: CERTIFICATE PREVIEW */}
      {/* ------------------------------------------------------------- */}
      {certIntern && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-2xl w-full p-8 shadow-2xl space-y-6">
            <div className="flex items-center justify-between border-b border-slate-200 pb-3">
              <span className="text-2xs font-bold uppercase tracking-wider text-slate-400">Official Credential Preview</span>
              <div className="flex items-center gap-2">
                <button
                  onClick={() => window.print()}
                  className="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                >
                  <Printer className="w-3.5 h-3.5" /> Print Certificate
                </button>
                <button onClick={() => setCertIntern(null)} className="text-slate-400 hover:text-slate-600">
                  <X className="w-5 h-5" />
                </button>
              </div>
            </div>

            {/* Certificate Canvas */}
            <div className="border-8 border-double border-blue-900/40 p-8 rounded-2xl text-center space-y-4 bg-gradient-to-b from-amber-50/30 to-white">
              <div className="flex justify-center mb-2">
                <Award className="w-12 h-12 text-blue-700" />
              </div>

              <h2 className="text-2xl font-black text-slate-900 tracking-tight font-serif">
                CENTRE FOR SPORTS SCIENCE (SIXS)
              </h2>
              <p className="text-3xs uppercase tracking-widest text-slate-500 font-bold">
                Certificate of Clinical Internship & Sports Science Training
              </p>

              <div className="py-2">
                <p className="text-xs text-slate-500">This is proudly presented to</p>
                <h3 className="text-2xl font-black text-blue-900 underline decoration-blue-300 underline-offset-8 mt-1 font-serif">
                  {certIntern.name}
                </h3>
              </div>

              <p className="text-xs text-slate-700 leading-relaxed max-w-lg mx-auto">
                for successfully completing the rigorous <span className="font-bold">{certIntern.duration_months}-Month Clinical Fellowship in Sports {certIntern.department}</span> at the Centre for Sports Science, having demonstrated excellence in musculoskeletal assessment, athletic load monitoring, and evidence-based rehabilitation protocols with a cumulative evaluation score of <span className="font-bold text-slate-900">{certIntern.assessment_score}%</span>.
              </p>

              <div className="pt-8 flex justify-between items-end text-xs">
                <div className="text-center">
                  <div className="w-32 border-b border-slate-400 mb-1 mx-auto" />
                  <p className="font-bold text-slate-800">{certIntern.assigned_mentor}</p>
                  <p className="text-3xs text-slate-400">Clinical Supervisor</p>
                </div>

                <div className="w-16 h-16 rounded-full border-4 border-double border-amber-600/60 flex items-center justify-center text-3xs font-black text-amber-700 uppercase">
                  SEAL
                </div>

                <div className="text-center">
                  <div className="w-32 border-b border-slate-400 mb-1 mx-auto" />
                  <p className="font-bold text-slate-800">Dr. Rajesh</p>
                  <p className="text-3xs text-slate-400">Executive Centre Head</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      )}
    
      {/* ------------------------------------------------------------- */}
      {/* MODAL: EVALUATE INTERN (save_specialist_intern_assessment.php) */}
      {/* ------------------------------------------------------------- */}
      {showEvalModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div className="flex items-center gap-2.5">
                <div className="p-2 bg-blue-50 text-blue-600 rounded-xl">
                  <FileCheck className="w-5 h-5" />
                </div>
                <div>
                  <h3 className="font-extrabold text-slate-900 text-sm">Log Intern Weekly Competency Assessment</h3>
                  <p className="text-3xs text-slate-500">save_specialist_intern_assessment.php</p>
                </div>
              </div>
              <button onClick={() => setShowEvalModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSaveEvaluation} className="space-y-3.5 text-xs">
              <div>
                <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                  Intern Name
                </label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Intern Candidate Name"
                  value={evalForm.intern_name}
                  onChange={(e) => setEvalForm({ ...evalForm, intern_name: e.target.value })}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                    Evaluation Week
                  </label>
                  <select
                    value={evalForm.week_number}
                    onChange={(e) => setEvalForm({ ...evalForm, week_number: Number(e.target.value) })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
                  >
                    <option value={1}>Week 1 - Orientation & Biomechanics</option>
                    <option value={2}>Week 2 - Clinical Specialisation</option>
                    <option value={3}>Week 3 - Supervised Intervention</option>
                    <option value={4}>Week 4 - Independent Review & Exit</option>
                  </select>
                </div>
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                    Evaluating Specialist
                  </label>
                  <input
                    type="text"
                    value={evalForm.mentor_name}
                    onChange={(e) => setEvalForm({ ...evalForm, mentor_name: e.target.value })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 font-bold"
                  />
                </div>
              </div>

              <div className="grid grid-cols-3 gap-2">
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                    Clinical (1-5)
                  </label>
                  <input
                    type="number"
                    min={1}
                    max={5}
                    value={evalForm.clinical_score}
                    onChange={(e) => setEvalForm({ ...evalForm, clinical_score: Number(e.target.value) })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-center font-bold"
                  />
                </div>
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                    Ethics (1-5)
                  </label>
                  <input
                    type="number"
                    min={1}
                    max={5}
                    value={evalForm.professionalism_score}
                    onChange={(e) => setEvalForm({ ...evalForm, professionalism_score: Number(e.target.value) })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-center font-bold"
                  />
                </div>
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                    Records (1-5)
                  </label>
                  <input
                    type="number"
                    min={1}
                    max={5}
                    value={evalForm.documentation_score}
                    onChange={(e) => setEvalForm({ ...evalForm, documentation_score: Number(e.target.value) })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-center font-bold"
                  />
                </div>
              </div>

              <div>
                <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                  Mentor Coaching Feedback & Clinical Cues
                </label>
                <textarea
                  rows={3}
                  value={evalForm.feedback}
                  onChange={(e) => setEvalForm({ ...evalForm, feedback: e.target.value })}
                  placeholder="Record strengths, manual therapy feedback, areas for improvement..."
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800"
                />
              </div>

              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowEvalModal(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl font-bold"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white rounded-xl font-bold hover:bg-blue-700 shadow-sm"
                >
                  Save Evaluation
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: ADD PARTNER COLLEGE (manage_colleges.php)             */}
      {/* ------------------------------------------------------------- */}
      {showAddCollegeModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div className="flex items-center gap-2.5">
                <div className="p-2 bg-blue-50 text-blue-600 rounded-xl">
                  <GraduationCap className="w-5 h-5" />
                </div>
                <div>
                  <h3 className="font-extrabold text-slate-900 text-sm">Add Partner Institution</h3>
                  <p className="text-3xs text-slate-500">manage_colleges.php</p>
                </div>
              </div>
              <button onClick={() => setShowAddCollegeModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleAddCollege} className="space-y-3.5 text-xs">
              <div>
                <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                  College / University Name
                </label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Apollo College of Physiotherapy"
                  value={collegeForm.name}
                  onChange={(e) => setCollegeForm({ ...collegeForm, name: e.target.value })}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
                />
              </div>

              <div>
                <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                  Placement Coordinator Name
                </label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Dr. Ramesh Kumar"
                  value={collegeForm.coordinator}
                  onChange={(e) => setCollegeForm({ ...collegeForm, coordinator: e.target.value })}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                    Contact Phone
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. 9876543210"
                    value={collegeForm.phone}
                    onChange={(e) => setCollegeForm({ ...collegeForm, phone: e.target.value })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800"
                  />
                </div>
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">
                    Coordinator Email
                  </label>
                  <input
                    type="email"
                    placeholder="e.g. coordinator@univ.ac.in"
                    value={collegeForm.email}
                    onChange={(e) => setCollegeForm({ ...collegeForm, email: e.target.value })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800"
                  />
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowAddCollegeModal(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl font-bold"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white rounded-xl font-bold hover:bg-blue-700 shadow-sm"
                >
                  Add Partner College
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
</div>
  );
};
