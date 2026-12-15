import React, { useState, useEffect, useMemo } from 'react';
import { 
  ClipboardList, 
  Search, 
  Plus, 
  ExternalLink, 
  Copy, 
  Check, 
  Edit3, 
  Trash2, 
  CheckCircle, 
  AlertCircle, 
  Eye, 
  Filter, 
  Sparkles, 
  Sliders, 
  Users, 
  FileText, 
  MessageSquare, 
  Target,
  ArrowRight,
  X,
  UserCheck,
  Building2,
  Key,
  ShieldCheck,
  CreditCard,
  Phone,
  Mail,
  Briefcase,
  Share2,
  RefreshCw,
  Database
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { JoiningInformationFormView } from './JoiningInformationFormView';
import { PublicRegistrationFormView } from './PublicRegistrationFormView';
import { JoiningSubmission } from '../types';
import { apiGetTableResult, apiLoadAppSetting, apiSaveAppSetting } from '../lib/db';
import { WORLD_SPORTS } from '../lib/worldSports';

interface RegistrationField {
  id: string;
  field_key: string;
  field_label: string;
  field_type: 'text' | 'select' | 'date' | 'tel' | 'email' | 'textarea';
  field_options: string[] | null;
}

const DEFAULT_REGISTRATION_FIELDS: RegistrationField[] = [
  { id: '1', field_key: 'fullName', field_label: 'Full Name', field_type: 'text', field_options: null },
  { id: '2', field_key: 'dob', field_label: 'Date of Birth', field_type: 'date', field_options: null },
  { id: '3', field_key: 'gender', field_label: 'Gender', field_type: 'select', field_options: ['Male', 'Female', 'Non-binary', 'Prefer not to say'] },
  { id: '4', field_key: 'blood_group', field_label: 'Blood Group', field_type: 'select', field_options: ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] },
  { id: '5', field_key: 'phone', field_label: 'Phone Number', field_type: 'tel', field_options: null },
  { id: '6', field_key: 'email', field_label: 'Email Address', field_type: 'email', field_options: null },
  { id: '7', field_key: 'aadhaarNumber', field_label: 'Aadhaar / National ID', field_type: 'text', field_options: null },
  { id: '8', field_key: 'address', field_label: 'Residential Address', field_type: 'textarea', field_options: null },
  { id: '9', field_key: 'postalCode', field_label: 'Postal Code', field_type: 'text', field_options: null },
  { 
    id: '10', 
    field_key: 'state', 
    field_label: 'State', 
    field_type: 'select', 
    field_options: ['Karnataka', 'Tamil Nadu', 'Maharashtra', 'Delhi', 'Kerala', 'Telangana', 'Andhra Pradesh', 'West Bengal', 'Gujarat', 'Punjab', 'Other'] 
  },
  { 
    id: '11', 
    field_key: 'city', 
    field_label: 'City', 
    field_type: 'select', 
    field_options: ['Bengaluru', 'Chennai', 'Hyderabad', 'Mumbai', 'Delhi', 'Pune', 'Kolkata', 'Mysuru', 'Other'] 
  },
  { 
    id: '12', 
    field_key: 'referredBy', 
    field_label: 'Select Type of Organization', 
    field_type: 'select', 
    field_options: ['DYES', 'GETHNAA', 'Organization', 'College', 'Coach', 'Government Employee', 'Self / Walk-in', 'Other'] 
  },
  { 
    id: '13', 
    field_key: 'sportType', 
    field_label: 'Type of Sport', 
    field_type: 'select', 
    field_options: WORLD_SPORTS
  },
  { id: '14', field_key: 'currentRole', field_label: 'Current Role', field_type: 'select', field_options: ['Athlete', 'Coach', 'Support Staff', 'Visitor', 'Other'] },
  { id: '15', field_key: 'level', field_label: 'Level of Play', field_type: 'select', field_options: ['International', 'National', 'State', 'District', 'Institutional (School/College/Club)'] },
  { id: '16', field_key: 'dominantSide', field_label: 'Dominant Side', field_type: 'select', field_options: ['Right', 'Left', 'Ambidextrous'] },
  { 
    id: '17', 
    field_key: 'college', 
    field_label: 'College / University Name', 
    field_type: 'select', 
    field_options: ["St. Joseph's College", "Christ University", "Mount Carmel College", "Jyoti Nivas College", "RV College of Engineering", "PES University", "MS Ramaiah Institute of Technology", "BMS College", "Other"] 
  },
  { id: '18', field_key: 'courseType', field_label: 'Course Type', field_type: 'select', field_options: ['B.Sc', 'M.Sc', 'B.P.Ed', 'M.P.Ed', 'Diploma', 'Other'] },
  { id: '19', field_key: 'degreeYear', field_label: 'Year of Graduation', field_type: 'select', field_options: ['2024', '2025', '2026', '2027', 'Other'] },
  { 
    id: '20', 
    field_key: 'preferred_time_slot', 
    field_label: 'Preferred Time Slot', 
    field_type: 'select', 
    field_options: ['9:00 AM - 10:00 AM', '10:00 AM - 11:00 AM', '11:00 AM - 12:00 PM', '12:00 PM - 1:00 PM', '2:00 PM - 3:00 PM', '3:00 PM - 4:00 PM', '4:00 PM - 5:00 PM'] 
  },
  { 
    id: '21', 
    field_key: 'purpose', 
    field_label: 'Purpose of Visit', 
    field_type: 'select', 
    field_options: ['Physiotherapy', 'Nutrition Consultation', 'Strength & Conditioning', 'Sports Psychology', 'Biomechanics Analysis', 'Comprehensive Performance', 'Internship Program', 'Other'] 
  }
];

