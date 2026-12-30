import React, { useEffect, useState } from 'react';
import {
  Building2,
  Calendar,
  User,
  Mail,
  Phone,
  MapPin,
  Briefcase,
  CreditCard,
  ShieldAlert,
  CheckCircle2,
  ArrowLeft,
  FileCheck,
  Send,
  Sparkles,
  Copy,
  Check,
  Share2
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { apiLoadAppSetting } from '../lib/db';
import { JoiningSubmission } from '../types';
import { BrandLogo } from '../components/BrandLogo';
import { lookupPostalCode } from '../lib/postalLookup';

interface JoiningFormProps {
  isStandalone?: boolean;
  onClose?: () => void;
  onSuccess?: () => void;
}

export const JoiningInformationFormView: React.FC<JoiningFormProps> = ({
  isStandalone = false,
  onClose,
  onSuccess
}) => {
  const { addJoiningSubmission } = useAuth();

  const [submitted, setSubmitted] = useState(false);
  const [sameAsPermanent, setSameAsPermanent] = useState(true);
  const [copiedLink, setCopiedLink] = useState(false);

  // Calibrated schema: cached copy first, then the IT-saved version from Supabase (public read)
  const [schema, setSchema] = useState(() => {
    try {
      const saved = localStorage.getItem('sixs_joining_schema');
      if (saved) return JSON.parse(saved);
    } catch (e) {
      console.warn('Error reading saved joining schema in form:', e);
    }
    return { section1Enabled: true, section2Enabled: true, section3Enabled: true };
  });

  useEffect(() => {
    let active = true;
    apiLoadAppSetting<any>('it_joining_schema')
      .then((res) => {
        if (!active || !res.success || !res.found || !res.value || typeof res.value !== 'object') return;
        setSchema((prev: any) => ({ ...prev, ...res.value }));
      })
      .catch(() => { /* keep cached/default schema */ });
    return () => { active = false; };
  }, []);

  const getShareableUrl = () => {
    if (typeof window !== 'undefined') {
      return `${window.location.origin}${window.location.pathname}#join`;
    }
    return '';
  };

  const handleCopyLink = () => {
    navigator.clipboard.writeText(getShareableUrl());
    setCopiedLink(true);
    setTimeout(() => setCopiedLink(false), 2000);
  };

  const handleNativeShare = async () => {
    if (typeof navigator !== 'undefined' && (navigator as any).share) {
      try {
        await (navigator as any).share({
          title: 'Centre for Sports Science - Joining Information Form',
          text: 'Official Onboarding & Joining Gateway for Staff and Interns at CSS.',
          url: getShareableUrl()
        });
      } catch (err) {
        handleCopyLink();
      }
    } else {
      handleCopyLink();
    }
  };

  const [formData, setFormData] = useState({
    joining_date: new Date().toISOString().split('T')[0],
    full_name: '',
    dob: '2000-01-01',
    gender: 'Male',
    contact_number: '',
    email: '',
    blood_group: 'O+',
    permanent_address: '',
    permanent_city: 'Bengaluru',
    permanent_state: 'Karnataka',
    permanent_postal_code: '',
    position_job_title: '',
    department: 'Physiotherapy',
    employment_type: ['Full-Time'],
    documents: ['Resume', 'ID Proof (Aadhaar/Passport/DL)'],
    bank_name: '',
    account_number: '',
    ifsc_code: '',
    pan_number: '',
    emergency_contact_name: '',
    emergency_contact_phone: '',
    emergency_contact_relation: 'Parent / Spouse'
  });

  const [postalLookupStatus, setPostalLookupStatus] = useState<'idle' | 'loading' | 'found' | 'not_found'>('idle');
  const [postalLookupNote, setPostalLookupNote] = useState('');

  useEffect(() => {
    const cleanPin = formData.permanent_postal_code.replace(/[^0-9]/g, '');
    if (cleanPin.length !== 6) {
      setPostalLookupStatus('idle');
      setPostalLookupNote('');
      return;
    }

    const controller = new AbortController();
    setPostalLookupStatus('loading');
    setPostalLookupNote('Looking up PIN...');

    lookupPostalCode(cleanPin, controller.signal)
      .then((res) => {
        if (controller.signal.aborted) return;
        if (res.success && (res.city || res.state)) {
          setFormData((prev) => ({
            ...prev,
            permanent_city: res.city || prev.permanent_city,
            permanent_state: res.state || prev.permanent_state,
          }));
          setPostalLookupStatus('found');
          setPostalLookupNote(`Detected: ${[res.city, res.state].filter(Boolean).join(', ')}`);
        } else {
          setPostalLookupStatus('not_found');
          setPostalLookupNote(res.message || 'PIN not found — enter City & State manually.');
        }
      })
      .catch((err) => {
        if (err?.name === 'AbortError') return;
        setPostalLookupStatus('not_found');
        setPostalLookupNote('Could not verify PIN — please enter City & State manually.');
      });

    return () => controller.abort();
  }, [formData.permanent_postal_code]);

  const handleEmploymentTypeToggle = (type: string) => {
    setFormData(prev => ({
      ...prev,
      employment_type: prev.employment_type.includes(type)
        ? prev.employment_type.filter(t => t !== type)
        : [...prev.employment_type, type]
    }));
  };

  const handleDocumentToggle = (doc: string) => {
    setFormData(prev => ({
      ...prev,
      documents: prev.documents.includes(doc)
        ? prev.documents.filter(d => d !== doc)
        : [...prev.documents, doc]
    }));
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    if (!formData.full_name.trim() || !formData.email.trim() || !formData.contact_number.trim()) {
      alert('Please fill in your Full Name, Email, and Phone Number.');
      return;
    }

    const newSubmission: JoiningSubmission = {
      id: 'join-' + Date.now().toString(36) + '-' + Math.random().toString(36).substring(2, 5),
      joining_date: formData.joining_date || null,
      full_name: formData.full_name.trim(),
      dob: formData.dob || null,
      gender: formData.gender,
      contact_number: formData.contact_number.trim(),
      email: formData.email.trim(),
      blood_group: formData.blood_group,
      permanent_address: formData.permanent_address.trim(),
      permanent_city: formData.permanent_city.trim(),
      permanent_state: formData.permanent_state.trim(),
      permanent_postal_code: formData.permanent_postal_code.trim(),
      position_job_title: formData.position_job_title.trim() || 'Clinical Consultant',
      department: formData.department,
      employment_type: formData.employment_type,
      documents: formData.documents,
      bank_name: formData.bank_name.trim(),
      account_number: formData.account_number.trim(),
      ifsc_code: formData.ifsc_code.trim(),
      pan_number: formData.pan_number.trim(),
      emergency_contact_name: formData.emergency_contact_name.trim(),
      emergency_contact_phone: formData.emergency_contact_phone.trim(),
      emergency_contact_relation: formData.emergency_contact_relation,
      created_at: new Date().toISOString(),
      onboarded_at: null,
      onboarded_username: null
    };

    addJoiningSubmission(newSubmission);
    setSubmitted(true);
    if (onSuccess) onSuccess();
  };

  if (submitted) {
    return (
      <div className="min-h-screen bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] flex items-center justify-center p-4">
        <div className="max-w-xl w-full bg-white rounded-3xl p-8 md:p-10 shadow-2xl border border-slate-100 text-center space-y-6 animate-in zoom-in-95 duration-200">
          <div className="w-20 h-20 bg-emerald-100 text-emerald-600 rounded-3xl mx-auto flex items-center justify-center text-3xl shadow-lg shadow-emerald-500/10">
            <CheckCircle2 className="w-10 h-10" />
          </div>

          <div className="space-y-2">
            <h2 className="text-2xl font-black text-slate-900 tracking-tight">Joining Information Submitted!</h2>
            <p className="text-xs text-slate-500 leading-relaxed font-medium">
              Thank you, <strong className="text-slate-800">{formData.full_name}</strong>. Your profile has been queued at the Centre for Sports Science IT Support console.
            </p>
          </div>

          <div className="p-4 bg-blue-50 border border-blue-200/60 rounded-2xl text-left space-y-2 text-xs">
            <p className="font-bold text-blue-900 flex items-center gap-1.5">
              <Sparkles className="w-4 h-4 text-blue-600" /> Next Step (IT Support Activation):
            </p>
            <p className="text-blue-800 text-2xs leading-relaxed">
              The IT Support administrator will review your application under <strong>Forms &rarr; Joining Form &rarr; Registry Submissions</strong> and provision your login credentials (username, password &amp; role access).
            </p>
          </div>

          <div className="pt-2">
            <button
              onClick={() => {
                if (onClose) onClose();
                else window.location.href = '/';
              }}
              className="w-full py-3.5 bg-slate-900 hover:bg-black text-white rounded-xl text-xs font-bold transition shadow-md"
            >
              Return to Login Portal
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] py-8 px-4 font-sans text-[#0a192f] antialiased">
      <div className="max-w-4xl mx-auto mb-4 flex items-center justify-between gap-3 flex-wrap">
        <button
          type="button"
          onClick={() => {
            if (onClose) onClose();
            else {
              if (typeof window !== 'undefined') {
                window.location.hash = '';
                window.history.pushState('', document.title, window.location.pathname + window.location.search);
              }
            }
          }}
          className="px-4 py-2 bg-white/80 hover:bg-white text-slate-700 rounded-xl text-xs font-bold border border-slate-200 flex items-center gap-1.5 shadow-2xs transition"
        >
          <ArrowLeft className="w-4 h-4" /> Back to Portal
        </button>

        <div className="flex items-center gap-2 ml-auto">
          <button
            type="button"
            onClick={handleCopyLink}
            className="px-3.5 py-2 bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
            title="Copy Public Joining Link"
          >
            {copiedLink ? <Check className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4 text-slate-500" />}
            {copiedLink ? 'Link Copied!' : 'Copy Shareable Link'}
          </button>

          <button
            type="button"
            onClick={handleNativeShare}
            className="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-xs"
            title="Share Joining Link"
          >
            <Share2 className="w-4 h-4" />
            <span className="hidden sm:inline">Share</span>
          </button>
        </div>
      </div>

      <div className="max-w-4xl mx-auto bg-white shadow-2xl rounded-3xl overflow-hidden border border-slate-100">
        {/* Header */}
        <div className="border-b border-gray-100 p-8 text-center bg-gradient-to-b from-slate-50/80 to-white relative">
          <div className="flex justify-center mb-3">
            <BrandLogo size="lg" />
          </div>
          <div className="flex items-center justify-center gap-2 mb-2">
            <Building2 className="w-6 h-6 text-blue-600" />
            <h1 className="text-2xl font-black uppercase tracking-wider text-slate-900">Joining Information</h1>
          </div>
          <p className="text-xs text-slate-500 font-medium">
            Please fill in your authentic personal, employment, and banking details for system credential creation.
          </p>

          <div className="mt-6 flex justify-center text-xs">
            <div className="flex items-center gap-2 max-w-xs w-full bg-slate-50 px-4 py-2 rounded-xl border border-slate-200">
              <label className="font-bold text-slate-700 whitespace-nowrap">Joining Date <span className="text-rose-500">*</span>:</label>
              <input
                type="date"
                required
                value={formData.joining_date}
                onChange={(e) => setFormData({ ...formData, joining_date: e.target.value })}
                className="w-full bg-transparent font-bold text-slate-800 outline-none"
              />
            </div>
          </div>
        </div>

        <form onSubmit={handleSubmit} className="p-6 md:p-10 space-y-10">

          {/* SECTION 1: Personal Details */}
          {schema.section1Enabled !== false && (
            <section className="space-y-6">
              <div className="flex items-center gap-2 border-b border-slate-100 pb-3">
                <span className="bg-blue-600 text-white px-3 py-1 rounded-lg text-3xs font-black uppercase tracking-wider">
                  Section 1
                </span>
                <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                  <User className="w-4 h-4 text-blue-600" /> Personal &amp; Contact Details
                </h2>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-5 text-xs">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">
                    Full Name <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. Dr. Sarah Jenkins"
                    value={formData.full_name}
                    onChange={(e) => setFormData({ ...formData, full_name: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 outline-none focus:ring-2 focus:ring-blue-500/20"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">
                    Date of Birth <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="date"
                    required
                    value={formData.dob}
                    onChange={(e) => setFormData({ ...formData, dob: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 outline-none focus:ring-2 focus:ring-blue-500/20"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">
                    Gender <span className="text-rose-500">*</span>
                  </label>
                  <div className="flex items-center gap-4 p-3 bg-slate-50 border border-slate-200 rounded-xl font-semibold">
                    {['Male', 'Female', 'Other'].map(g => (
                      <label key={g} className="flex items-center gap-1.5 cursor-pointer">
                        <input
                          type="radio"
                          name="gender"
                          value={g}
                          checked={formData.gender === g}
                          onChange={(e) => setFormData({ ...formData, gender: e.target.value })}
                          className="text-blue-600"
                        />
                        <span>{g}</span>
                      </label>
                    ))}
                  </div>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">
                    Blood Group <span className="text-rose-500">*</span>
                  </label>
                  <select
                    value={formData.blood_group}
                    onChange={(e) => setFormData({ ...formData, blood_group: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 outline-none"
                  >
                    {['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'].map(bg => (
                      <option key={bg} value={bg}>{bg}</option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">
                    Contact Number (Phone) <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="tel"
                    required
                    placeholder="+91 98765 43210"
                    value={formData.contact_number}
                    onChange={(e) => setFormData({ ...formData, contact_number: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 outline-none focus:ring-2 focus:ring-blue-500/20"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">
                    Email Address <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="email"
                    required
                    placeholder="name@domain.com"
                    value={formData.email}
                    onChange={(e) => setFormData({ ...formData, email: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 outline-none focus:ring-2 focus:ring-blue-500/20"
                  />
                </div>
              </div>

              {/* Permanent Address */}
              <div className="space-y-3 pt-2">
                <label className="block text-2xs font-bold text-slate-600">Residential Address</label>
                <textarea
                  rows={2}
                  required
                  placeholder="Street address, building, apartment..."
                  value={formData.permanent_address}
                  onChange={(e) => setFormData({ ...formData, permanent_address: e.target.value })}
                  className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-900 outline-none"
                />
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                  <input
                    type="text"
                    required
                    placeholder="City (e.g. Bengaluru)"
                    value={formData.permanent_city}
                    onChange={(e) => setFormData({ ...formData, permanent_city: e.target.value })}
                    className="p-3 bg-slate-50 border border-slate-200 rounded-xl font-semibold"
                  />
                  <input
                    type="text"
                    required
                    placeholder="State (e.g. Karnataka)"
                    value={formData.permanent_state}
                    onChange={(e) => setFormData({ ...formData, permanent_state: e.target.value })}
                    className="p-3 bg-slate-50 border border-slate-200 rounded-xl font-semibold"
                  />
                  <div>
                    <input
                      type="text"
                      required
                      inputMode="numeric"
                      maxLength={6}
                      placeholder="PIN / Postal Code"
                      value={formData.permanent_postal_code}
                      onChange={(e) => setFormData({ ...formData, permanent_postal_code: e.target.value.replace(/[^0-9]/g, '') })}
                      className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-semibold"
                    />
                    {postalLookupNote && (
                      <p
                        className={`text-[11px] font-medium mt-1 ${
                          postalLookupStatus === 'found'
                            ? 'text-emerald-600'
                            : postalLookupStatus === 'not_found'
                              ? 'text-amber-600'
                              : 'text-slate-500'
                        }`}
                      >
                        {postalLookupNote}
                      </p>
                    )}
                  </div>
                </div>
              </div>
            </section>
          )}

          {/* SECTION 2: Position & Department Details */}
          {schema.section3Enabled !== false && (
            <section className="space-y-6">
              <div className="flex items-center gap-2 border-b border-slate-100 pb-3">
                <span className="bg-indigo-600 text-white px-3 py-1 rounded-lg text-3xs font-black uppercase tracking-wider">
                  Section 2
                </span>
                <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                  <Briefcase className="w-4 h-4 text-indigo-600" /> Position &amp; Department Mapping
                </h2>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-5 text-xs">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">
                    Position / Job Title <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. Senior Physiotherapist, Strength Coach, Intern"
                    value={formData.position_job_title}
                    onChange={(e) => setFormData({ ...formData, position_job_title: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 outline-none"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">
                    Primary Department <span className="text-rose-500">*</span>
                  </label>
                  <select
                    value={formData.department}
                    onChange={(e) => setFormData({ ...formData, department: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 outline-none"
                  >
                    <option value="Physiotherapy">Physiotherapy &amp; Clinical Rehab</option>
                    <option value="Strength and Conditioning">Strength &amp; Conditioning</option>
                    <option value="Sports Nutrition">Sports Nutrition</option>
                    <option value="Biomechanics">Biomechanics Lab</option>
                    <option value="Sports Psychology">Sports Psychology</option>
                    <option value="Centre Administration">Centre Administration / Frontdesk</option>
                    <option value="IT &amp; Systems">IT &amp; Systems Infrastructure</option>
                    <option value="Internship Program">Internship Program</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-2xs font-bold text-slate-600 mb-2">Employment Type</label>
                <div className="flex flex-wrap gap-3 text-xs font-bold text-slate-700">
                  {['Full-Time', 'Part-Time', 'Contract', 'Intern', 'Consulting'].map(t => (
                    <button
                      type="button"
                      key={t}
                      onClick={() => handleEmploymentTypeToggle(t)}
                      className={`px-3.5 py-1.5 rounded-xl border transition ${formData.employment_type.includes(t)
                          ? 'bg-blue-600 text-white border-blue-600 shadow-2xs'
                          : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'
                        }`}
                    >
                      {t}
                    </button>
                  ))}
                </div>
              </div>
            </section>
          )}

          {/* SECTION 3: Banking & Payroll Setup */}
          {schema.section2Enabled !== false && (
            <section className="space-y-6">
              <div className="flex items-center gap-2 border-b border-slate-100 pb-3">
                <span className="bg-emerald-600 text-white px-3 py-1 rounded-lg text-3xs font-black uppercase tracking-wider">
                  Section 3
                </span>
                <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                  <CreditCard className="w-4 h-4 text-emerald-600" /> Banking &amp; Financial Credential Setup
                </h2>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-5 text-xs">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">Bank Name</label>
                  <input
                    type="text"
                    placeholder="e.g. HDFC Bank, SBI, ICICI"
                    value={formData.bank_name}
                    onChange={(e) => setFormData({ ...formData, bank_name: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-900 outline-none"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">Bank Account Number</label>
                  <input
                    type="text"
                    placeholder="Enter account number"
                    value={formData.account_number}
                    onChange={(e) => setFormData({ ...formData, account_number: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-900 outline-none"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">IFSC Code</label>
                  <input
                    type="text"
                    placeholder="e.g. HDFC0001234"
                    value={formData.ifsc_code}
                    onChange={(e) => setFormData({ ...formData, ifsc_code: e.target.value.toUpperCase() })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-900 outline-none uppercase"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">PAN Card Number</label>
                  <input
                    type="text"
                    placeholder="e.g. ABCDE1234F"
                    value={formData.pan_number}
                    onChange={(e) => setFormData({ ...formData, pan_number: e.target.value.toUpperCase() })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-mono font-bold text-slate-900 outline-none uppercase"
                  />
                </div>
              </div>
            </section>
          )}

          {/* SECTION 4: Emergency Contacts */}
          {schema.section1Enabled !== false && (
            <section className="space-y-6">
              <div className="flex items-center gap-2 border-b border-slate-100 pb-3">
                <span className="bg-amber-600 text-white px-3 py-1 rounded-lg text-3xs font-black uppercase tracking-wider">
                  Section 4
                </span>
                <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                  <ShieldAlert className="w-4 h-4 text-amber-600" /> Emergency Contact
                </h2>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-5 text-xs">
                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">Contact Person Name</label>
                  <input
                    type="text"
                    placeholder="Full name"
                    value={formData.emergency_contact_name}
                    onChange={(e) => setFormData({ ...formData, emergency_contact_name: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">Relationship</label>
                  <input
                    type="text"
                    placeholder="e.g. Parent, Spouse, Guardian"
                    value={formData.emergency_contact_relation}
                    onChange={(e) => setFormData({ ...formData, emergency_contact_relation: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>

                <div>
                  <label className="block text-2xs font-bold text-slate-600 mb-1.5">Emergency Phone</label>
                  <input
                    type="tel"
                    placeholder="+91 98000 00000"
                    value={formData.emergency_contact_phone}
                    onChange={(e) => setFormData({ ...formData, emergency_contact_phone: e.target.value })}
                    className="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl font-bold"
                  />
                </div>
              </div>
            </section>
          )}

          {/* Submit Action */}
          <div className="pt-6 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4">
            <p className="text-2xs text-slate-400 font-medium">
              By submitting, you certify that the information entered is accurate for background verification.
            </p>
            <button
              type="submit"
              className="w-full sm:w-auto px-8 py-4 bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white rounded-2xl text-xs font-black uppercase tracking-wider shadow-lg shadow-blue-500/20 transition flex items-center justify-center gap-2"
            >
              <Send className="w-4 h-4" /> Submit Joining Form
            </button>
          </div>

        </form>
      </div>
    </div>
  );
};

