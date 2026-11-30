import React, { useState, useEffect } from 'react';
import { AthleteRegistration } from '../types';
import { DEMO_PACKAGES, supabase, isSupabaseConfigured } from '../lib/supabase';
import { loadRegistrations, registerAthlete } from '../lib/registrationService';
import { 
  Users, 
  Search, 
  Filter, 
  UserPlus, 
  Eye, 
  Calendar, 
  Check, 
  X, 
  Download,
  Phone,
  Mail,
  Award,
  Star,
  FileText,
  Upload,
  Package,
  Activity,
  Heart,
  ShieldCheck,
  Copy,
  ExternalLink,
  Loader2,
  CheckCircle2,
  AlertTriangle
} from 'lucide-react';

interface AthletesViewProps {
  onNavigate?: (tab: string) => void;
  onSelectTab?: (tab: string) => void;
}

export const AthletesView: React.FC<AthletesViewProps> = ({ onNavigate, onSelectTab }) => {
  const navigate = onNavigate || onSelectTab || (() => {});
  
  // Allocate & Counsellor modal state
  const [showAllocateModal, setShowAllocateModal] = useState(false);
  const [allocateDeptId, setAllocateDeptId] = useState(1);
  const [allocateDate, setAllocateDate] = useState('');
  const [allocateTime, setAllocateTime] = useState('');
  const [isAllocating, setIsAllocating] = useState(false);

  const [showCounsellorModal, setShowCounsellorModal] = useState(false);
  const [counsellorStaffId, setCounsellorStaffId] = useState(3);
  const [counsellingDate, setCounsellingDate] = useState(new Date().toISOString().slice(0, 10));
  const [counsellingTime, setCounsellingTime] = useState('10:00');
  const [isAssigningCounsellor, setIsAssigningCounsellor] = useState(false);
  const [athletes, setAthletes] = useState<AthleteRegistration[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [toastMessage, setToastMessage] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const [categoryFilter, setCategoryFilter] = useState('All');
  const [showModal, setShowModal] = useState(false);
  const [selectedAthlete, setSelectedAthlete] = useState<AthleteRegistration | null>(null);
  const [copiedLink, setCopiedLink] = useState(false);
  
  // Document Upload Modal
  const [showDocModal, setShowDocModal] = useState(false);
  const [docForm, setDocForm] = useState({ name: '', type: 'Radiology / MRI', date: new Date().toISOString().split('T')[0] });

  // Load real registered athletes across Supabase and synchronized offline storage
  useEffect(() => {
    let mounted = true;
    const fetchAthletes = async () => {
      setIsLoading(true);
      try {
        const rows = await loadRegistrations();
        if (mounted) {
          setAthletes(rows);
        }
      } catch (err) {
        console.warn('Error loading registrations:', err);
      } finally {
        if (mounted) setIsLoading(false);
      }
    };
    fetchAthletes();
    return () => {
      mounted = false;
    };
  }, []);

  useEffect(() => {
    if (toastMessage) {
      const timer = setTimeout(() => setToastMessage(null), 4000);
      return () => clearTimeout(timer);
    }
  }, [toastMessage]);

  // Form State for new registration
  const [formData, setFormData] = useState({
    full_name: '',
    dob: '',
    gender: 'Male',
    phone: '',
    email: '',
    category: 'Athlete',
    billing_category: 'Regular',
    sport_type: '',
    blood_group: 'O+',
    dominant_side: 'Right',
    current_role: '',
    visit_purpose: '',
    coach_name: '',
    coach_phone: '',
    payment_mode: 'UPI'
  });

  const handleRegister = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!formData.full_name.trim() || !formData.phone.trim()) {
      setFormError('Please enter athlete full name and valid phone number');
      return;
    }

    setIsSubmitting(true);
    setFormError(null);

    try {
      const res = await registerAthlete({
        full_name: formData.full_name,
        dob: formData.dob || '2004-01-01',
        gender: formData.gender,
        phone: formData.phone,
        email: formData.email,
        category: formData.category,
        billing_category: formData.billing_category,
        sport_type: formData.sport_type || 'General Athletics',
        blood_group: formData.blood_group,
        dominant_side: formData.dominant_side,
        current_role: formData.current_role,
        visit_purpose: formData.visit_purpose,
        coach_name: formData.coach_name,
        coach_phone: formData.coach_phone,
        payment_mode: formData.payment_mode
      });

      if (res.success) {
        setAthletes((prev) => [res.record, ...prev.filter((a) => a.id !== res.record.id)]);
        setShowModal(false);
        setToastMessage(`Patient ${res.record.full_name} (${res.record.athlete_uid}) registered successfully!`);
        setFormData({
          full_name: '',
          dob: '',
          gender: 'Male',
          phone: '',
          email: '',
          category: 'Athlete',
          billing_category: 'Regular',
          sport_type: '',
          blood_group: 'O+',
          dominant_side: 'Right',
          current_role: '',
          visit_purpose: '',
          coach_name: '',
          coach_phone: '',
          payment_mode: 'UPI'
        });
      } else {
        setFormError(res.message || 'Registration failed');
      }
    } catch (err: any) {
      setFormError(err?.message || 'Error occurred during registration');
    } finally {
      setIsSubmitting(false);
    }
  };

  const toggleVIP = async (id: number) => {
    const target = athletes.find(a => a.id === id);
    if (!target) return;
    const newVip = !target.vip_flag;
    const newCategory = newVip ? 'VIP' : 'Regular';

    setAthletes(athletes.map(a => a.id === id ? { ...a, vip_flag: newVip, billing_category: newCategory } : a));
    if (selectedAthlete && selectedAthlete.id === id) {
      setSelectedAthlete({ ...selectedAthlete, vip_flag: newVip, billing_category: newCategory });
    }

    setToastMessage(newVip ? `★ VIP status granted to ${target.full_name}` : `VIP status removed for ${target.full_name}`);
    setTimeout(() => setToastMessage(null), 3000);

    if (isSupabaseConfigured) {
      try {
        await supabase.from('registrations').update({ billing_category: newCategory }).eq('id', id);
        try {
          await supabase.from('counselling_notes').insert({
            registration_id: id,
            note_date: new Date().toISOString().slice(0, 10),
            form_data: JSON.stringify({ vip: newVip ? '1' : '0' })
          });
        } catch (e) {
          // Schema variation fallback
        }
      } catch (err) {
        console.warn('VIP persist notice:', err);
      }
    }
  };

  const handleConfirmAllocate = async () => {
    if (!selectedAthlete) return;
    setIsAllocating(true);
    try {
      const payload: any = {
        allotted_department_id: Number(allocateDeptId),
        allotted_staff_id: null,
        appointment_status: 'Allocated to Dept'
      };
      if (allocateDate) payload.appointment_date = allocateDate;
      if (allocateTime) payload.appointment_time = allocateTime;

      if (isSupabaseConfigured) {
        await supabase.from('registrations').update(payload).eq('id', selectedAthlete.id);
      }

      setAthletes(prev => prev.map(a => a.id === selectedAthlete.id ? { ...a, ...payload } : a));
      setSelectedAthlete({ ...selectedAthlete, ...payload });
      setShowAllocateModal(false);
      setToastMessage(`Allocated ${selectedAthlete.full_name} to Department`);
      setTimeout(() => setToastMessage(null), 3000);
    } catch (e) {
      console.warn('Allocate error:', e);
    } finally {
      setIsAllocating(false);
    }
  };

  const handleConfirmCounsellor = async () => {
    if (!selectedAthlete) return;
    setIsAssigningCounsellor(true);
    try {
      const payload = {
        counsellor_staff_id: Number(counsellorStaffId),
        counselling_completed: false,
        counselling_scheduled_date: counsellingDate,
        counselling_scheduled_time: counsellingTime
      };

      if (isSupabaseConfigured) {
        await supabase.from('registrations').update(payload).eq('id', selectedAthlete.id);
        await supabase.from('session_allocations').insert({
          registration_id: selectedAthlete.id,
          staff_id: Number(counsellorStaffId),
          session_type: 'counselling',
          scheduled_date: counsellingDate,
          scheduled_time: counsellingTime,
          status: 'scheduled'
        });
      }

      setAthletes(prev => prev.map(a => a.id === selectedAthlete.id ? { ...a, ...payload } : a));
      setSelectedAthlete({ ...selectedAthlete, ...payload });
      setShowCounsellorModal(false);
      setToastMessage(`Assigned In-Office Counsellor to ${selectedAthlete.full_name}`);
      setTimeout(() => setToastMessage(null), 3000);
    } catch (e) {
      console.warn('Counsellor error:', e);
    } finally {
      setIsAssigningCounsellor(false);
    }
  };

  const handleAddDocument = (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedAthlete || !docForm.name) return;

    const newDoc = {
      name: docForm.name,
      url: '#',
      date: docForm.date,
      type: docForm.type
    };

    const updatedAthletes = athletes.map(a => {
      if (a.id === selectedAthlete.id) {
        const existingDocs = a.medical_history_docs || [];
        return { ...a, medical_history_docs: [...existingDocs, newDoc] };
      }
      return a;
    });

    setAthletes(updatedAthletes);
    setSelectedAthlete({
      ...selectedAthlete,
      medical_history_docs: [...(selectedAthlete.medical_history_docs || []), newDoc]
    });
    setShowDocModal(false);
    setDocForm({ name: '', type: 'Radiology / MRI', date: new Date().toISOString().split('T')[0] });
  };

  const exportAthletesCSV = () => {
    const headers = 'UID,Name,DOB,Gender,Phone,Email,Category,Billing Category,Sport,Blood Group,Dominant Side,Coach,Payment Mode,Date\n';
    const rows = athletes.map(a => `"${a.athlete_uid}","${a.full_name}",${a.dob},${a.gender},"${a.phone}","${a.email}","${a.category}","${a.billing_category}","${a.sport_type}","${a.blood_group || '-'}","${a.dominant_side || '-'}","${a.coach_name || '-'}","${a.payment_mode || '-'}",${a.created_at}`).join('\n');
    const blob = new Blob([headers + rows], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `CSS_Athletes_Roster_${new Date().toISOString().split('T')[0]}.csv`;
    a.click();
  };

  const filteredAthletes = athletes.filter(a => {
    const matchSearch = a.full_name.toLowerCase().includes(search.toLowerCase()) ||
                        a.athlete_uid.toLowerCase().includes(search.toLowerCase()) ||
                        a.sport_type.toLowerCase().includes(search.toLowerCase()) ||
                        a.phone.includes(search);
    const matchCategory = categoryFilter === 'All' || a.category === categoryFilter || (categoryFilter === 'VIP' && a.vip_flag);
    return matchSearch && matchCategory;
  });

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <Users className="w-5 h-5 text-blue-600" />
            Athletes, Visitors & Patient Registrations
          </h1>
          <p className="text-2xs text-slate-500 mt-0.5">
            Maintain sports performance profiles, medical imaging archives, DYES sponsorships, and VIP flags
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => {
              const url = typeof window !== 'undefined' ? `${window.location.origin}${window.location.pathname}#register` : '#register';
              navigator.clipboard.writeText(url);
              setCopiedLink(true);
              setTimeout(() => setCopiedLink(false), 2000);
            }}
            className="px-3.5 py-2 bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
            title="Copy Public Shareable Registration Link (#register)"
          >
            {copiedLink ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5 text-slate-500" />}
            <span>{copiedLink ? 'Link Copied!' : 'Copy Shareable Link'}</span>
          </button>
          <button
            onClick={exportAthletesCSV}
            className="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
          >
            <Download className="w-3.5 h-3.5" />
            Export CSV
          </button>
          <button
            onClick={() => setShowModal(true)}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
          >
            <UserPlus className="w-4 h-4" />
            Register Athlete
          </button>
        </div>
      </div>

      {/* Filter and Search Bar */}
      <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row items-center justify-between gap-4">
        <div className="relative w-full sm:w-80">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
          <input
            type="text"
            placeholder="Search by name, sport, UID, phone..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-full text-xs pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"
          />
        </div>

        <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto">
          <span className="text-2xs font-bold text-slate-400 uppercase tracking-wider">Category:</span>
          {['All', 'Athlete', 'Visitor', 'VIP', 'DYES'].map(cat => (
            <button
              key={cat}
              onClick={() => setCategoryFilter(cat)}
              className={`px-3 py-1.5 rounded-xl text-2xs font-bold transition ${
                categoryFilter === cat
                  ? 'bg-blue-600 text-white shadow-2xs'
                  : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
              }`}
            >
              {cat}
            </button>
          ))}
        </div>
      </div>

      {/* Athletes Table */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <table className="w-full text-left text-xs">
          <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
            <tr>
              <th className="px-5 py-3.5">Athlete UID</th>
              <th className="px-5 py-3.5">Full Name</th>
              <th className="px-5 py-3.5">Sport / Discipline</th>
              <th className="px-5 py-3.5">Category</th>
              <th className="px-5 py-3.5">Contact</th>
              <th className="px-5 py-3.5">Coach</th>
              <th className="px-5 py-3.5">VIP Status</th>
              <th className="px-5 py-3.5 text-right">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {filteredAthletes.length === 0 ? (
              <tr>
                <td colSpan={8} className="py-12 text-center text-slate-400">
                  <Users className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                  <p className="text-sm font-semibold text-slate-600">No athletes registered yet</p>
                  <p className="text-xs text-slate-400 mt-0.5">Click "+ Register Athlete" above to add your first athlete to the roster.</p>
                </td>
              </tr>
            ) : (
              filteredAthletes.map(ath => (
              <tr key={ath.id} className="hover:bg-slate-50/50 transition">
                <td className="px-5 py-3.5 font-mono font-bold text-blue-600">{ath.athlete_uid}</td>
                <td className="px-5 py-3.5 font-bold text-slate-900">{ath.full_name}</td>
                <td className="px-5 py-3.5 text-slate-700">{ath.sport_type}</td>
                <td className="px-5 py-3.5">
                  <span className={`px-2 py-0.5 rounded text-3xs font-extrabold ${
                    ath.billing_category === 'DYES' ? 'bg-amber-100 text-amber-800' :
                    ath.billing_category === 'VIP' ? 'bg-purple-100 text-purple-800' :
                    'bg-slate-100 text-slate-700'
                  }`}>
                    {ath.billing_category}
                  </span>
                </td>
                <td className="px-5 py-3.5 font-mono text-slate-600">{ath.phone}</td>
                <td className="px-5 py-3.5 text-slate-600">{ath.coach_name || '-'}</td>
                <td className="px-5 py-3.5">
                  <button
                    onClick={() => toggleVIP(ath.id)}
                    className={`px-2 py-0.5 rounded text-3xs font-bold transition flex items-center gap-1 ${
                      ath.vip_flag
                        ? 'bg-purple-100 text-purple-800 border border-purple-200'
                        : 'bg-slate-100 text-slate-400 hover:text-purple-600'
                    }`}
                  >
                    <Star className="w-3 h-3 fill-current" />
                    {ath.vip_flag ? 'VIP Active' : 'Normal'}
                  </button>
                </td>
                <td className="px-5 py-3.5 text-right">
                  <button
                    onClick={() => setSelectedAthlete(ath)}
                    className="px-3 py-1 bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-600 font-bold rounded-lg text-2xs transition inline-flex items-center gap-1"
                  >
                    <Eye className="w-3 h-3" /> View Dossier
                  </button>
                </td>
              </tr>
            )))}
          </tbody>
        </table>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* DRAWER / MODAL: ATHLETE DOSSIER & MEDICAL ARCHIVE */}
      {/* ------------------------------------------------------------- */}
      {selectedAthlete && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl space-y-6">
            <div className="flex items-center justify-between border-b border-slate-200 pb-4">
              <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-2xl bg-blue-100 text-blue-700 flex items-center justify-center font-black text-sm">
                  {selectedAthlete.full_name[0]}
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900 flex items-center gap-2">
                    {selectedAthlete.full_name}
                    {selectedAthlete.vip_flag && (
                      <span className="px-2 py-0.5 bg-purple-100 text-purple-800 text-3xs font-black rounded-lg">
                        ★ VIP
                      </span>
                    )}
                  </h3>
                  <p className="text-3xs font-mono text-slate-400">{selectedAthlete.athlete_uid} • {selectedAthlete.sport_type}</p>
                </div>
              </div>
              <button onClick={() => setSelectedAthlete(null)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            {/* Demographics Details Grid */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 p-4 bg-slate-50 rounded-2xl border border-slate-200 text-xs">
              <div>
                <span className="text-3xs font-bold uppercase text-slate-400">Date of Birth</span>
                <p className="font-bold text-slate-800">{selectedAthlete.dob}</p>
              </div>
              <div>
                <span className="text-3xs font-bold uppercase text-slate-400">Blood Group</span>
                <p className="font-bold text-slate-800">{selectedAthlete.blood_group || 'O+'}</p>
              </div>
              <div>
                <span className="text-3xs font-bold uppercase text-slate-400">Dominant Side</span>
                <p className="font-bold text-slate-800">{selectedAthlete.dominant_side || 'Right'}</p>
              </div>
              <div>
                <span className="text-3xs font-bold uppercase text-slate-400">Billing Category</span>
                <p className="font-bold text-blue-600">{selectedAthlete.billing_category}</p>
              </div>
              <div>
                <span className="text-3xs font-bold uppercase text-slate-400">Phone</span>
                <p className="font-mono text-slate-800">{selectedAthlete.phone}</p>
              </div>
              <div>
                <span className="text-3xs font-bold uppercase text-slate-400">Coach Contact</span>
                <p className="text-slate-800">{selectedAthlete.coach_name || 'Direct Entry'}</p>
              </div>
              <div className="col-span-2">
                <span className="text-3xs font-bold uppercase text-slate-400">Visit Purpose</span>
                <p className="text-slate-700 italic">{selectedAthlete.visit_purpose || 'Athletic performance & screening'}</p>
              </div>
            </div>

            {/* Medical History & Radiology Documents Section */}
            <div className="space-y-3">
              <div className="flex items-center justify-between">
                <h4 className="font-extrabold text-xs uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                  <FileText className="w-4 h-4 text-blue-600" />
                  Medical Records & Imaging Archive
                </h4>
                <button
                  onClick={() => setShowDocModal(true)}
                  className="px-2.5 py-1 bg-blue-50 text-blue-700 font-bold rounded-lg text-2xs hover:bg-blue-100 transition flex items-center gap-1"
                >
                  <Upload className="w-3 h-3" /> Upload Document
                </button>
              </div>

              {selectedAthlete.medical_history_docs && selectedAthlete.medical_history_docs.length > 0 ? (
                <div className="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
                  {selectedAthlete.medical_history_docs.map((doc, idx) => (
                    <div key={idx} className="p-3 bg-white flex items-center justify-between text-xs hover:bg-slate-50">
                      <div>
                        <p className="font-bold text-slate-900">{doc.name}</p>
                        <p className="text-3xs text-slate-400">{doc.type} • Uploaded {doc.date}</p>
                      </div>
                      <button
                        onClick={() => alert(`Viewing document: ${doc.name}`)}
                        className="px-2.5 py-1 bg-slate-100 text-slate-700 font-bold rounded text-3xs hover:bg-slate-200"
                      >
                        Open Scan
                      </button>
                    </div>
                  ))}
                </div>
              ) : (
                <div className="p-4 bg-slate-50 rounded-xl border border-slate-200 text-center text-xs text-slate-400">
                  No medical imaging or investigation reports uploaded yet.
                </div>
              )}
            </div>

            {/* Footer Action Strip */}
            <div className="pt-4 border-t border-slate-200 flex flex-wrap justify-between items-center gap-2">
              <button
                onClick={() => toggleVIP(selectedAthlete.id)}
                className="px-3 py-1.5 bg-purple-50 text-purple-700 rounded-xl text-xs font-bold hover:bg-purple-100 transition flex items-center gap-1"
              >
                <Star className="w-3.5 h-3.5" />
                {selectedAthlete.vip_flag ? 'Remove VIP Flag' : 'Mark as VIP Patient'}
              </button>

              <button
                onClick={() => {
                  alert(`Direct consultation slot triggered for ${selectedAthlete.full_name}.`);
                  setSelectedAthlete(null);
                }}
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition shadow-sm"
              >
                Book Appointment
              </button>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: DOCUMENT UPLOAD */}
      {/* ------------------------------------------------------------- */}
      {showDocModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900">Upload Medical Document / Scan</h3>
              <button onClick={() => setShowDocModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleAddDocument} className="space-y-3 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Document Title / Finding</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Right Knee MRI 3T Report"
                  value={docForm.name}
                  onChange={(e) => setDocForm({ ...docForm, name: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Document Type</label>
                <select
                  value={docForm.type}
                  onChange={(e) => setDocForm({ ...docForm, type: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                >
                  <option value="Radiology / MRI">Radiology (MRI / X-Ray / CT)</option>
                  <option value="Laboratory">Biochemical Blood Profile</option>
                  <option value="Surgical Record">Operative Discharge Summary</option>
                  <option value="External Referral">External Physician Prescription</option>
                </select>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Scan Date</label>
                <input
                  type="date"
                  value={docForm.date}
                  onChange={(e) => setDocForm({ ...docForm, date: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowDocModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700"
                >
                  Attach to Patient Record
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Toast Notification */}
      {toastMessage && (
        <div className="fixed top-5 right-5 z-50 bg-slate-900 text-white px-4 py-3 rounded-2xl shadow-xl flex items-center gap-2.5 text-xs font-bold border border-slate-700 animate-in fade-in slide-in-from-top-4 duration-200">
          <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0" />
          <span>{toastMessage}</span>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: REGISTER ATHLETE */}
      {/* ------------------------------------------------------------- */}
      {showModal && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                <UserPlus className="w-4 h-4 text-blue-600" />
                Register New Athlete / Patient
              </h3>
              <button onClick={() => setShowModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            {formError && (
              <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold flex items-center gap-2">
                <AlertTriangle className="w-4 h-4 shrink-0 text-rose-600" />
                <span>{formError}</span>
              </div>
            )}

            <form onSubmit={handleRegister} className="space-y-4 text-xs">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Full Legal Name</label>
                  <input
                    type="text"
                    required
                    placeholder="Athlete Full Name"
                    value={formData.full_name}
                    onChange={(e) => setFormData({ ...formData, full_name: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Phone Number</label>
                  <input
                    type="text"
                    required
                    placeholder="+91 98..."
                    value={formData.phone}
                    onChange={(e) => setFormData({ ...formData, phone: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-mono"
                  />
                </div>
              </div>

              <div className="grid grid-cols-3 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">DOB</label>
                  <input
                    type="date"
                    value={formData.dob}
                    onChange={(e) => setFormData({ ...formData, dob: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Gender</label>
                  <select
                    value={formData.gender}
                    onChange={(e) => setFormData({ ...formData, gender: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                  </select>
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Blood Group</label>
                  <select
                    value={formData.blood_group}
                    onChange={(e) => setFormData({ ...formData, blood_group: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  >
                    <option value="A+">A+</option>
                    <option value="A-">A-</option>
                    <option value="B+">B+</option>
                    <option value="B-">B-</option>
                    <option value="O+">O+</option>
                    <option value="O-">O-</option>
                    <option value="AB+">AB+</option>
                    <option value="AB-">AB-</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Sport / Discipline</label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. Cricket (Fast Bowler)"
                    value={formData.sport_type}
                    onChange={(e) => setFormData({ ...formData, sport_type: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Billing Category</label>
                  <select
                    value={formData.billing_category}
                    onChange={(e) => setFormData({ ...formData, billing_category: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  >
                    <option value="Regular">Regular (Full Tariff)</option>
                    <option value="DYES">DYES Government Sponsored</option>
                    <option value="GETHNA">GETHNA University Concession</option>
                    <option value="VIP">VIP Corporate / Elite</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Coach Name</label>
                  <input
                    type="text"
                    placeholder="Coach Name"
                    value={formData.coach_name}
                    onChange={(e) => setFormData({ ...formData, coach_name: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1">Dominant Side</label>
                  <select
                    value={formData.dominant_side}
                    onChange={(e) => setFormData({ ...formData, dominant_side: e.target.value })}
                    className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                  >
                    <option value="Right">Right Handed / Footed</option>
                    <option value="Left">Left Handed / Footed</option>
                    <option value="Ambidextrous">Ambidextrous</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Visit Purpose / Clinical Notes</label>
                <textarea
                  rows={2}
                  placeholder="Primary reason for sports assessment..."
                  value={formData.visit_purpose}
                  onChange={(e) => setFormData({ ...formData, visit_purpose: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl"
                />
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowModal(false)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={isSubmitting}
                  className="px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm flex items-center gap-1.5 disabled:opacity-50"
                >
                  {isSubmitting ? (
                    <>
                      <Loader2 className="w-3.5 h-3.5 animate-spin" />
                      <span>Saving Patient...</span>
                    </>
                  ) : (
                    <span>Register Patient</span>
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    
      {/* ALLOCATE MODAL */}
      {showAllocateModal && selectedAthlete && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900">Allocate to Clinical Department</h3>
              <button onClick={() => setShowAllocateModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>
            <p className="text-xs text-slate-600 font-bold">{selectedAthlete.full_name} ({selectedAthlete.athlete_uid})</p>
            <div className="space-y-3 text-xs">
              <div>
                <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">Department</label>
                <select
                  value={allocateDeptId}
                  onChange={(e) => setAllocateDeptId(Number(e.target.value))}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
                >
                  <option value={1}>Physiotherapy & Rehabilitation</option>
                  <option value={2}>Biomechanics & Motion Analysis</option>
                  <option value={3}>Strength & Conditioning</option>
                  <option value={4}>Sports Nutrition</option>
                  <option value={5}>Sports Psychology</option>
                  <option value={6}>Sports Medicine & Consultation</option>
                </select>
              </div>
              <div className="grid grid-cols-2 gap-2">
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">Slot Date</label>
                  <input
                    type="date"
                    value={allocateDate}
                    onChange={(e) => setAllocateDate(e.target.value)}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">Slot Time</label>
                  <input
                    type="time"
                    value={allocateTime}
                    onChange={(e) => setAllocateTime(e.target.value)}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
              <button onClick={() => setShowAllocateModal(false)} className="px-3 py-1.5 text-xs text-slate-600 font-bold">Cancel</button>
              <button
                disabled={isAllocating}
                onClick={handleConfirmAllocate}
                className="px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700"
              >
                {isAllocating ? 'Allocating...' : 'Confirm'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* COUNSELLOR MODAL */}
      {showCounsellorModal && selectedAthlete && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="font-extrabold text-sm text-slate-900">Assign In-Office Counsellor</h3>
              <button onClick={() => setShowCounsellorModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>
            <p className="text-xs text-slate-600 font-bold">{selectedAthlete.full_name} ({selectedAthlete.athlete_uid})</p>
            <div className="space-y-3 text-xs">
              <div>
                <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">Specialist / Counsellor</label>
                <select
                  value={counsellorStaffId}
                  onChange={(e) => setCounsellorStaffId(Number(e.target.value))}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-800"
                >
                  <option value={3}>Rahul A S (Physiotherapy & Rehabilitation)</option>
                  <option value={2}>Test Specialist (Physiotherapy & Rehabilitation)</option>
                </select>
              </div>
              <div className="grid grid-cols-2 gap-2">
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">Date</label>
                  <input
                    type="date"
                    value={counsellingDate}
                    onChange={(e) => setCounsellingDate(e.target.value)}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block text-3xs font-extrabold text-slate-500 uppercase tracking-wider mb-1">Time</label>
                  <input
                    type="time"
                    value={counsellingTime}
                    onChange={(e) => setCounsellingTime(e.target.value)}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl"
                  />
                </div>
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
              <button onClick={() => setShowCounsellorModal(false)} className="px-3 py-1.5 text-xs text-slate-600 font-bold">Cancel</button>
              <button
                disabled={isAssigningCounsellor}
                onClick={handleConfirmCounsellor}
                className="px-4 py-2 bg-amber-600 text-white rounded-xl text-xs font-bold hover:bg-amber-700"
              >
                {isAssigningCounsellor ? 'Assigning...' : 'Confirm'}
              </button>
            </div>
          </div>
        </div>
      )}
</div>
  );
};