export const ITFormsView: React.FC = () => {
  const { 
    activeBranch, 
    joiningSubmissions, 
    deleteJoiningSubmission,
    onboardCandidateSubmission, 
    syncSubmissionsToDatabase,
    branchesList 
  } = useAuth();
  
  const [activeTab, setActiveTab] = useState<'registrations' | 'joining' | 'feedback' | 'coach'>('registrations');
  const [regSubTab, setRegSubTab] = useState<'submissions' | 'editor'>('submissions');
  const [regTypeFilter, setRegTypeFilter] = useState<string>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [isSyncingSubmissions, setIsSyncingSubmissions] = useState(false);
  const [syncFeedback, setSyncFeedback] = useState<string | null>(null);
  const [deletingJoiningId, setDeletingJoiningId] = useState<string | null>(null);
  const [confirmDeleteJoiningCandidate, setConfirmDeleteJoiningCandidate] = useState<JoiningSubmission | null>(null);
  const [deleteJoiningError, setDeleteJoiningError] = useState<string | null>(null);
  const pendingJoiningCount = useMemo(
    () => joiningSubmissions.filter((sub) => !sub.onboarded_at && !sub.onboarded_username).length,
    [joiningSubmissions]
  );

  const handleSyncToDatabase = async () => {
    setIsSyncingSubmissions(true);
    setSyncFeedback(null);
    try {
      const res = await syncSubmissionsToDatabase();
      setSyncFeedback(res.message);
      setTimeout(() => setSyncFeedback(null), 5000);
    } catch {
      setSyncFeedback('Sync encountered an issue.');
      setTimeout(() => setSyncFeedback(null), 5000);
    } finally {
      setIsSyncingSubmissions(false);
    }
  };

  const handleConfirmDeleteJoining = async () => {
    if (!confirmDeleteJoiningCandidate) return;
    const target = confirmDeleteJoiningCandidate;
    setDeletingJoiningId(target.id);
    setDeleteJoiningError(null);
    setSyncFeedback(null);
    try {
      const res = await deleteJoiningSubmission(target.id);
      if (res.success) {
        if (viewingJoiningCandidate?.id === target.id) {
          setViewingJoiningCandidate(null);
        }
        setConfirmDeleteJoiningCandidate(null);
        setSyncFeedback(`Deleted joining form submission for ${target.full_name}.`);
        setTimeout(() => setSyncFeedback(null), 5000);
      } else {
        setDeleteJoiningError(res.message || 'Failed to delete joining form submission.');
      }
    } finally {
      setDeletingJoiningId(null);
    }
  };
  
  // Registration fields customizer state
  const [fields, setFields] = useState<RegistrationField[]>(() => {
    try {
      const saved = localStorage.getItem('sixs_reg_fields');
      if (saved) return JSON.parse(saved);
    } catch (e) {
      console.warn('Error reading saved registration fields:', e);
    }
    return DEFAULT_REGISTRATION_FIELDS;
  });

  // Drawer / Modal for editing field
  const [editingField, setEditingField] = useState<RegistrationField | null>(null);
  const [newOptionInput, setNewOptionInput] = useState('');

  // Joining Form Calibration settings (persisted in localStorage)
  const [section1Enabled, setSection1Enabled] = useState<boolean>(() => {
    try {
      const saved = localStorage.getItem('sixs_joining_schema');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (typeof parsed.section1Enabled === 'boolean') return parsed.section1Enabled;
      }
    } catch (e) {
      console.warn('Error reading saved section1Enabled:', e);
    }
    return true;
  });

  const [section2Enabled, setSection2Enabled] = useState<boolean>(() => {
    try {
      const saved = localStorage.getItem('sixs_joining_schema');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (typeof parsed.section2Enabled === 'boolean') return parsed.section2Enabled;
      }
    } catch (e) {
      console.warn('Error reading saved section2Enabled:', e);
    }
    return true;
  });

  const [section3Enabled, setSection3Enabled] = useState<boolean>(() => {
    try {
      const saved = localStorage.getItem('sixs_joining_schema');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (typeof parsed.section3Enabled === 'boolean') return parsed.section3Enabled;
      }
    } catch (e) {
      console.warn('Error reading saved section3Enabled:', e);
    }
    return true;
  });

  // Load form settings & public registrations from Supabase on mount
  useEffect(() => {
    let active = true;
    void (async () => {
      const [schemaRes, fieldsRes, regRes] = await Promise.all([
        apiLoadAppSetting<any>('it_joining_schema'),
        apiLoadAppSetting<RegistrationField[]>('it_reg_fields'),
        apiGetTableResult<any>('registrations', { orderBy: 'created_at', ascending: false }),
      ]);
      if (!active) return;
      if (schemaRes.success && schemaRes.found && schemaRes.value) {
        if (typeof schemaRes.value.section1Enabled === 'boolean') setSection1Enabled(schemaRes.value.section1Enabled);
        if (typeof schemaRes.value.section2Enabled === 'boolean') setSection2Enabled(schemaRes.value.section2Enabled);
        if (typeof schemaRes.value.section3Enabled === 'boolean') setSection3Enabled(schemaRes.value.section3Enabled);
      }
      if (fieldsRes.success && fieldsRes.found && Array.isArray(fieldsRes.value)) {
        setFields(fieldsRes.value);
      }
      if (regRes.success) {
        setSubmissions(regRes.data);
      }
    })();
    return () => { active = false; };
  }, []);

  // Auto-sync joining schema whenever toggles change
  useEffect(() => {
    const schemaData = {
      section1Enabled,
      section2Enabled,
      section3Enabled,
      updatedAt: new Date().toISOString()
    };
    try {
      localStorage.setItem('sixs_joining_schema', JSON.stringify(schemaData));
    } catch (err) {
      console.error('Error auto-syncing joining schema:', err);
    }
    void apiSaveAppSetting('it_joining_schema', schemaData);
  }, [section1Enabled, section2Enabled, section3Enabled]);

  const [copiedJoinLink, setCopiedJoinLink] = useState(false);
  const [copiedRegLink, setCopiedRegLink] = useState(false);
  const [schemaSavedAlert, setSchemaSavedAlert] = useState(false);

  // Submissions State for Registrations Form
  const [submissions, setSubmissions] = useState<any[]>(() => {
    try {
      const pub = localStorage.getItem('sixs_public_registrations');
      const pubList = pub ? JSON.parse(pub) : [];
      return [...pubList];
    } catch (e) {
      return [];
    }
  });
  const [viewingSubmission, setViewingSubmission] = useState<any | null>(null);

  // Modals for filling forms directly from IT Console
  const [showJoiningFormModal, setShowJoiningFormModal] = useState(false);
  const [showRegFormModal, setShowRegFormModal] = useState(false);
  const [selectedCandidateToOnboard, setSelectedCandidateToOnboard] = useState<JoiningSubmission | null>(null);
  const [viewingJoiningCandidate, setViewingJoiningCandidate] = useState<JoiningSubmission | null>(null);

  const [onboardForm, setOnboardForm] = useState({
    username: '',
    password: '',
    role: 'Specialist',
    branch_id: branchesList[0]?.id || 1
  });
  const [onboardError, setOnboardError] = useState('');

  const getFullShareableUrl = (type: 'join' | 'register') => {
    if (typeof window !== 'undefined') {
      return `${window.location.origin}${window.location.pathname}#${type}`;
    }
    return `#${type}`;
  };

  const handleCopyLink = (type: 'join' | 'register') => {
    const url = getFullShareableUrl(type);
    navigator.clipboard.writeText(url);
    if (type === 'join') {
      setCopiedJoinLink(true);
      setTimeout(() => setCopiedJoinLink(false), 2000);
    } else {
      setCopiedRegLink(true);
      setTimeout(() => setCopiedRegLink(false), 2000);
    }
  };

  const handleNativeShare = async (type: 'join' | 'register') => {
    const isJoin = type === 'join';
    const title = isJoin ? 'Centre for Sports Science - Joining Information Form' : 'Centre for Sports Science - Registration Form';
    const text = isJoin 
      ? 'Official public joining and onboarding form for CSS staff and interns.'
      : 'Official public registration gateway for athletes, patients and visitors at CSS.';
    const url = getFullShareableUrl(type);

    if (typeof navigator !== 'undefined' && (navigator as any).share) {
      try {
        await (navigator as any).share({ title, text, url });
      } catch (err) {
        handleCopyLink(type);
      }
    } else {
      handleCopyLink(type);
    }
  };

  const refreshSubmissions = () => {
    try {
      const pub = localStorage.getItem('sixs_public_registrations');
      const pubList = pub ? JSON.parse(pub) : [];
      setSubmissions(pubList);
    } catch (e) {
      console.warn('Error refreshing registrations:', e);
    }
  };

  const saveFields = (newFields: RegistrationField[]) => {
    setFields(newFields);
    localStorage.setItem('sixs_reg_fields', JSON.stringify(newFields));
    void apiSaveAppSetting('it_reg_fields', newFields);
  };

  const handleUpdateField = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingField) return;

    const updated = fields.map(f => f.id === editingField.id ? editingField : f);
    saveFields(updated);
    setEditingField(null);
  };

  const handleAddOption = () => {
    if (!editingField || !newOptionInput.trim()) return;
    const currentOptions = editingField.field_options || [];
    if (!currentOptions.includes(newOptionInput.trim())) {
      setEditingField({
        ...editingField,
        field_options: [...currentOptions, newOptionInput.trim()]
      });
    }
    setNewOptionInput('');
  };

  const handleRemoveOption = (optToRemove: string) => {
    if (!editingField || !editingField.field_options) return;
    setEditingField({
      ...editingField,
      field_options: editingField.field_options.filter(o => o !== optToRemove)
    });
  };

  const handleCopyGatewayLink = () => {
    navigator.clipboard.writeText(`${window.location.origin}/#join`);
    setCopiedJoinLink(true);
    setTimeout(() => setCopiedJoinLink(false), 2000);
  };

  const handleSaveSchema = (e: React.FormEvent) => {
    e.preventDefault();
    const schemaData = {
      section1Enabled,
      section2Enabled,
      section3Enabled,
      updatedAt: new Date().toISOString()
    };
    try {
      localStorage.setItem('sixs_joining_schema', JSON.stringify(schemaData));
    } catch (err) {
      console.error('Error saving schema to localStorage:', err);
    }
    void apiSaveAppSetting('it_joining_schema', schemaData);
    setSchemaSavedAlert(true);
    setTimeout(() => setSchemaSavedAlert(false), 3000);
  };

  // Open Onboard Modal for a candidate
  const handleOpenOnboard = (candidate: JoiningSubmission) => {
    const suggestedUsername = (candidate.full_name || candidate.email.split('@')[0])
      .toLowerCase()
      .replace(/[^a-z0-9]/g, '.');

    let defaultRole = 'Specialist';
    const title = (candidate.position_job_title || '').toLowerCase();
    if (title.includes('intern')) defaultRole = 'Interns';
    else if (title.includes('coach')) defaultRole = 'Coach';
    else if (title.includes('admin') || title.includes('frontdesk')) defaultRole = 'Admin';
    else if (title.includes('head') || title.includes('director')) defaultRole = 'Centre Head';
    else if (title.includes('account')) defaultRole = 'Accountant';

    setOnboardForm({
      username: suggestedUsername,
      password: 'password123',
      role: defaultRole,
      branch_id: activeBranch?.id || branchesList[0]?.id || 1
    });
    setOnboardError('');
    setSelectedCandidateToOnboard(candidate);
  };

  const handleExecuteOnboard = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedCandidateToOnboard) return;

    if (!onboardForm.username.trim() || !onboardForm.password.trim()) {
      setOnboardError('Please provide both username and password.');
      return;
    }

    const res = await onboardCandidateSubmission(selectedCandidateToOnboard.id, {
      username: onboardForm.username.trim(),
      password: onboardForm.password.trim(),
      role: onboardForm.role,
      branch_id: Number(onboardForm.branch_id)
    });

    if (!res.success) {
      setOnboardError(res.message || 'Failed to create user account.');
      return;
    }

    const candidateName = selectedCandidateToOnboard.full_name;
    const username = onboardForm.username.trim();
    const role = onboardForm.role;
    setSelectedCandidateToOnboard(null);

    alert(`Candidate ${candidateName} has been onboarded successfully! User account "@${username}" created under role "${role}". They can now log in.`);
  };

  const filteredSubmissions = submissions.filter(s => {
    const matchesType = regTypeFilter === 'all' || s.category?.toLowerCase() === regTypeFilter.toLowerCase();
    const matchesSearch = !searchQuery || 
      s.full_name?.toLowerCase().includes(searchQuery.toLowerCase()) ||
      s.email?.toLowerCase().includes(searchQuery.toLowerCase()) ||
      s.sport_type?.toLowerCase().includes(searchQuery.toLowerCase());
    return matchesType && matchesSearch;
  });

  return (
    <div className="space-y-6">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <ClipboardList className="w-6 h-6 text-slate-800" />
            <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
              Public Registration &amp; Joining Gateway Forms
            </h2>
          </div>
          <p className="text-2xs text-slate-500 mt-0.5">
            Candidates fill out the joining form &rarr; IT Support reviews and creates their username, password, and system role
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            onClick={() => handleCopyLink('join')}
            className="px-3.5 py-2 bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
            title="Copy Public Shareable Joining Link (#join)"
          >
            {copiedJoinLink ? <Check className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4 text-slate-500" />}
            {copiedJoinLink ? 'Joining Link Copied!' : 'Copy Joining Link'}
          </button>

          <button
            onClick={() => handleCopyLink('register')}
            className="px-3.5 py-2 bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
            title="Copy Public Shareable Registration Link (#register)"
          >
            {copiedRegLink ? <Check className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4 text-slate-500" />}
            {copiedRegLink ? 'Registration Link Copied!' : 'Copy Registration Link'}
          </button>

          <button
            onClick={() => setShowJoiningFormModal(true)}
            className="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
          >
            <Plus className="w-4 h-4" /> Fill Form
          </button>
        </div>
      </div>

      {/* Main Tabs Navigation (Matching legacy-php/it_joining_form.php line 420) */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <button
          onClick={() => setActiveTab('registrations')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
            activeTab === 'registrations'
              ? 'bg-[#0a192f] text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <FileText className="w-4 h-4" />
          Registrations Form
        </button>

        <button
          onClick={() => setActiveTab('joining')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
            activeTab === 'joining'
              ? 'bg-[#0a192f] text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Users className="w-4 h-4" />
          <span>Joining Form ({joiningSubmissions.length})</span>
          {pendingJoiningCount > 0 && (
            <span className="min-w-[18px] h-[18px] px-1.5 rounded-full bg-red-600 text-white text-[10px] font-black inline-flex items-center justify-center">
              {pendingJoiningCount > 99 ? '99+' : pendingJoiningCount}
            </span>
          )}
        </button>

        <button
          onClick={() => setActiveTab('feedback')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
            activeTab === 'feedback'
              ? 'bg-[#0a192f] text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <MessageSquare className="w-4 h-4" />
          Feedback Form
        </button>

        <button
          onClick={() => setActiveTab('coach')}
          className={`px-4 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider transition flex items-center gap-2 ${
            activeTab === 'coach'
              ? 'bg-[#0a192f] text-white shadow-sm'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
          }`}
        >
          <Target className="w-4 h-4" />
          Coach Form
        </button>
      </div>

      {/* ------------------------------------------------------------- */}
      {/* TAB 1: REGISTRATIONS FORM */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'registrations' && (
        <div className="space-y-6">
          <div className="flex gap-2">
            <button
              onClick={() => setRegSubTab('submissions')}
              className={`px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-all ${
                regSubTab === 'submissions'
                  ? 'bg-[#0a192f] text-white shadow'
                  : 'bg-white border border-slate-200 text-slate-500 hover:bg-slate-100'
              }`}
            >
              Submissions
            </button>
            <button
              onClick={() => setRegSubTab('editor')}
              className={`px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest transition-all ${
                regSubTab === 'editor'
                  ? 'bg-[#0a192f] text-white shadow'
                  : 'bg-white border border-slate-200 text-slate-500 hover:bg-slate-100'
              }`}
            >
              Edit Form Fields
            </button>
          </div>

          {/* Public Shareable Registration Gateway Banner */}
          <div className="bg-gradient-to-r from-blue-700 via-indigo-700 to-[#0a192f] rounded-3xl p-6 md:p-8 text-white shadow-xl shadow-blue-500/10 flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
            <div className="space-y-1.5 max-w-xl">
              <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/10 text-blue-200 text-3xs font-extrabold uppercase tracking-wider backdrop-blur-xs">
                <Sparkles className="w-3 h-3 text-amber-300" /> Shareable Registration Link
              </div>
              <h3 className="text-xl font-black tracking-tight">Public Athlete &amp; Visitor Registration Gateway</h3>
              <p className="text-xs text-blue-100/90 leading-relaxed font-medium">
                Share this public registration link with athletes, patients, and visitors so they can complete registration outside the software.
              </p>
              <div className="pt-2 flex items-center gap-2">
                <code className="bg-black/30 border border-white/20 text-white px-3 py-1.5 rounded-xl font-mono text-xs select-all break-all">
                  {getFullShareableUrl('register')}
                </code>
              </div>
            </div>

            <div className="flex flex-wrap sm:flex-col gap-2.5 w-full md:w-auto">
              <button
                type="button"
                onClick={() => handleCopyLink('register')}
                className="px-5 py-3 bg-white text-blue-900 hover:bg-blue-50 rounded-2xl text-xs font-black uppercase tracking-wider transition-all shadow-md flex items-center justify-center gap-2"
              >
                {copiedRegLink ? <Check className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4 text-blue-600" />}
                <span>{copiedRegLink ? 'Link Copied!' : 'Copy Shareable Link'}</span>
              </button>
              
              <div className="flex gap-2">
                <a
                  href="#register"
                  target="_blank"
                  rel="noreferrer"
                  className="flex-1 px-4 py-2.5 bg-white/15 hover:bg-white/25 text-white border border-white/20 rounded-xl text-xs font-black uppercase tracking-wider transition-all flex items-center justify-center gap-1.5 text-center"
                >
                  <ExternalLink className="w-3.5 h-3.5" />
                  <span>Open Form</span>
                </a>
                <button
                  type="button"
                  onClick={() => setShowRegFormModal(true)}
                  className="px-4 py-2.5 bg-emerald-500 hover:bg-emerald-600 text-white rounded-xl text-xs font-black uppercase tracking-wider transition-all flex items-center justify-center gap-1.5 shadow-sm"
                >
                  <Plus className="w-3.5 h-3.5" />
                  <span>Fill Form</span>
                </button>
              </div>
            </div>
          </div>

          {regSubTab === 'submissions' && (
            <div className="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
              <div className="p-6 md:p-8 border-b border-slate-100 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div>
                  <h2 className="text-lg font-black text-[#0a192f]">Registration Submissions</h2>
                  <p className="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-0.5">
                    Public registration logs • Filter by category or search candidates
                  </p>
                </div>

                <div className="flex flex-wrap items-center gap-3 w-full sm:w-auto">
                  <div className="relative flex-1 sm:w-48">
                    <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                    <input
                      type="text"
                      placeholder="Search submissions..."
                      value={searchQuery}
                      onChange={(e) => setSearchQuery(e.target.value)}
                      className="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>

                  <select
                    value={regTypeFilter}
                    onChange={(e) => setRegTypeFilter(e.target.value)}
                    className="px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500/20"
                  >
                    <option value="all">All Registration Types</option>
                    <option value="athlete">Athlete</option>
                    <option value="visitor">Visitor</option>
                    <option value="dyes">DYES</option>
                    <option value="gethnaa">GETHNAA</option>
                    <option value="vip">VIP</option>
                  </select>
                </div>
              </div>

              {filteredSubmissions.length === 0 ? (
                <div className="p-20 text-center">
                  <div className="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-300 border border-slate-100">
                    <FileText className="w-8 h-8" />
                  </div>
                  <p className="text-sm font-bold text-slate-600">No registration submissions found</p>
                  <p className="text-2xs text-slate-400 mt-1 max-w-sm mx-auto">
                    New entries submitted via the public registration gateway will be queued here for IT verification and onboarding.
                  </p>
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead>
                      <tr className="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                        <th className="p-5">Registrant</th>
                        <th className="p-5">Type</th>
                        <th className="p-5">Profile Context</th>
                        <th className="p-5">Organization</th>
                        <th className="p-5 text-center">Registered Date</th>
                        <th className="p-5 text-right">Action</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 font-semibold">
                      {filteredSubmissions.map((row, idx) => (
                        <tr key={idx} className="hover:bg-slate-50/50 transition">
                          <td className="p-5">
                            <p className="font-black text-slate-900">{row.full_name}</p>
                            <p className="text-3xs text-slate-400 font-mono">{row.email || 'No email'}</p>
                          </td>
                          <td className="p-5">
                            <span className="px-2.5 py-1 bg-white border border-slate-200 rounded-lg text-[10px] font-black uppercase text-slate-600">
                              {row.category}
                            </span>
                          </td>
                          <td className="p-5 text-slate-600">{row.sport_type || 'General'}</td>
                          <td className="p-5 text-slate-500 text-3xs">{row.referred_by || 'Direct'}</td>
                          <td className="p-5 text-center text-slate-500 font-mono text-3xs">{row.created_at || 'Just now'}</td>
                          <td className="p-5 text-right">
                            <button
                              onClick={() => setViewingSubmission(row)}
                              className="px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-lg text-2xs font-bold transition"
                            >
                              View Details
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          )}

          {regSubTab === 'editor' && (
            <div className="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
              <div className="p-6 md:p-8 border-b border-slate-100 flex items-center justify-between">
                <div>
                  <h2 className="text-lg font-black text-[#0a192f]">Registration Form Customizer</h2>
                  <p className="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-0.5">
                    Configure field labels, input types, and customize dropdown choices for the public registration gateway
                  </p>
                </div>
                <span className="text-2xs font-bold text-slate-400 bg-slate-100 px-3 py-1 rounded-full">
                  {fields.length} Configured Fields
                </span>
              </div>

              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                      <th className="p-5">Field Display Name (Label)</th>
                      <th className="p-5">Database Key</th>
                      <th className="p-5">Type</th>
                      <th className="p-5">Configured Options</th>
                      <th className="p-5 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 font-semibold text-slate-800">
                    {fields.map((f) => (
                      <tr key={f.id} className="hover:bg-slate-50/50 transition">
                        <td className="p-5 font-bold text-slate-900">{f.field_label}</td>
                        <td className="p-5 font-mono text-2xs text-slate-500">
                          <code className="bg-slate-100 px-2 py-0.5 rounded text-blue-800">{f.field_key}</code>
                        </td>
                        <td className="p-5">
                          <span className="capitalize text-3xs px-2.5 py-1 bg-blue-50 text-blue-700 border border-blue-100 font-bold rounded-lg">
                            {f.field_type}
                          </span>
                        </td>
                        <td className="p-5">
                          {f.field_type === 'select' && f.field_options ? (
                            <span className="text-2xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full border border-emerald-200">
                              {f.field_options.length} options
                            </span>
                          ) : (
                            <span className="text-slate-300 text-xs">—</span>
                          )}
                        </td>
                        <td className="p-5 text-right">
                          <button
                            onClick={() => setEditingField({ ...f })}
                            className="px-3.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-[#005af5] rounded-xl text-2xs font-black uppercase tracking-wider transition"
                          >
                            Edit
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          )}
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 2: JOINING FORM (KEY WORKFLOW: FILL -> REVIEW -> ONBOARD) */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'joining' && (
        <div className="space-y-8 animate-in">
          {schemaSavedAlert && (
            <div className="p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-2xl text-xs font-bold flex items-center gap-2">
              <CheckCircle className="w-4 h-4 text-emerald-600" />
              Joining form schema updated successfully! Live candidate gateway is now synced.
            </div>
          )}

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-8">
            {/* Form Calibration */}
            <div className="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-8 shadow-xl shadow-slate-200/50 flex flex-col h-full">
              <h2 className="text-lg font-black text-[#0a192f] mb-1">Form Calibration</h2>
              <p className="text-slate-500 text-2xs font-bold uppercase tracking-widest mb-6">
                Toggle visible sections on the public-facing joining gateway.
              </p>

              <form onSubmit={handleSaveSchema} className="space-y-4 flex-1 flex flex-col">
                <label className="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-2xl cursor-pointer hover:bg-white transition group">
                  <div>
                    <span className="text-sm font-bold text-slate-800 group-hover:text-blue-600">
                      Section 1: Global Identity &amp; Contact
                    </span>
                    <p className="text-3xs text-slate-400">Personal bio, ID proof, address &amp; emergency contact</p>
                  </div>
                  <input
                    type="checkbox"
                    checked={section1Enabled}
                    onChange={(e) => setSection1Enabled(e.target.checked)}
                    className="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500"
                  />
                </label>

                <label className="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-2xl cursor-pointer hover:bg-white transition group">
                  <div>
                    <span className="text-sm font-bold text-slate-800 group-hover:text-blue-600">
                      Section 2: Banking &amp; Payroll Setup
                    </span>
                    <p className="text-3xs text-slate-400">Bank account details, IFSC code, PAN &amp; PF nomination</p>
                  </div>
                  <input
                    type="checkbox"
                    checked={section2Enabled}
                    onChange={(e) => setSection2Enabled(e.target.checked)}
                    className="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500"
                  />
                </label>

                <label className="flex items-center justify-between p-4 bg-slate-50 border border-slate-100 rounded-2xl cursor-pointer hover:bg-white transition group">
                  <div>
                    <span className="text-sm font-bold text-slate-800 group-hover:text-blue-600">
                      Section 3: Academic &amp; Clinical Certification
                    </span>
                    <p className="text-3xs text-slate-400">Degrees, specialized certifications, and clinical bay mapping</p>
                  </div>
                  <input
                    type="checkbox"
                    checked={section3Enabled}
                    onChange={(e) => setSection3Enabled(e.target.checked)}
                    className="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500"
                  />
                </label>

                <button
                  type="submit"
                  className="w-full mt-auto px-6 py-4 bg-[#0a192f] hover:bg-black text-white rounded-2xl text-xs font-black uppercase tracking-widest shadow-lg shadow-slate-200 transition"
                >
                  Update Schema
                </button>
              </form>
            </div>

            {/* Public Gateway Card */}
            <div className="bg-gradient-to-br from-blue-600 to-indigo-700 rounded-3xl p-8 text-white shadow-xl shadow-blue-200/50 flex flex-col justify-between h-full">
              <div>
                <div className="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center text-2xl mb-4 backdrop-blur-sm">
                  🔗
                </div>
                <h3 className="font-black text-lg uppercase tracking-wider mb-2">Public Joining Gateway</h3>
                <p className="text-xs text-blue-100 leading-relaxed font-medium mb-6">
                  Incoming consultants, staff, and interns can open and fill the secure joining information form. Their submissions directly arrive in the registry below for credential provisioning.
                </p>
                <div className="bg-white/10 rounded-2xl p-4 border border-white/20 space-y-2 backdrop-blur-md">
                  <p className="text-3xs uppercase font-extrabold tracking-widest text-blue-200">Public Joining URL</p>
                  <p className="font-mono text-xs text-white break-all select-all">
                    {getFullShareableUrl('join')}
                  </p>
                </div>
              </div>

              <div className="pt-6 flex flex-wrap gap-2.5">
                <button
                  type="button"
                  onClick={() => handleCopyLink('join')}
                  className="px-5 py-3 bg-white text-blue-700 hover:bg-blue-50 rounded-xl text-xs font-black uppercase tracking-wider transition flex items-center gap-2 shadow-sm"
                >
                  {copiedJoinLink ? <Check className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4" />}
                  <span>{copiedJoinLink ? 'Link Copied!' : 'Copy Shareable Link'}</span>
                </button>
                <a
                  href="#join"
                  target="_blank"
                  rel="noreferrer"
                  className="px-4 py-3 bg-white/20 hover:bg-white/30 text-white rounded-xl text-xs font-black uppercase tracking-wider transition flex items-center gap-1.5"
                >
                  <ExternalLink className="w-3.5 h-3.5" />
                  <span>Open in Tab</span>
                </a>
                <button
                  type="button"
                  onClick={() => setShowJoiningFormModal(true)}
                  className="px-4 py-3 bg-blue-500 hover:bg-blue-400 text-white rounded-xl text-xs font-black uppercase tracking-wider transition flex items-center gap-1.5 shadow-sm"
                >
                  <Plus className="w-3.5 h-3.5" />
                  <span>Fill Form</span>
                </button>
              </div>
            </div>
          </div>

          {/* Registry Submissions Table (Matching legacy it_joining_form.php lines 615-680) */}
          <div className="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden">
            <div className="p-6 md:p-8 border-b border-slate-100 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
              <div>
                <div className="flex flex-wrap items-center gap-2.5">
                  <h2 className="text-lg font-black text-[#0a192f]">Registry Submissions ({joiningSubmissions.length})</h2>
                  {pendingJoiningCount > 0 && (
                    <span className="px-2.5 py-0.5 rounded-full bg-red-100 text-red-700 border border-red-200 text-[10px] font-black uppercase tracking-wider">
                      {pendingJoiningCount} Pending Onboarding
                    </span>
                  )}
                </div>
                <p className="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-0.5">
                  Full-service lifecycle logs • Review submitted forms and click "Onboard" to generate login credentials
                </p>
              </div>

              <div className="flex items-center gap-2">
                <button
                  onClick={handleSyncToDatabase}
                  disabled={isSyncingSubmissions}
                  className="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-xs disabled:opacity-50"
                  title="Synchronize all local submissions & onboarding credentials to Supabase"
                >
                  <RefreshCw className={`w-3.5 h-3.5 ${isSyncingSubmissions ? 'animate-spin text-blue-600' : 'text-slate-500'}`} />
                  {isSyncingSubmissions ? 'Syncing...' : 'Sync to Cloud DB'}
                </button>
                <button
                  onClick={() => setShowJoiningFormModal(true)}
                  className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm"
                >
                  <Plus className="w-4 h-4" /> + Fill New Candidate Form
                </button>
              </div>
            </div>

            {syncFeedback && (
              <div className="mx-6 md:mx-8 mt-4 p-3 bg-emerald-50 border border-emerald-200 rounded-2xl flex items-center justify-between text-xs text-emerald-800 font-semibold animate-in fade-in duration-200">
                <div className="flex items-center gap-2">
                  <CheckCircle className="w-4 h-4 text-emerald-600 shrink-0" />
                  <span>{syncFeedback}</span>
                </div>
                <button onClick={() => setSyncFeedback(null)} className="text-emerald-500 hover:text-emerald-700">✕</button>
              </div>
            )}

            {joiningSubmissions.length === 0 ? (
              <div className="p-16 text-center space-y-4">
                <div className="w-16 h-16 bg-blue-50 text-blue-500 rounded-2xl flex items-center justify-center mx-auto border border-blue-100">
                  <Users className="w-8 h-8" />
                </div>
                <div className="space-y-1">
                  <p className="text-sm font-bold text-slate-800">No candidate joining forms submitted yet</p>
                  <p className="text-2xs text-slate-400 max-w-md mx-auto">
                    When people fill the joining form, their submission will appear right here. You can then review their details and click "Onboard" to create their username and password.
                  </p>
                </div>
                <div>
                  <button
                    onClick={() => setShowJoiningFormModal(true)}
                    className="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition inline-flex items-center gap-2"
                  >
                    <Plus className="w-4 h-4" /> Fill a Joining Form to Test
                  </button>
                </div>
              </div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                      <th className="p-5">Candidate Manifest</th>
                      <th className="p-5">Unit / Department</th>
                      <th className="p-5">Contact Details</th>
                      <th className="p-5 text-center">Dispatch Stamp</th>
                      <th className="p-5">Status</th>
                      <th className="p-5 text-right">Action</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 font-semibold">
                    {joiningSubmissions.map((row) => {
                      const isOnboarded = Boolean(row.onboarded_at);
                      return (
                        <tr key={row.id} className="hover:bg-slate-50/50 transition">
                          <td className="p-5">
                            <p className="font-black text-slate-900 text-sm">{row.full_name}</p>
                            <p className="text-2xs text-slate-500 font-medium">{row.position_job_title}</p>
                          </td>
                          <td className="p-5">
                            <span className="px-3 py-1 bg-slate-100 text-slate-700 rounded-lg text-2xs font-bold">
                              {row.department}
                            </span>
                          </td>
                          <td className="p-5">
                            <p className="font-mono text-2xs text-slate-800">{row.email}</p>
                            <p className="text-3xs text-slate-400">{row.contact_number}</p>
                          </td>
                          <td className="p-5 text-center font-mono text-2xs text-slate-500">
                            {row.created_at}
                          </td>
                          <td className="p-5">
                            {isOnboarded ? (
                              <div className="space-y-1">
                                <span className="inline-flex items-center gap-1 px-3 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-200">
                                  <CheckCircle className="w-3 h-3" /> Onboarded (@{row.onboarded_username})
                                </span>
                                {row.initial_password && (
                                  <p className="text-[10px] font-mono text-slate-500">
                                    Pwd: <span className="text-slate-800 font-bold">{row.initial_password}</span>
                                  </p>
                                )}
                              </div>
                            ) : (
                              <span className="inline-flex px-3 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-amber-100 text-amber-800 border border-amber-200">
                                Pending Onboarding
                              </span>
                            )}
                          </td>
                          <td className="p-5 text-right">
                            <div className="flex items-center justify-end gap-2">
                              <button
                                onClick={() => setViewingJoiningCandidate(row)}
                                className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-2xs font-bold transition"
                              >
                                View Details
                              </button>
                              
                              {!isOnboarded ? (
                                <button
                                  onClick={() => handleOpenOnboard(row)}
                                  className="px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-[10px] font-black uppercase tracking-wider transition-all shadow-sm flex items-center gap-1.5"
                                >
                                  <UserCheck className="w-3.5 h-3.5" /> Onboard
                                </button>
                              ) : (
                                <span className="text-3xs text-emerald-600 font-bold">
                                  Login Active
                                </span>
                              )}

                              <button
                                type="button"
                                onClick={() => {
                                  setDeleteJoiningError(null);
                                  setConfirmDeleteJoiningCandidate(row);
                                }}
                                disabled={deletingJoiningId === row.id}
                                title={`Delete submission for ${row.full_name}`}
                                className="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200/80 rounded-xl text-2xs font-bold transition inline-flex items-center gap-1 disabled:opacity-50"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                                <span>Delete</span>
                              </button>
                            </div>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 3: FEEDBACK FORM */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'feedback' && (
        <div className="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-8 shadow-xl shadow-slate-200/50 space-y-6 animate-in">
          <div className="flex items-center justify-between border-b pb-4">
            <div>
              <h2 className="text-lg font-black text-[#0a192f]">Feedback Form Customizer &amp; Analytics</h2>
              <p className="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-0.5">
                Surveys for interns, athletes, and patient consultation feedback
              </p>
            </div>
            <button
              onClick={() => alert('New feedback survey question generator launched.')}
              className="px-4 py-2 bg-slate-900 text-white rounded-xl text-xs font-bold hover:bg-black transition flex items-center gap-1.5"
            >
              <Plus className="w-4 h-4" /> Add Survey Question
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div className="p-4 bg-slate-50 rounded-2xl border border-slate-100">
              <p className="text-2xs uppercase font-extrabold text-slate-400 tracking-wider">Clinical Care Rating</p>
              <p className="text-2xl font-black text-slate-900 mt-1">4.9 / 5.0</p>
              <span className="text-3xs text-emerald-600 font-bold">100% Patient Satisfaction</span>
            </div>
            <div className="p-4 bg-slate-50 rounded-2xl border border-slate-100">
              <p className="text-2xs uppercase font-extrabold text-slate-400 tracking-wider">Intern Program Score</p>
              <p className="text-2xl font-black text-slate-900 mt-1">4.8 / 5.0</p>
              <span className="text-3xs text-blue-600 font-bold">Comprehensive Mentorship</span>
            </div>
            <div className="p-4 bg-slate-50 rounded-2xl border border-slate-100">
              <p className="text-2xs uppercase font-extrabold text-slate-400 tracking-wider">Survey Responses</p>
              <p className="text-2xl font-black text-slate-900 mt-1">Active</p>
              <span className="text-3xs text-slate-400 font-semibold">Real-time feedback loop enabled</span>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* TAB 4: COACH FORM */}
      {/* ------------------------------------------------------------- */}
      {activeTab === 'coach' && (
        <div className="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-8 shadow-xl shadow-slate-200/50 space-y-6 animate-in">
          <div className="flex items-center justify-between border-b pb-4">
            <div>
              <h2 className="text-lg font-black text-[#0a192f]">Coach &amp; Trainer Registration Gateway</h2>
              <p className="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-0.5">
                Onboard academy coaches, track accreditation, and manage team athlete associations
              </p>
            </div>
            <button
              onClick={handleCopyGatewayLink}
              className="px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition flex items-center gap-1.5 shadow-sm"
            >
              <Copy className="w-4 h-4" /> Copy Coach Portal Link
            </button>
          </div>

          <div className="p-6 bg-slate-50 rounded-2xl border border-slate-100 space-y-3">
            <h3 className="font-extrabold text-sm text-slate-900">Coach Gateway Calibration</h3>
            <p className="text-xs text-slate-600 leading-relaxed">
              Coaches registering through the public gateway are automatically routed to the Coach Portal where they can view athlete readiness, squad attendance, and schedule high performance consultations.
            </p>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: ONBOARD CANDIDATE (CREATE USERNAME & PASSWORD) */}
      {/* (Faithful replica of legacy-php it_joining_form.php lines 704-745) */}
      {/* ------------------------------------------------------------- */}
      {selectedCandidateToOnboard && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 overflow-hidden animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div>
                <h3 className="text-lg font-black text-[#0a192f] flex items-center gap-2">
                  <UserCheck className="w-5 h-5 text-blue-600" />
                  Onboard Candidate
                </h3>
                <p className="text-xs text-slate-500 mt-0.5 font-semibold">
                  {selectedCandidateToOnboard.full_name} ({selectedCandidateToOnboard.position_job_title})
                </p>
                <p className="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-1">
                  Create system login credentials for this candidate
                </p>
              </div>
              <button 
                onClick={() => setSelectedCandidateToOnboard(null)}
                className="text-slate-400 hover:text-slate-600"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleExecuteOnboard} className="space-y-4 pt-4 text-xs">
              {onboardError && (
                <div className="p-3 bg-red-50 border border-red-200 text-red-700 rounded-xl text-2xs font-semibold">
                  {onboardError}
                </div>
              )}

              <div>
                <label className="block text-[10px] font-black uppercase tracking-widest text-slate-500 mb-1.5">
                  Assigned Username / Login ID <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  required
                  value={onboardForm.username}
                  onChange={(e) => setOnboardForm({ ...onboardForm, username: e.target.value })}
                  placeholder="e.g. sarah.physio"
                  className="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none"
                />
              </div>

              <div>
                <label className="block text-[10px] font-black uppercase tracking-widest text-slate-500 mb-1.5">
                  Assigned Password <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  required
                  value={onboardForm.password}
                  onChange={(e) => setOnboardForm({ ...onboardForm, password: e.target.value })}
                  placeholder="Set initial login password"
                  className="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-mono font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none"
                />
              </div>

              <div>
                <label className="block text-[10px] font-black uppercase tracking-widest text-slate-500 mb-1.5">
                  System Role Access <span className="text-rose-500">*</span>
                </label>
                <select
                  value={onboardForm.role}
                  onChange={(e) => setOnboardForm({ ...onboardForm, role: e.target.value })}
                  className="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none bg-white"
                >
                  <option value="Specialist">Specialist (Physio, S&amp;C, Nutrition, Biomechanics)</option>
                  <option value="Admin">Admin / Frontdesk</option>
                  <option value="Centre Head">Centre Head</option>
                  <option value="Interns">Intern</option>
                  <option value="Coach">Coach / Trainer</option>
                  <option value="Accountant">Accountant</option>
                  <option value="Super Admin">Super Admin</option>
                  <option value="Director">Director</option>
                  <option value="IT Support">IT Support</option>
                </select>
              </div>

              <div>
                <label className="block text-[10px] font-black uppercase tracking-widest text-slate-500 mb-1.5">
                  Assigned Facility Branch <span className="text-rose-500">*</span>
                </label>
                <select
                  value={onboardForm.branch_id}
                  onChange={(e) => setOnboardForm({ ...onboardForm, branch_id: Number(e.target.value) })}
                  className="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-bold text-[#0a192f] focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 outline-none bg-white"
                >
                  {branchesList.map(b => (
                    <option key={b.id} value={b.id}>{b.branch_code} - {b.name}</option>
                  ))}
                </select>
              </div>

              <div className="flex gap-2 pt-2">
                <button
                  type="submit"
                  className="flex-1 px-4 py-3 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-black uppercase tracking-widest transition-all shadow-md flex items-center justify-center gap-1.5"
                >
                  <Key className="w-4 h-4" /> Activate &amp; Save Account
                </button>
                <button
                  type="button"
                  onClick={() => setSelectedCandidateToOnboard(null)}
                  className="px-4 py-3 bg-white border border-slate-200 text-slate-600 rounded-xl text-xs font-black uppercase tracking-widest hover:bg-slate-50 transition"
                >
                  Cancel
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: VIEW CANDIDATE AUDIT DETAILS (matching it_joining_form_view.php) */}
      {/* ------------------------------------------------------------- */}
      {viewingJoiningCandidate && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-2xl w-full p-6 md:p-8 shadow-2xl border border-slate-100 overflow-y-auto max-h-[90vh] space-y-6 animate-in zoom-in-95 duration-200 custom-scrollbar">
            <div className="flex items-center justify-between border-b pb-4">
              <div>
                <h3 className="text-xl font-black text-slate-900">{viewingJoiningCandidate.full_name}</h3>
                <p className="text-xs text-blue-600 font-bold">{viewingJoiningCandidate.position_job_title} • {viewingJoiningCandidate.department}</p>
              </div>
              <button 
                onClick={() => setViewingJoiningCandidate(null)}
                className="text-slate-400 hover:text-slate-600 text-xl font-bold"
              >
                ✕
              </button>
            </div>

            <div className="space-y-4 text-xs">
              {/* Account Credentials Card (Stored in Database) */}
              {viewingJoiningCandidate.onboarded_at && (
                <div className="p-4 bg-emerald-50 rounded-2xl space-y-2 border border-emerald-200">
                  <div className="flex items-center justify-between">
                    <p className="font-extrabold text-emerald-900 uppercase text-3xs tracking-wider flex items-center gap-1.5">
                      <CheckCircle className="w-3.5 h-3.5 text-emerald-600" /> Onboarded Account &amp; Stored Credentials
                    </p>
                    <span className="text-3xs font-mono text-emerald-700 bg-white px-2 py-0.5 rounded-md border border-emerald-200 font-bold">
                      Supabase auth.users &amp; profiles
                    </span>
                  </div>
                  <div className="grid grid-cols-2 gap-3 text-slate-700">
                    <p><span className="text-slate-400">Assigned Username:</span> <strong className="font-mono text-emerald-800">@{viewingJoiningCandidate.onboarded_username}</strong></p>
                    <p><span className="text-slate-400">Initial Password:</span> <strong className="font-mono text-emerald-800">{viewingJoiningCandidate.initial_password || '(Stored securely in Supabase Auth)'}</strong></p>
                    <p><span className="text-slate-400">Assigned Role:</span> <strong className="text-slate-900">{viewingJoiningCandidate.onboarded_role || viewingJoiningCandidate.position_job_title}</strong></p>
                    <p><span className="text-slate-400">Assigned Branch:</span> <strong className="text-slate-900">{viewingJoiningCandidate.onboarded_branch || 'Main High Performance Centre'}</strong></p>
                    <p className="col-span-2 text-3xs text-emerald-700 font-medium">
                      ✓ Active login provisioned on {viewingJoiningCandidate.onboarded_at}
                    </p>
                  </div>
                </div>
              )}

              <div className="p-4 bg-slate-50 rounded-2xl space-y-2 border border-slate-100">
                <p className="font-extrabold text-slate-900 uppercase text-3xs tracking-wider">Contact &amp; Personal Info</p>
                <div className="grid grid-cols-2 gap-3 text-slate-700">
                  <p><span className="text-slate-400">Email:</span> <strong>{viewingJoiningCandidate.email}</strong></p>
                  <p><span className="text-slate-400">Phone:</span> <strong>{viewingJoiningCandidate.contact_number}</strong></p>
                  <p><span className="text-slate-400">DOB:</span> <strong>{viewingJoiningCandidate.dob}</strong></p>
                  <p><span className="text-slate-400">Gender / Blood:</span> <strong>{viewingJoiningCandidate.gender} ({viewingJoiningCandidate.blood_group})</strong></p>
                  <p className="col-span-2"><span className="text-slate-400">Address:</span> {viewingJoiningCandidate.permanent_address}, {viewingJoiningCandidate.permanent_city}, {viewingJoiningCandidate.permanent_state} - {viewingJoiningCandidate.permanent_postal_code}</p>
                </div>
              </div>

              <div className="p-4 bg-slate-50 rounded-2xl space-y-2 border border-slate-100">
                <p className="font-extrabold text-slate-900 uppercase text-3xs tracking-wider">Employment Particulars</p>
                <div className="grid grid-cols-2 gap-3 text-slate-700">
                  <p><span className="text-slate-400">Joining Date:</span> <strong>{viewingJoiningCandidate.joining_date}</strong></p>
                  <p><span className="text-slate-400">Employment Type:</span> <strong>{viewingJoiningCandidate.employment_type?.join(', ')}</strong></p>
                  <p><span className="text-slate-400">Documents Attached:</span> <strong>{viewingJoiningCandidate.documents?.join(', ')}</strong></p>
                </div>
              </div>

              <div className="p-4 bg-slate-50 rounded-2xl space-y-2 border border-slate-100">
                <p className="font-extrabold text-slate-900 uppercase text-3xs tracking-wider">Banking &amp; Emergency Contacts</p>
                <div className="grid grid-cols-2 gap-3 text-slate-700">
                  <p><span className="text-slate-400">Bank:</span> {viewingJoiningCandidate.bank_name || 'N/A'}</p>
                  <p><span className="text-slate-400">Account No:</span> {viewingJoiningCandidate.account_number || 'N/A'}</p>
                  <p><span className="text-slate-400">IFSC:</span> {viewingJoiningCandidate.ifsc_code || 'N/A'}</p>
                  <p><span className="text-slate-400">PAN:</span> {viewingJoiningCandidate.pan_number || 'N/A'}</p>
                  <p className="col-span-2"><span className="text-slate-400">Emergency Contact:</span> {viewingJoiningCandidate.emergency_contact_name} ({viewingJoiningCandidate.emergency_contact_relation}) - {viewingJoiningCandidate.emergency_contact_phone}</p>
                </div>
              </div>
            </div>

            <div className="flex justify-between items-center gap-3 pt-3 border-t">
              <button
                type="button"
                onClick={() => {
                  setDeleteJoiningError(null);
                  setConfirmDeleteJoiningCandidate(viewingJoiningCandidate);
                }}
                className="px-4 py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-xs font-bold inline-flex items-center gap-1.5"
              >
                <Trash2 className="w-4 h-4" />
                Delete Submission
              </button>
              <div className="flex items-center gap-3">
                <button
                  onClick={() => setViewingJoiningCandidate(null)}
                  className="px-5 py-2.5 bg-slate-100 text-slate-700 rounded-xl text-xs font-bold hover:bg-slate-200"
                >
                  Close
                </button>
                {!viewingJoiningCandidate.onboarded_at && (
                  <button
                    onClick={() => {
                      const c = viewingJoiningCandidate;
                      setViewingJoiningCandidate(null);
                      handleOpenOnboard(c);
                    }}
                    className="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm flex items-center gap-1.5"
                  >
                    <UserCheck className="w-4 h-4" /> Onboard This Candidate
                  </button>
                )}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: CONFIRM DELETE JOINING SUBMISSION */}
      {/* ------------------------------------------------------------- */}
      {confirmDeleteJoiningCandidate && (
        <div className="fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 animate-in">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div className="flex items-start justify-between gap-3">
              <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                  <Trash2 className="w-5 h-5" />
                </div>
                <div>
                  <h3 className="text-base font-black text-slate-900">Delete Joining Submission?</h3>
                  <p className="text-2xs text-slate-500 font-medium mt-0.5">
                    This action removes the submission record from the registry and database.
                  </p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setConfirmDeleteJoiningCandidate(null)}
                disabled={deletingJoiningId !== null}
                className="text-slate-400 hover:text-slate-600"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-3.5 bg-slate-50 border border-slate-200 rounded-2xl text-xs space-y-1">
              <p className="font-bold text-slate-900">{confirmDeleteJoiningCandidate.full_name}</p>
              <p className="text-slate-500">{confirmDeleteJoiningCandidate.email} &bull; {confirmDeleteJoiningCandidate.department}</p>
            </div>

            {deleteJoiningError && (
              <div className="p-3 bg-rose-50 border border-rose-200 rounded-xl text-xs font-semibold text-rose-700 flex items-center gap-2">
                <AlertCircle className="w-4 h-4 shrink-0" />
                <span>{deleteJoiningError}</span>
              </div>
            )}

            <div className="flex justify-end gap-2.5 pt-2">
              <button
                type="button"
                onClick={() => setConfirmDeleteJoiningCandidate(null)}
                disabled={deletingJoiningId !== null}
                className="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition disabled:opacity-50"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={() => void handleConfirmDeleteJoining()}
                disabled={deletingJoiningId === confirmDeleteJoiningCandidate.id}
                className="px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition inline-flex items-center gap-1.5 shadow-sm disabled:opacity-60"
              >
                <Trash2 className="w-3.5 h-3.5" />
                <span>{deletingJoiningId === confirmDeleteJoiningCandidate.id ? 'Deleting...' : 'Delete Submission'}</span>
              </button>
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: FULL JOINING INFORMATION FORM FOR DIRECT FILLING */}
      {/* ------------------------------------------------------------- */}
      {showJoiningFormModal && (
        <div className="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm p-4 flex items-center justify-center animate-in">
          <div className="max-w-4xl w-full my-auto">
            <JoiningInformationFormView 
              onClose={() => setShowJoiningFormModal(false)}
              onSuccess={() => setShowJoiningFormModal(false)}
            />
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: EDIT REGISTRATION FORM FIELD */}
      {/* ------------------------------------------------------------- */}
      {editingField && (
        <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4 animate-in zoom-in-95 duration-200">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div>
                <h3 className="font-extrabold text-sm text-slate-900 flex items-center gap-2">
                  <Edit3 className="w-4 h-4 text-blue-600" />
                  Edit Form Field: {editingField.field_label}
                </h3>
                <p className="text-3xs text-slate-400 font-mono mt-0.5">Key: {editingField.field_key}</p>
              </div>
              <button onClick={() => setEditingField(null)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleUpdateField} className="space-y-4 text-xs">
              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Field Display Name (Label)</label>
                <input
                  type="text"
                  required
                  value={editingField.field_label}
                  onChange={(e) => setEditingField({ ...editingField, field_label: e.target.value })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                />
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-1">Field Type</label>
                <select
                  value={editingField.field_type}
                  onChange={(e) => setEditingField({ ...editingField, field_type: e.target.value as any })}
                  className="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                >
                  <option value="text">Text Input</option>
                  <option value="select">Dropdown Select</option>
                  <option value="date">Date Picker</option>
                  <option value="tel">Telephone / Phone</option>
                  <option value="email">Email</option>
                  <option value="textarea">Text Area</option>
                </select>
              </div>

              {editingField.field_type === 'select' && (
                <div className="space-y-2">
                  <label className="block text-2xs font-bold text-slate-600">
                    Dropdown Options ({editingField.field_options?.length || 0})
                  </label>
                  
                  <div className="flex gap-2">
                    <input
                      type="text"
                      placeholder="Add new option..."
                      value={newOptionInput}
                      onChange={(e) => setNewOptionInput(e.target.value)}
                      onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                          e.preventDefault();
                          handleAddOption();
                        }
                      }}
                      className="flex-1 p-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold"
                    />
                    <button
                      type="button"
                      onClick={handleAddOption}
                      className="px-3.5 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition"
                    >
                      Add
                    </button>
                  </div>

                  <div className="max-h-48 overflow-y-auto space-y-1.5 p-2 bg-slate-50 rounded-xl border border-slate-100 custom-scrollbar">
                    {editingField.field_options?.map((opt, idx) => (
                      <div key={idx} className="flex items-center justify-between px-3 py-1.5 bg-white rounded-lg border border-slate-200/80 text-2xs font-bold">
                        <span className="truncate">{opt}</span>
                        <button
                          type="button"
                          onClick={() => handleRemoveOption(opt)}
                          className="text-slate-400 hover:text-rose-600 transition"
                        >
                          <X className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    ))}
                  </div>
                </div>
              )}

              <div className="flex justify-end gap-2 pt-2 border-t">
                <button
                  type="button"
                  onClick={() => setEditingField(null)}
                  className="px-4 py-2 bg-slate-100 text-slate-700 text-xs font-bold rounded-xl hover:bg-slate-200 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 shadow-sm transition"
                >
                  Save Changes
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* MODAL: DIRECT REGISTRATION FORM MODAL */}
      {showRegFormModal && (
        <div className="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm p-4 flex items-center justify-center animate-in">
          <div className="max-w-4xl w-full my-auto">
            <PublicRegistrationFormView
              onClose={() => {
                setShowRegFormModal(false);
                refreshSubmissions();
              }}
              onSuccess={() => {
                setShowRegFormModal(false);
                refreshSubmissions();
              }}
            />
          </div>
        </div>
      )}
    </div>
  );
};
