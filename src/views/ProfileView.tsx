import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import {
  User,
  Save,
  KeyRound,
  CheckCircle2,
  Building2,
  FileText,
  Phone,
  Mail,
  Calendar,
  Award,
  Briefcase,
  AlertCircle,
  Camera,
  Printer,
  ShieldCheck
} from 'lucide-react';
import { OfficialPayslipModal, OfficialPayslipData } from '../components/OfficialPayslipModal';
import { resolveStaffPayslip } from '../lib/payrollService';
import { apiLoadAppSetting, apiSaveAppSetting, apiUpdateRecord } from '../lib/db';
import { CountryCodeSelect } from '../components/CountryCodeSelect';
import {
  CountryCodeOption,
  formatPhoneWithCountryCode,
  parsePhoneWithCountryCode,
} from '../lib/countryCodes';

export const ProfileView: React.FC = () => {
  const { user, role, activeBranch, updateUser, changePassword } = useAuth();

  // Profile Form State initialized matching legacy-php/my_profile.php
  const [formData, setFormData] = useState(() => {
    const initialPhone = parsePhoneWithCountryCode(user?.phone || '+91 84318 55738');
    const initialEmergencyPhone = parsePhoneWithCountryCode('+91 98765 43210');
    return {
      full_name: user?.full_name || user?.name || 'Rahul A S',
      email: user?.email || 'rahulas0431@gmail.com',
      phone: formatPhoneWithCountryCode(initialPhone.dialCode, initialPhone.localNumber),
      phone_country_iso: initialPhone.iso,
      phone_country_code: initialPhone.dialCode,
      phone_local: initialPhone.localNumber,
      dob: '1996-05-15',
      date_of_joining: '2026-11-01',
      gender: 'Male',
      blood_group: 'O+',
      aadhaar_number: '5421 8902 3412',
      pan_number: 'ABCDE1234F',
      address: 'No. 503, 5th Floor Donata Marvel Apartment, Gokula Extension, Sundarnagar Mattikere, Bangalore 560054',
      emergency_contact_name: 'Suresh Kumar',
      emergency_contact_phone: formatPhoneWithCountryCode(
        initialEmergencyPhone.dialCode,
        initialEmergencyPhone.localNumber
      ),
      emergency_phone_country_iso: initialEmergencyPhone.iso,
      emergency_phone_country_code: initialEmergencyPhone.dialCode,
      emergency_phone_local: initialEmergencyPhone.localNumber,
      qualifications: 'BPT, MPT (Sports Biomechanics), CSCS',
      specialization: 'Sports Medicine, Musculoskeletal Rehabilitation & Return-To-Play',
      years_experience: '6 Years',
      professional_aim: 'To pioneer high-performance biomechanical diagnostics and precision rehabilitation protocols across elite Indian Olympic and multi-sport athletes.',
      photo_path: user?.avatar_url || ''
    };
  });

  const [imagePreview, setImagePreview] = useState<string | null>(user?.avatar_url || null);
  const [formMessage, setFormMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);
  const [isSaving, setIsSaving] = useState(false);

  // Password state matching legacy change_my_password.php
  const [passwordForm, setPasswordForm] = useState({
    currentPassword: '',
    newPassword: '',
    confirmPassword: ''
  });
  const [passwordMessage, setPasswordMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  // Payslip Modal State (matching legacy-php/it_payslip.php)
  const [showMyPayslip, setShowMyPayslip] = useState(false);
  const [payslipMonth] = useState('2026-11');

  // Load persisted profile from Supabase (with offline fallback) on mount
  useEffect(() => {
    let active = true;
    const profileKey = `user_profile_${user?.id || user?.email || 'default'}`;
    const storageKey = `css_${profileKey}`;

    const applyLoadedProfile = (loaded: any) => {
      setFormData((prev) => {
        const merged = { ...prev, ...loaded };
        const parsedPhone = parsePhoneWithCountryCode(
          loaded.phone ?? prev.phone,
          loaded.phone_country_iso
        );
        const parsedEmergency = parsePhoneWithCountryCode(
          loaded.emergency_contact_phone ?? prev.emergency_contact_phone,
          loaded.emergency_phone_country_iso
        );
        const phoneLocal = loaded.phone_local ?? parsedPhone.localNumber;
        const phoneCode = loaded.phone_country_code || parsedPhone.dialCode;
        const emergencyLocal = loaded.emergency_phone_local ?? parsedEmergency.localNumber;
        const emergencyCode = loaded.emergency_phone_country_code || parsedEmergency.dialCode;

        return {
          ...merged,
          phone_country_iso: loaded.phone_country_iso || parsedPhone.iso,
          phone_country_code: phoneCode,
          phone_local: phoneLocal,
          phone: formatPhoneWithCountryCode(phoneCode, phoneLocal),
          emergency_phone_country_iso: loaded.emergency_phone_country_iso || parsedEmergency.iso,
          emergency_phone_country_code: emergencyCode,
          emergency_phone_local: emergencyLocal,
          emergency_contact_phone: formatPhoneWithCountryCode(emergencyCode, emergencyLocal),
        };
      });
      if (loaded.photo_path) setImagePreview(loaded.photo_path);
    };

    const loadProfile = async () => {
      const dbRes = await apiLoadAppSetting<any>(profileKey);
      if (!active) return;
      if (dbRes.success && dbRes.found && dbRes.value) {
        applyLoadedProfile(dbRes.value);
        return;
      }
      const saved = localStorage.getItem(storageKey);
      if (saved) {
        try {
          const parsed = JSON.parse(saved);
          applyLoadedProfile(parsed);
        } catch (e) {
          console.warn('Error reading saved profile:', e);
        }
      }
    };
    void loadProfile();
    return () => { active = false; };
  }, [user]);

  // Handle Image Upload
  const handleImageChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (file) {
      if (file.size > 2 * 1024 * 1024) {
        setFormMessage({ type: 'error', text: 'Image must be under 2MB.' });
        return;
      }
      const reader = new FileReader();
      reader.onloadend = () => {
        const base64 = reader.result as string;
        setImagePreview(base64);
        setFormData(prev => ({ ...prev, photo_path: base64 }));
      };
      reader.readAsDataURL(file);
    }
  };

  const updatePhoneField = (
    target: 'primary' | 'emergency',
    country: CountryCodeOption | null,
    localValue?: string
  ) => {
    setFormData((prev) => {
      if (target === 'primary') {
        const nextIso = country ? country.iso : prev.phone_country_iso;
        const nextCode = country ? country.dialCode : prev.phone_country_code;
        const nextLocal = localValue !== undefined ? localValue : prev.phone_local;
        return {
          ...prev,
          phone_country_iso: nextIso,
          phone_country_code: nextCode,
          phone_local: nextLocal,
          phone: formatPhoneWithCountryCode(nextCode, nextLocal),
        };
      }
      const nextIso = country ? country.iso : prev.emergency_phone_country_iso;
      const nextCode = country ? country.dialCode : prev.emergency_phone_country_code;
      const nextLocal = localValue !== undefined ? localValue : prev.emergency_phone_local;
      return {
        ...prev,
        emergency_phone_country_iso: nextIso,
        emergency_phone_country_code: nextCode,
        emergency_phone_local: nextLocal,
        emergency_contact_phone: formatPhoneWithCountryCode(nextCode, nextLocal),
      };
    });
  };

  // Handle Profile Save matching legacy save_my_profile.php
  const handleSaveProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSaving(true);
    setFormMessage(null);

    const payloadToSave = {
      ...formData,
      phone: formatPhoneWithCountryCode(formData.phone_country_code, formData.phone_local),
      emergency_contact_phone: formatPhoneWithCountryCode(
        formData.emergency_phone_country_code,
        formData.emergency_phone_local
      ),
    };

    try {
      const profileKey = `user_profile_${user?.id || user?.email || 'default'}`;
      const storageKey = `css_${profileKey}`;
      localStorage.setItem(storageKey, JSON.stringify(payloadToSave));

      await apiSaveAppSetting(profileKey, payloadToSave);
      if (user?.id && /^[0-9a-f]{8}-[0-9a-f]{4}-/i.test(String(user.id))) {
        await apiUpdateRecord('profiles', user.id, {
          full_name: payloadToSave.full_name,
          phone: payloadToSave.phone,
          avatar_url: payloadToSave.photo_path,
          updated_at: new Date().toISOString()
        });
      }

      setFormMessage({ type: 'success', text: 'Profile saved to database successfully.' });
      setTimeout(() => setFormMessage(null), 4000);
    } catch (err: any) {
      setFormMessage({ type: 'error', text: err?.message || 'Failed to save profile.' });
    } finally {
      setIsSaving(false);
    }
  };

  // Handle Password Update matching legacy change_my_password.php
  const handlePasswordSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!passwordForm.currentPassword) {
      setPasswordMessage({ type: 'error', text: 'Please enter your current password.' });
      return;
    }
    if (passwordForm.newPassword.length < 6) {
      setPasswordMessage({ type: 'error', text: 'New password must be at least 6 characters long.' });
      return;
    }
    if (passwordForm.newPassword !== passwordForm.confirmPassword) {
      setPasswordMessage({ type: 'error', text: 'New password and confirmation do not match.' });
      return;
    }

    // Server verifies the current password before changing it (legacy change_my_password.php).
    const result = await changePassword(passwordForm.currentPassword, passwordForm.newPassword);
    setPasswordMessage({ type: result.success ? 'success' : 'error', text: result.message });
    if (result.success) {
      setPasswordForm({ currentPassword: '', newPassword: '', confirmPassword: '' });
      setTimeout(() => setPasswordMessage(null), 4000);
    }
  };

  // Prepare current user's official payslip voucher synced with IT payroll overrides + My Profile fields
  const myPayslipData: OfficialPayslipData = resolveStaffPayslip(
    {
      id: user?.id || formData.email || 'default',
      staff_id: `CSS-EMP-${String(user?.id || '0087').slice(0, 4).toUpperCase().padStart(4, '0')}`,
      name: formData.full_name,
      email: formData.email,
      role,
      department: user?.department_name || 'Physiotherapy & Rehabilitation',
      location: `${activeBranch.code} - ${activeBranch.name}`,
      date_of_joining: formData.date_of_joining,
      aadhaar_no: formData.aadhaar_number,
      pan_no: formData.pan_number,
      defaultBasicPay: role === 'Specialist' ? 65000 : 55000,
      defaultAllowances: 5000,
    },
    payslipMonth
  );

  const bloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

  return (
    <div className="space-y-6 max-w-4xl mx-auto">
      {/* Top Header matching legacy my_profile.php header */}
      <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-3xl p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2 flex-wrap">
            <h1 className="text-2xl font-black text-slate-800 tracking-tight leading-tight">My Profile</h1>
            <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-50 text-blue-600 border border-blue-100 flex items-center gap-1">
              🏢 {user?.department_name || 'Sports Science & Medicine'}
            </span>
            <span className="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-indigo-50 text-indigo-700 border border-indigo-100">
              Role: {role}
            </span>
          </div>
          <p className="text-xs text-slate-500 font-medium mt-1">
            Manage your account &amp; personal information (Legacy my_profile.php format)
          </p>
        </div>

        <div className="flex items-center gap-2.5 shrink-0">
          <button
            type="button"
            onClick={() => setShowMyPayslip(true)}
            className="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl font-bold text-xs shadow-sm transition flex items-center gap-1.5"
          >
            <Printer className="w-3.5 h-3.5" /> View My Payslip
          </button>
        </div>
      </div>

      {/* Notification Banner */}
      {formMessage && (
        <div className={`p-4 rounded-2xl text-xs font-bold flex items-center gap-2 animate-in fade-in duration-200 ${formMessage.type === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200'
          }`}>
          {formMessage.type === 'success' ? <CheckCircle2 className="w-4 h-4 text-emerald-600" /> : <AlertCircle className="w-4 h-4 text-red-600" />}
          {formMessage.text}
        </div>
      )}

      {/* Main Profile Form matching legacy my_profile.php */}
      <form onSubmit={handleSaveProfile} className="space-y-6">

        {/* 1. Profile Image Card */}
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
          <h2 className="text-lg font-bold text-[#0a192f] border-b border-slate-100 pb-3 mb-4">Profile Image</h2>
          <div className="flex flex-col sm:flex-row gap-6 items-start">
            <div className="shrink-0">
              {imagePreview ? (
                <img
                  src={imagePreview}
                  alt="Profile"
                  className="w-28 h-28 rounded-full object-cover border-2 border-slate-200 shadow-sm"
                />
              ) : (
                <div className="w-28 h-28 rounded-full bg-slate-100 flex items-center justify-center border-2 border-slate-200 text-slate-400 font-bold text-3xl">
                  {formData.full_name.charAt(0)}
                </div>
              )}
            </div>

            <div className="flex-1 space-y-2">
              <p className="text-[#0a192f] font-medium text-xs">Upload Profile Image</p>
              <input
                type="file"
                id="profile_photo"
                accept="image/jpeg,image/png,image/gif"
                onChange={handleImageChange}
                className="block text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-blue-600 file:text-white file:font-bold file:cursor-pointer hover:file:bg-blue-500 transition"
              />
              <p className="text-slate-400 text-[11px]">
                Recommended: Square image, max 2MB. JPG, PNG, or GIF format.
              </p>
            </div>
          </div>
        </div>

        {/* 2. Personal Information Card */}
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
          <h2 className="text-lg font-bold text-[#0a192f] border-b border-slate-100 pb-3 mb-4">Personal Information</h2>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div>
              <label htmlFor="full_name" className="block text-sm font-medium text-slate-500 mb-1">
                Full Name <span className="text-red-500">*</span>
              </label>
              <input
                type="text"
                id="full_name"
                required
                value={formData.full_name}
                onChange={(e) => setFormData({ ...formData, full_name: e.target.value })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
                placeholder="Full name"
              />
            </div>

            <div>
              <label htmlFor="email" className="block text-sm font-medium text-slate-500 mb-1">
                Email
              </label>
              <input
                type="email"
                id="email"
                readOnly
                value={formData.email}
                className="w-full px-4 py-2.5 bg-slate-100 border border-slate-200 rounded-xl text-slate-500 font-mono"
                placeholder="Email"
              />
              <p className="text-slate-400 text-[10px] mt-1">Email cannot be changed</p>
            </div>

            <div>
              <label htmlFor="phone" className="block text-sm font-medium text-slate-500 mb-1">
                Phone Number
              </label>
              <div className="flex gap-2">
                <CountryCodeSelect
                  iso={formData.phone_country_iso}
                  dialCode={formData.phone_country_code}
                  onChange={(opt) => updatePhoneField('primary', opt)}
                />
                <input
                  type="tel"
                  id="phone"
                  value={formData.phone_local}
                  onChange={(e) =>
                    updatePhoneField('primary', null, e.target.value.replace(/[^0-9\s-]/g, ''))
                  }
                  className="flex-1 min-w-0 px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
                  placeholder="84318 55738"
                />
              </div>
            </div>

            <div>
              <label htmlFor="dob" className="block text-sm font-medium text-slate-500 mb-1">
                Date of Birth
              </label>
              <input
                type="date"
                id="dob"
                value={formData.dob}
                onChange={(e) => setFormData({ ...formData, dob: e.target.value })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
              />
            </div>

            <div>
              <label htmlFor="date_of_joining" className="block text-sm font-medium text-slate-500 mb-1">
                Date of Joining
              </label>
              <input
                type="date"
                id="date_of_joining"
                value={formData.date_of_joining}
                onChange={(e) => setFormData({ ...formData, date_of_joining: e.target.value })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
              />
            </div>

            <div>
              <label htmlFor="gender" className="block text-sm font-medium text-slate-500 mb-1">
                Gender
              </label>
              <select
                id="gender"
                value={formData.gender}
                onChange={(e) => setFormData({ ...formData, gender: e.target.value })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
              >
                <option value="">Select Gender</option>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
                <option value="Other">Other</option>
              </select>
            </div>

            <div>
              <label htmlFor="aadhaar_number" className="block text-sm font-medium text-slate-500 mb-1">
                Aadhaar Number
              </label>
              <input
                type="text"
                id="aadhaar_number"
                maxLength={14}
                value={formData.aadhaar_number}
                onChange={(e) => setFormData({ ...formData, aadhaar_number: e.target.value })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none font-mono"
                placeholder="XXXX XXXX XXXX"
              />
            </div>

            <div>
              <label htmlFor="pan_number" className="block text-sm font-medium text-slate-500 mb-1">
                PAN Number
              </label>
              <input
                type="text"
                id="pan_number"
                maxLength={10}
                value={formData.pan_number}
                onChange={(e) => setFormData({ ...formData, pan_number: e.target.value.toUpperCase() })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none font-mono uppercase"
                placeholder="ABCDE1234F"
              />
            </div>
          </div>

          {/* Blood group selector pills matching legacy-php/my_profile.php */}
          <div className="mt-4">
            <label className="block text-sm font-medium text-slate-500 mb-2">Blood Group</label>
            <div className="flex flex-wrap gap-2">
              {bloodGroups.map((bg) => (
                <button
                  key={bg}
                  type="button"
                  onClick={() => setFormData({ ...formData, blood_group: bg })}
                  className={`px-4 py-2 border rounded-xl text-xs font-bold transition ${formData.blood_group === bg
                      ? 'bg-blue-600 text-white border-blue-500 shadow-xs'
                      : 'border-slate-200 text-slate-600 bg-white hover:bg-slate-50'
                    }`}
                >
                  {bg}
                </button>
              ))}
            </div>
          </div>

          <div className="mt-4">
            <label htmlFor="address" className="block text-sm font-medium text-slate-500 mb-1">
              Address
            </label>
            <textarea
              id="address"
              rows={3}
              value={formData.address}
              onChange={(e) => setFormData({ ...formData, address: e.target.value })}
              className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none resize-y text-xs"
              placeholder="Enter your full address"
            />
          </div>
        </div>

        {/* 3. Emergency Contact Card */}
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
          <h2 className="text-lg font-bold text-[#0a192f] border-b border-slate-100 pb-3 mb-4">Emergency Contact</h2>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div>
              <label htmlFor="emergency_contact_name" className="block text-sm font-medium text-slate-500 mb-1">
                Emergency Contact Name
              </label>
              <input
                type="text"
                id="emergency_contact_name"
                value={formData.emergency_contact_name}
                onChange={(e) => setFormData({ ...formData, emergency_contact_name: e.target.value })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
                placeholder="Full name"
              />
            </div>
            <div>
              <label htmlFor="emergency_contact_phone" className="block text-sm font-medium text-slate-500 mb-1">
                Emergency Contact Phone
              </label>
              <div className="flex gap-2">
                <CountryCodeSelect
                  iso={formData.emergency_phone_country_iso}
                  dialCode={formData.emergency_phone_country_code}
                  onChange={(opt) => updatePhoneField('emergency', opt)}
                />
                <input
                  type="tel"
                  id="emergency_contact_phone"
                  value={formData.emergency_phone_local}
                  onChange={(e) =>
                    updatePhoneField('emergency', null, e.target.value.replace(/[^0-9\s-]/g, ''))
                  }
                  className="flex-1 min-w-0 px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
                  placeholder="98765 43210"
                />
              </div>
            </div>
          </div>
        </div>

        {/* 4. Professional Information Card */}
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
          <h2 className="text-lg font-bold text-[#0a192f] border-b border-slate-100 pb-3 mb-4">Professional Information</h2>
          <div className="space-y-4 text-xs">
            <div className="flex flex-wrap items-center gap-2 pb-3 border-b border-slate-100">
              <span className="text-sm font-medium text-slate-500">System Role:</span>
              <span className="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-blue-50 text-blue-700 border border-blue-200">
                {role}
              </span>
              <span className="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-purple-50 text-purple-700 border border-purple-200">
                ⭐ Head of Department & Lead Specialist
              </span>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label htmlFor="qualifications" className="block text-sm font-medium text-slate-500 mb-1">
                  Qualifications
                </label>
                <input
                  type="text"
                  id="qualifications"
                  value={formData.qualifications}
                  onChange={(e) => setFormData({ ...formData, qualifications: e.target.value })}
                  className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
                  placeholder="e.g., BPT, MPT, DPT"
                />
              </div>

              <div>
                <label htmlFor="specialization" className="block text-sm font-medium text-slate-500 mb-1">
                  Specialization
                </label>
                <input
                  type="text"
                  id="specialization"
                  value={formData.specialization}
                  onChange={(e) => setFormData({ ...formData, specialization: e.target.value })}
                  className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
                  placeholder="e.g., Sports Medicine, Orthopedics"
                />
              </div>
            </div>

            <div>
              <label htmlFor="years_experience" className="block text-sm font-medium text-slate-500 mb-1">
                Years of Experience
              </label>
              <input
                type="text"
                id="years_experience"
                value={formData.years_experience}
                onChange={(e) => setFormData({ ...formData, years_experience: e.target.value })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none"
                placeholder="e.g., 5 years"
              />
            </div>

            <div>
              <label htmlFor="professional_aim" className="block text-sm font-medium text-slate-500 mb-1">
                Professional Aim
              </label>
              <textarea
                id="professional_aim"
                rows={4}
                value={formData.professional_aim}
                onChange={(e) => setFormData({ ...formData, professional_aim: e.target.value })}
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] font-medium placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] outline-none resize-y"
                placeholder="Describe your professional goals and aspirations"
              />
            </div>
          </div>
        </div>

        {/* 5. Change Password Card matching legacy change_my_password.php */}
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
          <h2 className="text-lg font-bold text-[#0a192f] border-b border-slate-100 pb-3 mb-4 flex items-center justify-between">
            <span className="flex items-center gap-2">
              <KeyRound className="w-5 h-5 text-blue-600" /> Change Password
            </span>
          </h2>

          {passwordMessage && (
            <div className={`p-3 mb-4 rounded-xl text-xs font-bold flex items-center gap-2 ${passwordMessage.type === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200'
              }`}>
              {passwordMessage.text}
            </div>
          )}

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
            <div>
              <label className="block text-sm font-medium text-slate-500 mb-1">Current Password</label>
              <input
                type="password"
                value={passwordForm.currentPassword}
                onChange={(e) => setPasswordForm({ ...passwordForm, currentPassword: e.target.value })}
                placeholder="••••••••"
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-500 mb-1">New Password</label>
              <input
                type="password"
                value={passwordForm.newPassword}
                onChange={(e) => setPasswordForm({ ...passwordForm, newPassword: e.target.value })}
                placeholder="Min 6 characters"
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-500 mb-1">Confirm New Password</label>
              <input
                type="password"
                value={passwordForm.confirmPassword}
                onChange={(e) => setPasswordForm({ ...passwordForm, confirmPassword: e.target.value })}
                placeholder="Re-enter password"
                className="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-xl text-[#0a192f] outline-none focus:ring-2 focus:ring-blue-500/20"
              />
            </div>
          </div>

          <div className="mt-4 flex justify-end">
            <button
              type="button"
              onClick={handlePasswordSubmit}
              className="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white rounded-xl text-xs font-bold transition shadow-xs"
            >
              Update Password
            </button>
          </div>
        </div>

        {/* Bottom Save Profile Button */}
        <div className="flex justify-end pt-2 pb-8">
          <button
            type="submit"
            id="btnSave"
            disabled={isSaving}
            className="w-full sm:w-auto px-8 py-3 bg-blue-600 hover:bg-blue-500 text-white font-bold rounded-xl flex items-center justify-center gap-2 transition shadow-md disabled:opacity-50"
          >
            <Save className="w-5 h-5" />
            {isSaving ? 'Saving...' : 'Save Profile'}
          </button>
        </div>
      </form>

      {/* Official Payslip Modal Popup */}
      {showMyPayslip && (
        <OfficialPayslipModal
          payslip={myPayslipData}
          onClose={() => setShowMyPayslip(false)}
        />
      )}
    </div>
  );
};
