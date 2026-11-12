import React, { useState, useEffect } from 'react';
import { 
  Building2, 
  User, 
  Calendar, 
  Phone, 
  Mail, 
  MapPin, 
  Activity, 
  CheckCircle2, 
  ArrowLeft, 
  Send, 
  Copy, 
  Check, 
  Share2, 
  Sparkles, 
  ShieldCheck, 
  Award, 
  FileText,
  Clock,
  Heart
} from 'lucide-react';
import { supabase, isSupabaseConfigured, DEMO_ATHLETES } from '../lib/supabase';
import { AthleteRegistration } from '../types';

interface PublicRegistrationFormProps {
  isStandalone?: boolean;
  onClose?: () => void;
  onSuccess?: (record: any) => void;
}

export const PublicRegistrationFormView: React.FC<PublicRegistrationFormProps> = ({ 
  isStandalone = false,
  onClose, 
  onSuccess 
}) => {
  const [submitted, setSubmitted] = useState(false);
  const [assignedUid, setAssignedUid] = useState('');
  const [copiedLink, setCopiedLink] = useState(false);
  const [copiedUid, setCopiedUid] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  // Form State
  const [formData, setFormData] = useState({
    category: 'Athlete' as 'Athlete' | 'Visitor' | 'Intern',
    full_name: '',
    dob: '2004-01-01',
    gender: 'Male',
    blood_group: 'O+',
    phone: '',
    email: '',
    aadhaarNumber: '',
    address: '',
    city: 'Bengaluru',
    state: 'Karnataka',
    postalCode: '',
    sport_type: 'Athletics (Track & Field)',
    currentRole: 'Athlete',
    level: 'National',
    dominantSide: 'Right',
    referredBy: 'Self / Walk-in',
    visit_purpose: 'Biomechanical Screening & Assessment',
    preferred_time_slot: '10:00 AM - 11:00 AM',
    college: '',
    emergency_contact_name: '',
    emergency_contact_phone: '',
    emergency_contact_relation: 'Parent / Spouse'
  });

  const getShareableUrl = () => {
    if (typeof window !== 'undefined') {
      return `${window.location.origin}${window.location.pathname}#register`;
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
          title: 'Centre for Sports Science - Registration Form',
          text: 'Official Public Registration Gateway for Athletes, Patients and Visitors at CSS.',
          url: getShareableUrl()
        });
      } catch (err) {
        // User cancelled or share failed, fallback to copy
        handleCopyLink();
      }
    } else {
      handleCopyLink();
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    if (!formData.full_name.trim() || !formData.phone.trim()) {
      alert('Please fill in your Full Name and Contact Phone Number.');
      return;
    }

    setIsSubmitting(true);

    // Generate unique ID
    const randomSeq = Math.floor(100 + Math.random() * 900);
    const newUid = `ATH-2026-${randomSeq}`;
    setAssignedUid(newUid);

    const newRecord: AthleteRegistration = {
      id: Date.now(),
      athlete_uid: newUid,
      full_name: formData.full_name.trim(),
      dob: formData.dob || '2004-01-01',
      gender: formData.gender,
      phone: formData.phone.trim(),
      email: formData.email.trim(),
      category: formData.category,
      billing_category: 'Regular',
      sport_type: formData.sport_type || 'General Athletics',
      blood_group: formData.blood_group,
      dominant_side: formData.dominantSide,
      current_role: formData.currentRole,
      visit_purpose: formData.visit_purpose,
      college: formData.college,
      created_at: new Date().toISOString().split('T')[0],
      vip_flag: false
    };

    // 1. Sync to DEMO_ATHLETES in-memory
    DEMO_ATHLETES.unshift(newRecord);

    // 2. Sync to localStorage
    try {
      const existing = localStorage.getItem('sixs_public_registrations');
      const list = existing ? JSON.parse(existing) : [];
      list.unshift({
        ...newRecord,
        address: formData.address,
        city: formData.city,
        state: formData.state,
        postal_code: formData.postalCode,
        emergency_contact_name: formData.emergency_contact_name,
        emergency_contact_phone: formData.emergency_contact_phone,
        preferred_time_slot: formData.preferred_time_slot,
        referred_by: formData.referredBy
      });
      localStorage.setItem('sixs_public_registrations', JSON.stringify(list));
    } catch (err) {
      console.warn('Error persisting public registration:', err);
    }

    // 3. Sync to Supabase if configured
    if (isSupabaseConfigured) {
      try {
        await supabase.from('registrations').insert([{
          athlete_uid: newUid,
          full_name: formData.full_name.trim(),
          dob: formData.dob,
          gender: formData.gender,
          phone: formData.phone.trim(),
          email: formData.email.trim(),
          category: formData.category,
          billing_category: 'Regular',
          sport_type: formData.sport_type,
          blood_group: formData.blood_group,
          dominant_side: formData.dominantSide,
          current_role: formData.currentRole,
          visit_purpose: formData.visit_purpose,
          address: formData.address,
          city: formData.city,
          state: formData.state,
          postal_code: formData.postalCode,
          college: formData.college
        }]);
      } catch (err) {
        console.warn('Supabase sync note for public registration:', err);
      }
    }

    setIsSubmitting(false);
    setSubmitted(true);
    if (onSuccess) onSuccess(newRecord);
  };

  const handleReturnToPortal = () => {
    if (onClose) {
      onClose();
    } else {
      if (typeof window !== 'undefined') {
        window.location.hash = '';
        window.history.pushState('', document.title, window.location.pathname + window.location.search);
      }
    }
  };

  // SUCCESS CONFIRMATION VIEW
  if (submitted) {
    return (
      <div className="min-h-screen bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] flex items-center justify-center p-4">
        <div className="max-w-xl w-full bg-white rounded-3xl p-8 md:p-10 shadow-2xl border border-slate-100 text-center space-y-6 animate-in zoom-in-95 duration-200">
          <div className="w-20 h-20 bg-emerald-100 text-emerald-600 rounded-3xl mx-auto flex items-center justify-center text-3xl shadow-lg shadow-emerald-500/10">
            <CheckCircle2 className="w-10 h-10" />
          </div>

          <div className="space-y-2">
            <h2 className="text-2xl font-black text-slate-900 tracking-tight">Registration Completed!</h2>
            <p className="text-xs text-slate-500 leading-relaxed font-medium">
              Thank you, <strong className="text-slate-800">{formData.full_name}</strong>. Your profile has been registered in the Centre for Sports Science system.
            </p>
          </div>

          {/* Assigned Athlete UID Badge */}
          <div className="p-5 bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200/80 rounded-2xl text-center space-y-2">
            <p className="text-3xs uppercase tracking-widest font-black text-blue-600">Your Assigned Registration ID</p>
            <div className="flex items-center justify-center gap-3">
              <span className="font-mono text-2xl md:text-3xl font-black text-blue-900 tracking-wider">
                {assignedUid}
              </span>
              <button
                type="button"
                onClick={() => {
                  navigator.clipboard.writeText(assignedUid);
                  setCopiedUid(true);
                  setTimeout(() => setCopiedUid(false), 2000);
                }}
                className="px-3 py-1.5 bg-white border border-blue-200 text-blue-700 rounded-xl text-xs font-bold hover:bg-blue-50 transition flex items-center gap-1 shadow-2xs"
                title="Copy Registration ID"
              >
                {copiedUid ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                {copiedUid ? 'Copied' : 'Copy'}
              </button>
            </div>
            <p className="text-2xs text-slate-600 font-medium">
              Category: <span className="font-bold text-slate-800">{formData.category}</span> • Sport: <span className="font-bold text-slate-800">{formData.sport_type}</span>
            </p>
          </div>

          <div className="p-4 bg-slate-50 border border-slate-200/80 rounded-2xl text-left space-y-2 text-xs">
            <p className="font-bold text-slate-800 flex items-center gap-1.5">
              <Sparkles className="w-4 h-4 text-amber-500" /> Next Step (Front Desk Check-in):
            </p>
            <p className="text-slate-600 text-2xs leading-relaxed">
              When arriving at the Centre for Sports Science, present your ID <strong className="text-slate-900 font-mono">{assignedUid}</strong> at the front desk reception or clinical consultation bay for your assessment session.
            </p>
          </div>

          <div className="flex flex-col sm:flex-row gap-3 pt-2">
            <button
              onClick={() => {
                setSubmitted(false);
                setFormData(prev => ({
                  ...prev,
                  full_name: '',
                  phone: '',
                  email: '',
                  address: ''
                }));
              }}
              className="flex-1 py-3 bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 rounded-xl text-xs font-bold transition shadow-xs"
            >
              Register Another Person
            </button>
            <button
              onClick={handleReturnToPortal}
              className="flex-1 py-3 bg-slate-900 hover:bg-black text-white rounded-xl text-xs font-bold transition shadow-md"
            >
              Return to Portal
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] py-8 px-4 font-sans text-[#0a192f] antialiased">
      {/* Top Bar with Return and Share Link buttons */}
      <div className="max-w-4xl mx-auto mb-4 flex items-center justify-between gap-3 flex-wrap">
        <button
          type="button"
          onClick={handleReturnToPortal}
          className="px-4 py-2 bg-white/80 hover:bg-white text-slate-700 rounded-xl text-xs font-bold border border-slate-200 flex items-center gap-1.5 shadow-2xs transition"
        >
          <ArrowLeft className="w-4 h-4" /> Back to Portal
        </button>

        <div className="flex items-center gap-2 ml-auto">
          <button
            type="button"
            onClick={handleCopyLink}
            className="px-3.5 py-2 bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-2xs"
            title="Copy Public Registration Link"
          >
            {copiedLink ? <Check className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4 text-slate-500" />}
            {copiedLink ? 'Link Copied!' : 'Copy Shareable Link'}
          </button>

          <button
            type="button"
            onClick={handleNativeShare}
            className="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-xs"
            title="Share Registration Link"
          >
            <Share2 className="w-4 h-4" />
            <span className="hidden sm:inline">Share</span>
          </button>
        </div>
      </div>

      {/* Main Registration Card */}
      <div className="max-w-4xl mx-auto bg-white shadow-2xl rounded-3xl overflow-hidden border border-slate-100">
        
        {/* Card Header */}
        <div className="border-b border-gray-100 p-8 text-center bg-gradient-to-b from-slate-50/80 to-white relative">
          <div className="flex items-center justify-center gap-2 mb-2">
            <Building2 className="w-7 h-7 text-blue-600" />
            <h1 className="text-2xl font-black uppercase tracking-wider text-slate-900">
              Registration Gateway
            </h1>
          </div>
          <p className="text-xs text-slate-500 font-medium max-w-lg mx-auto">
            Centre for Sports Science • High Performance &amp; Sports Medicine. Self-service registration for athletes, patients, visitors, and interns.
          </p>

          {/* Category Selector Tabs */}
          <div className="mt-6 flex justify-center">
            <div className="inline-flex bg-slate-100 p-1.5 rounded-2xl gap-1 border border-slate-200 shadow-2xs">
              {(['Athlete', 'Visitor', 'Intern'] as const).map((cat) => (
                <button
                  key={cat}
                  type="button"
                  onClick={() => setFormData({ ...formData, category: cat })}
                  className={`px-5 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition ${
                    formData.category === cat
                      ? 'bg-[#0a192f] text-white shadow-sm'
                      : 'text-slate-600 hover:bg-white/60'
                  }`}
                >
                  {cat === 'Athlete' ? '🏃 Athlete' : cat === 'Visitor' ? '👤 Visitor / Patient' : '🎓 Intern'}
                </button>
              ))}
            </div>
          </div>
        </div>

        {/* The Form */}
        <form onSubmit={handleSubmit} className="p-6 md:p-10 space-y-10">
          
          {/* SECTION 1: Personal Details */}
          <section className="space-y-6">
            <div className="flex items-center gap-2 border-b border-slate-100 pb-3">
              <span className="bg-blue-600 text-white px-3 py-1 rounded-lg text-3xs font-black uppercase tracking-wider">
                Section 1
              </span>
              <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                <User className="w-4 h-4 text-blue-600" /> Personal &amp; Demographic Information
              </h2>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Full Name <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Rohan Sharma"
                  value={formData.full_name}
                  onChange={(e) => setFormData({ ...formData, full_name: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Date of Birth <span className="text-rose-500">*</span>
                </label>
                <input
                  type="date"
                  required
                  value={formData.dob}
                  onChange={(e) => setFormData({ ...formData, dob: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Gender
                </label>
                <select
                  value={formData.gender}
                  onChange={(e) => setFormData({ ...formData, gender: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                >
                  <option value="Male">Male</option>
                  <option value="Female">Female</option>
                  <option value="Non-binary">Non-binary</option>
                  <option value="Prefer not to say">Prefer not to say</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Blood Group
                </label>
                <select
                  value={formData.blood_group}
                  onChange={(e) => setFormData({ ...formData, blood_group: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                >
                  {['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'].map((bg) => (
                    <option key={bg} value={bg}>{bg}</option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Contact Phone Number <span className="text-rose-500">*</span>
                </label>
                <div className="relative">
                  <Phone className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type="tel"
                    required
                    placeholder="+91 98765 43210"
                    value={formData.phone}
                    onChange={(e) => setFormData({ ...formData, phone: e.target.value })}
                    className="w-full pl-10 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Email Address
                </label>
                <div className="relative">
                  <Mail className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type="email"
                    placeholder="athlete@example.com"
                    value={formData.email}
                    onChange={(e) => setFormData({ ...formData, email: e.target.value })}
                    className="w-full pl-10 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                  />
                </div>
              </div>

              <div className="md:col-span-2">
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Aadhaar / National ID / Passport (Optional)
                </label>
                <input
                  type="text"
                  placeholder="e.g. 1234 5678 9012"
                  value={formData.aadhaarNumber}
                  onChange={(e) => setFormData({ ...formData, aadhaarNumber: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>
            </div>
          </section>

          {/* SECTION 2: Sporting & Visit Profile */}
          <section className="space-y-6">
            <div className="flex items-center gap-2 border-b border-slate-100 pb-3">
              <span className="bg-blue-600 text-white px-3 py-1 rounded-lg text-3xs font-black uppercase tracking-wider">
                Section 2
              </span>
              <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                <Activity className="w-4 h-4 text-blue-600" /> Sport, Activity &amp; Visit Purpose
              </h2>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Sport / Discipline
                </label>
                <select
                  value={formData.sport_type}
                  onChange={(e) => setFormData({ ...formData, sport_type: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                >
                  {[
                    'Athletics (Track & Field)', 'Badminton', 'Basketball', 'Boxing', 'Cricket', 
                    'Football (Soccer)', 'Golf', 'Gymnastics', 'Hockey', 'Kabaddi', 
                    'Rowing', 'Rugby', 'Shooting', 'Squash', 'Swimming', 'Table Tennis', 
                    'Tennis', 'Volleyball', 'Weightlifting', 'Wrestling', 'General Fitness', 'Other'
                  ].map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Level of Play
                </label>
                <select
                  value={formData.level}
                  onChange={(e) => setFormData({ ...formData, level: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                >
                  <option value="International">International</option>
                  <option value="National">National</option>
                  <option value="State">State</option>
                  <option value="District">District</option>
                  <option value="Institutional (School/College/Club)">Institutional (School/College/Club)</option>
                  <option value="Recreational / Fitness">Recreational / Fitness</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Dominant Side
                </label>
                <select
                  value={formData.dominantSide}
                  onChange={(e) => setFormData({ ...formData, dominantSide: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                >
                  <option value="Right">Right</option>
                  <option value="Left">Left</option>
                  <option value="Ambidextrous">Ambidextrous</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Referred By / Organization
                </label>
                <select
                  value={formData.referredBy}
                  onChange={(e) => setFormData({ ...formData, referredBy: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                >
                  <option value="Self / Walk-in">Self / Walk-in</option>
                  <option value="DYES">DYES (Department of Youth Empowerment and Sports)</option>
                  <option value="GETHNAA">GETHNAA</option>
                  <option value="Sports Authority of India">Sports Authority of India (SAI)</option>
                  <option value="College / University">College / University</option>
                  <option value="Coach / Academy">Coach / Academy</option>
                  <option value="Corporate / Company">Corporate / Company</option>
                  <option value="Other">Other</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Preferred Consultation Slot
                </label>
                <select
                  value={formData.preferred_time_slot}
                  onChange={(e) => setFormData({ ...formData, preferred_time_slot: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                >
                  <option value="9:00 AM - 10:00 AM">9:00 AM - 10:00 AM</option>
                  <option value="10:00 AM - 11:00 AM">10:00 AM - 11:00 AM</option>
                  <option value="11:00 AM - 12:00 PM">11:00 AM - 12:00 PM</option>
                  <option value="12:00 PM - 1:00 PM">12:00 PM - 1:00 PM</option>
                  <option value="2:00 PM - 3:00 PM">2:00 PM - 3:00 PM</option>
                  <option value="3:00 PM - 4:00 PM">3:00 PM - 4:00 PM</option>
                  <option value="4:00 PM - 5:00 PM">4:00 PM - 5:00 PM</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  College / Institution Name (If applicable)
                </label>
                <input
                  type="text"
                  placeholder="e.g. Christ University / Sports Academy"
                  value={formData.college}
                  onChange={(e) => setFormData({ ...formData, college: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>

              <div className="md:col-span-2">
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Purpose of Visit / Primary Health or Performance Goal
                </label>
                <textarea
                  rows={2}
                  placeholder="Describe reason for consultation (e.g. knee injury rehab, VO2 max test, nutrition plan, biomechanics screen)..."
                  value={formData.visit_purpose}
                  onChange={(e) => setFormData({ ...formData, visit_purpose: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>
            </div>
          </section>

          {/* SECTION 3: Residential Address */}
          <section className="space-y-6">
            <div className="flex items-center gap-2 border-b border-slate-100 pb-3">
              <span className="bg-blue-600 text-white px-3 py-1 rounded-lg text-3xs font-black uppercase tracking-wider">
                Section 3
              </span>
              <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                <MapPin className="w-4 h-4 text-blue-600" /> Residential Address
              </h2>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
              <div className="md:col-span-3">
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Street Address
                </label>
                <input
                  type="text"
                  placeholder="Flat / House No, Street, Area"
                  value={formData.address}
                  onChange={(e) => setFormData({ ...formData, address: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  City
                </label>
                <input
                  type="text"
                  value={formData.city}
                  onChange={(e) => setFormData({ ...formData, city: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  State
                </label>
                <input
                  type="text"
                  value={formData.state}
                  onChange={(e) => setFormData({ ...formData, state: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Postal Code
                </label>
                <input
                  type="text"
                  placeholder="560001"
                  value={formData.postalCode}
                  onChange={(e) => setFormData({ ...formData, postalCode: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>
            </div>
          </section>

          {/* SECTION 4: Emergency Contacts */}
          <section className="space-y-6">
            <div className="flex items-center gap-2 border-b border-slate-100 pb-3">
              <span className="bg-blue-600 text-white px-3 py-1 rounded-lg text-3xs font-black uppercase tracking-wider">
                Section 4
              </span>
              <h2 className="text-base font-black text-slate-900 flex items-center gap-2">
                <Heart className="w-4 h-4 text-blue-600" /> Emergency Contact
              </h2>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Emergency Contact Name
                </label>
                <input
                  type="text"
                  placeholder="e.g. Ramesh Sharma"
                  value={formData.emergency_contact_name}
                  onChange={(e) => setFormData({ ...formData, emergency_contact_name: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Relationship
                </label>
                <select
                  value={formData.emergency_contact_relation}
                  onChange={(e) => setFormData({ ...formData, emergency_contact_relation: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                >
                  <option value="Parent">Parent</option>
                  <option value="Spouse">Spouse</option>
                  <option value="Guardian">Guardian</option>
                  <option value="Sibling">Sibling</option>
                  <option value="Coach / Trainer">Coach / Trainer</option>
                  <option value="Friend">Friend</option>
                </select>
              </div>

              <div>
                <label className="block text-xs font-black text-slate-700 uppercase tracking-wider mb-2">
                  Emergency Contact Phone
                </label>
                <input
                  type="tel"
                  placeholder="+91 91234 56789"
                  value={formData.emergency_contact_phone}
                  onChange={(e) => setFormData({ ...formData, emergency_contact_phone: e.target.value })}
                  className="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-semibold text-slate-800 placeholder-slate-400 focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 outline-none transition"
                />
              </div>
            </div>
          </section>

          {/* Submission Bar */}
          <div className="pt-6 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div className="text-2xs text-slate-500 font-medium">
              By submitting, your registration details are securely dispatched to the Centre for Sports Science registry.
            </div>

            <button
              type="submit"
              disabled={isSubmitting}
              className={`w-full sm:w-auto px-8 py-4 bg-gradient-to-r from-blue-600 to-indigo-600 hover:to-indigo-500 text-white rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl shadow-blue-500/20 transition-all flex items-center justify-center gap-2 group ${
                isSubmitting ? 'opacity-70 cursor-not-allowed' : 'active:scale-95'
              }`}
            >
              {isSubmitting ? (
                <>
                  <div className="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin" />
                  <span>Submitting...</span>
                </>
              ) : (
                <>
                  <Send className="w-4 h-4 group-hover:translate-x-0.5 transition-transform" />
                  <span>Submit Registration</span>
                </>
              )}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
