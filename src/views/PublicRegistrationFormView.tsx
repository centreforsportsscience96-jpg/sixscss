import React, { useState, useEffect, useMemo, useRef } from 'react';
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
  ArrowRight,
  Send, 
  Copy, 
  Check, 
  Share2, 
  Sparkles, 
  ShieldCheck, 
  Award, 
  FileText,
  Clock,
  Heart,
  GraduationCap,
  CreditCard,
  Upload,
  AlertCircle,
  Search,
  ChevronDown,
  X
} from 'lucide-react';
import { BrandLogo } from '../components/BrandLogo';
import { WORLD_SPORTS, getRolesForSport } from '../lib/worldSports';
import { lookupPostalCode } from '../lib/postalLookup';
import { ALL_COUNTRY_CODES } from '../lib/countryCodes';
import {
  LEVEL_OF_PLAY_OPTIONS,
  loadRegistrationFieldOverrides,
  overrideLabel,
  overrideOptions,
  type RegistrationFieldOverrides,
} from '../lib/registrationFieldConfig';

interface PublicRegistrationFormProps {
  isStandalone?: boolean;
  onClose?: () => void;
  onSuccess?: (record: any) => void;
}

type RegistrationCategory = 'athlete' | 'intern' | 'visitor' | 'special_athlete';

const MAX_INTERN_PHOTO_BYTES = 50 * 1024; // 50 KB strict upload limit

/** Legacy batch link: ?batch=MM/YY (also accepted inside the hash, e.g. #register?batch=MM/YY). */
function batchSlugFromUrl(): string {
  if (typeof window === 'undefined') return '';
  const fromSearch = new URLSearchParams(window.location.search).get('batch');
  const hashQuery = window.location.hash.includes('?') ? window.location.hash.slice(window.location.hash.indexOf('?') + 1) : '';
  const v = (fromSearch || new URLSearchParams(hashQuery).get('batch') || '').trim();
  return /^\d{2}\/\d{2}$/.test(v) ? v : '';
}

type CollegeOption = { name: string; coordName: string; coordPhone: string; coordEmail: string };

// Fallback list (legacy get_colleges.php seed) used only until /api/intern/colleges answers.
const SEEDED_COLLEGES: CollegeOption[] = [
  { name: 'Hosmat College of Physiotherapy', coordName: 'Annie', coordPhone: '8660781904', coordEmail: 'hhei.bng@gmail.com' },
  { name: 'The Oxford College of Physiotherapy', coordName: 'Janani Radhakrishnan', coordPhone: '8825934550', coordEmail: 'jananiradhakrishnan11@gmail.com' },
  { name: 'Acharya Institute', coordName: 'Dr. Meghana (PT)', coordPhone: '8617449290', coordEmail: '' },
  { name: 'Sanjay Gandhi Institute', coordName: '', coordPhone: '', coordEmail: '' },
  { name: 'R V College of Physiotherapy', coordName: '', coordPhone: '', coordEmail: '' },
  { name: 'Hillside College of Physiotherapy', coordName: '', coordPhone: '', coordEmail: '' },
  { name: 'Alvas College of Physiotherapy', coordName: '', coordPhone: '', coordEmail: '' },
  { name: 'Krupanidha College of Physiotherapy', coordName: '', coordPhone: '', coordEmail: '' },
  { name: 'Manjunatha College of Physiotherapy', coordName: '', coordPhone: '', coordEmail: '' },
  { name: 'Tripura Institute of Paramedical science', coordName: '', coordPhone: '', coordEmail: '' },
  { name: 'Columbia College', coordName: '', coordPhone: '', coordEmail: '' },
  { name: 'Other', coordName: '', coordPhone: '', coordEmail: '' }
];

export const PublicRegistrationFormView: React.FC<PublicRegistrationFormProps> = ({ 
  isStandalone = false,
  onClose, 
  onSuccess 
}) => {
  // Current Step (1 = Category & Purpose, 2 = Details, 3 = Review Preview, 4 = Success)
  const [currentStep, setCurrentStep] = useState<1 | 2 | 3 | 4>(1);
  const [assignedUid, setAssignedUid] = useState('');
  const [submitResult, setSubmitResult] = useState<{ username?: string; password?: string; batchCode?: string; mailSent: boolean; mailAttempted: boolean } | null>(null);
  const [colleges, setColleges] = useState<CollegeOption[]>(SEEDED_COLLEGES);
  const batchSlug = useMemo(batchSlugFromUrl, []);
  const [copiedLink, setCopiedLink] = useState(false);
  const [copiedUid, setCopiedUid] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [formError, setFormError] = useState('');
  const [sportDropdownOpen, setSportDropdownOpen] = useState(false);
  const [sportSearchQuery, setSportSearchQuery] = useState('');
  const sportDropdownRef = useRef<HTMLDivElement | null>(null);
  const [countryDropdownOpen, setCountryDropdownOpen] = useState(false);
  const [countrySearchQuery, setCountrySearchQuery] = useState('');
  const countryDropdownRef = useRef<HTMLDivElement | null>(null);
  const [postalLookupStatus, setPostalLookupStatus] = useState<'idle' | 'loading' | 'found' | 'not_found'>('idle');
  const [postalLookupNote, setPostalLookupNote] = useState('');
  const [internPhotoError, setInternPhotoError] = useState('');
  const [internPhotoSizeBytes, setInternPhotoSizeBytes] = useState<number | null>(null);
  const internPhotoInputRef = useRef<HTMLInputElement | null>(null);

  // IT-calibrated field labels/options (legacy api_get_registration_config.php)
  const [fieldConfig, setFieldConfig] = useState<RegistrationFieldOverrides>({});
  // Internship colleges managed by the coordinator (legacy get_colleges.php).
  useEffect(() => {
    let active = true;
    fetch('/api/intern/colleges')
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        if (!active || !Array.isArray(data?.colleges) || !data.colleges.length) return;
        setColleges([
          ...data.colleges.map((c: any) => ({ name: c.college_name, coordName: c.coordinator_name || '', coordPhone: c.coordinator_phone || '', coordEmail: c.coordinator_email || '' })),
          { name: 'Other', coordName: '', coordPhone: '', coordEmail: '' },
        ]);
      })
      .catch(() => { /* keep the fallback list */ });
    return () => { active = false; };
  }, []);
  useEffect(() => {
    let active = true;
    loadRegistrationFieldOverrides()
      .then((cfg) => { if (active) setFieldConfig(cfg); })
      .catch(() => { /* keep built-in labels/options */ });
    return () => { active = false; };
  }, []);

  // Form State
  const [formData, setFormData] = useState({
    category: (batchSlugFromUrl() ? 'intern' : 'athlete') as RegistrationCategory,
    purpose: 'Physiotherapy',
    otherPurpose: '',
    
    // Basic Details
    fullName: '',
    dob: '',
    gender: 'Male',
    blood_group: 'O+',
    phoneCountryIso: 'IN',
    phoneCountryCode: '+91',
    phone: '',
    email: '',
    aadhaarNumber: '',
    passportNumber: '',
    address: '',
    postalCode: '',
    state: 'Karnataka',
    city: 'Bengaluru',

    // Athlete / Special Athlete Specific
    referredBy: 'Self / Walk-in',
    disabilityDetails: '',
    coachName: '',
    coachPhone: '',
    coachEmail: '',
    sportType: 'Cricket',
    otherSport: '',
    currentRole: 'Batsman',
    strongArea1: '',
    strongArea2: '',
    strongArea3: '',
    level: 'National',
    dominantSide: 'Right',
    howKnowCss: '',

    // Preferred visit date & time slot
    preferred_date: new Date().toISOString().split('T')[0],
    preferred_time_slot: '10:00 AM - 11:00 AM',

    // Intern Specific Academic Details
    college: 'Hosmat College of Physiotherapy',
    otherCollege: '',
    courseType: 'Bachelors degree (BPT)',
    specialization: '',
    degreeYear: '3rd Year',
    degreeCompletionDate: '',
    coordinatorName: 'Annie',
    coordinatorPhone: '8660781904',
    coordinatorEmail: 'hhei.bng@gmail.com',
    paymentMode: 'Cash',
    utrNo: '',
    intern_photo_name: '',
    intern_photo_data: '',
    noc_brought: true,
    reason_for_internship: ''
  });

  // Calculate age in real time
  const calculatedAge = useMemo(() => {
    if (!formData.dob) return '—';
    const birth = new Date(formData.dob);
    const today = new Date();
    let age = today.getFullYear() - birth.getFullYear();
    const m = today.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) {
      age--;
    }
    return age >= 0 ? `${age} years` : '—';
  }, [formData.dob]);

  // Roles available for currently chosen sport
  const availableRoles = useMemo(() => {
    if (!formData.sportType) return [];
    return getRolesForSport(formData.sportType);
  }, [formData.sportType]);

  const filteredSports = useMemo(() => {
    const q = sportSearchQuery.trim().toLowerCase();
    if (!q) return WORLD_SPORTS;
    const matches = WORLD_SPORTS.filter((sp) => sp.toLowerCase().includes(q));
    if (!matches.includes('Other')) matches.push('Other');
    return matches;
  }, [sportSearchQuery]);

  const filteredCountryCodes = useMemo(() => {
    const q = countrySearchQuery.trim().toLowerCase();
    if (!q) return ALL_COUNTRY_CODES;
    const strippedQ = q.replace(/^\+/, '');
    return ALL_COUNTRY_CODES.filter((c) => {
      const codeNorm = c.dialCode.toLowerCase();
      return (
        c.name.toLowerCase().includes(q) ||
        c.iso.toLowerCase().includes(q) ||
        codeNorm.includes(q) ||
        codeNorm.replace(/[^0-9]/g, '').includes(strippedQ)
      );
    });
  }, [countrySearchQuery]);

  useEffect(() => {
    if (!sportDropdownOpen && !countryDropdownOpen) return;
    const handleClickOutside = (event: MouseEvent) => {
      if (sportDropdownOpen && sportDropdownRef.current && !sportDropdownRef.current.contains(event.target as Node)) {
        setSportDropdownOpen(false);
      }
      if (countryDropdownOpen && countryDropdownRef.current && !countryDropdownRef.current.contains(event.target as Node)) {
        setCountryDropdownOpen(false);
      }
    };
    const handleEscape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setSportDropdownOpen(false);
        setCountryDropdownOpen(false);
      }
    };
    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('keydown', handleEscape);
    };
  }, [sportDropdownOpen, countryDropdownOpen]);

  useEffect(() => {
    const cleanPin = formData.postalCode.replace(/[^0-9]/g, '');
    if (cleanPin.length !== 6) {
      setPostalLookupStatus('idle');
      setPostalLookupNote('');
      return;
    }

    const controller = new AbortController();
    setPostalLookupStatus('loading');
    setPostalLookupNote('Looking up city & state...');

    lookupPostalCode(cleanPin, controller.signal)
      .then((res) => {
        if (controller.signal.aborted) return;
        if (res.success && (res.city || res.state)) {
          setFormData((prev) => ({
            ...prev,
            city: res.city || prev.city,
            state: res.state || prev.state,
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
  }, [formData.postalCode]);

  // Auto-fill coordinator when college changes
  const handleCollegeChange = (colName: string) => {
    const found = colleges.find(c => c.name === colName);
    setFormData(prev => ({
      ...prev,
      college: colName,
      coordinatorName: found?.coordName || '',
      coordinatorPhone: found?.coordPhone || '',
      coordinatorEmail: found?.coordEmail || ''
    }));
  };

  const handleInternPhotoChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    setInternPhotoError('');
    if (!file) {
      return;
    }

    // Legacy submit_data.php accepted JPG / PNG only; the server re-checks the file signature.
    const isSupportedImage = ['image/jpeg', 'image/png'].includes(file.type) || /\.(jpe?g|png)$/i.test(file.name);
    if (!isSupportedImage) {
      setInternPhotoError('Please upload a JPG or PNG image.');
      e.target.value = '';
      return;
    }

    if (file.size > MAX_INTERN_PHOTO_BYTES) {
      const fileSizeKb = (file.size / 1024).toFixed(1);
      setInternPhotoError(
        `Selected file (${fileSizeKb} KB) exceeds the 50 KB limit. Please upload a passport-size photograph up to 50 KB.`
      );
      e.target.value = '';
      return;
    }

    const reader = new FileReader();
    reader.onload = () => {
      const result = typeof reader.result === 'string' ? reader.result : '';
      setFormData((prev) => ({
        ...prev,
        intern_photo_name: file.name,
        intern_photo_data: result,
      }));
      setInternPhotoSizeBytes(file.size);
      setInternPhotoError('');
    };
    reader.onerror = () => {
      setInternPhotoError('Could not read the selected image file. Please try another file.');
      e.target.value = '';
    };
    reader.readAsDataURL(file);
  };

  const handleRemoveInternPhoto = () => {
    setFormData((prev) => ({
      ...prev,
      intern_photo_name: '',
      intern_photo_data: '',
    }));
    setInternPhotoSizeBytes(null);
    setInternPhotoError('');
    if (internPhotoInputRef.current) {
      internPhotoInputRef.current.value = '';
    }
  };

  // Degree year options depending on course
  const availableDegreeYears = useMemo(() => {
    if (formData.courseType === 'Bachelors degree (BPT)') {
      return ['1st Year', '2nd Year', '3rd Year', '4th Year', 'Internship Phase', 'Completed'];
    }
    if (formData.courseType === 'Masters degree (MPT)' || formData.courseType === 'Master of Science') {
      return ['1st Year', '2nd Year', 'Internship Phase', 'Completed'];
    }
    return ['1st Year', '2nd Year', '3rd Year', '4th Year', 'Completed'];
  }, [formData.courseType]);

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
        handleCopyLink();
      }
    } else {
      handleCopyLink();
    }
  };

  // Step 1 Validation
  const handleProceedToStep2 = () => {
    setFormError('');
    if (formData.category !== 'intern' && !formData.purpose) {
      setFormError('Please select your purpose of visit.');
      return;
    }
    setCurrentStep(2);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  // Step 2 Validation
  const handleProceedToStep3 = () => {
    setFormError('');

    if (!formData.fullName.trim()) {
      setFormError('Please enter your Full Name.');
      return;
    }
    if (/[0-9]/.test(formData.fullName)) {
      setFormError('Full name should contain only letters and spaces (no numbers).');
      return;
    }
    if (!formData.dob) {
      setFormError('Please select your Date of Birth.');
      return;
    }
    const cleanDigits = formData.phone.replace(/[^0-9]/g, '');
    if (formData.phoneCountryCode === '+91') {
      if (!/^[0-9]{10}$/.test(cleanDigits)) {
        setFormError('Please enter a valid 10-digit phone number (numbers only).');
        return;
      }
    } else if (!/^[0-9]{6,15}$/.test(cleanDigits)) {
      setFormError('Please enter a valid phone number (6 to 15 digits).');
      return;
    }
    if (!formData.address.trim()) {
      setFormError('Please enter your residential address.');
      return;
    }

    // Intern-specific validation
    if (formData.category === 'intern') {
      const aadhaarClean = formData.aadhaarNumber.replace(/[^0-9]/g, '');
      if (aadhaarClean.length !== 12) {
        setFormError('Aadhaar number must be 12 digits.');
        return;
      }
      if (!formData.college) {
        setFormError('Please select your college/university.');
        return;
      }
      if (formData.paymentMode === 'Online payment' && !formData.utrNo.trim()) {
        setFormError('Please provide the UTR Number for your online payment.');
        return;
      }
      if (!formData.intern_photo_data) {
        setFormError('Please upload your passport-size photograph (maximum 50 KB).');
        return;
      }
      if (!formData.noc_brought) {
        setFormError('Please confirm that you have brought the NOC from your college.');
        return;
      }
      if (formData.college === 'Other' && !formData.otherCollege.trim()) {
        setFormError('Please enter your college / university name.');
        return;
      }
      if (internPhotoSizeBytes !== null && internPhotoSizeBytes > MAX_INTERN_PHOTO_BYTES) {
        setFormError('Passport-size photograph must be 50 KB or less.');
        return;
      }
    }

    setCurrentStep(3);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  // Step 3: Final Submission (legacy submit_data.php → POST /api/register; the server assigns the UID,
  // batch code, intern login and mentor, and sends the registration e-mails).
  const handleFinalSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSubmitting(true);
    setFormError('');

    const isIntern = formData.category === 'intern';
    const effectivePurposeBase = isIntern
      ? 'Internship'
      : (formData.purpose === 'Other' ? (formData.otherPurpose || 'Other') : formData.purpose);
    const effectivePurpose =
      formData.category === 'special_athlete' && formData.disabilityDetails.trim()
        ? `${effectivePurposeBase} (${formData.disabilityDetails.trim()})`
        : effectivePurposeBase;
    const effectiveSport = isIntern
      ? 'Academic Internship'
      : (formData.sportType === 'Other' ? (formData.otherSport || 'Other') : formData.sportType);
    const derivedBillingCategory = formData.referredBy === 'DYES' ? 'DYES' : formData.referredBy === 'GETHNA' ? 'GETHNA' : 'Regular';

    const payload: Record<string, any> = {
      category: formData.category,
      full_name: formData.fullName.trim(),
      dob: formData.dob || null,
      gender: formData.gender,
      phone: formData.phoneCountryCode === '+91' ? formData.phone.trim() : `${formData.phoneCountryCode} ${formData.phone.trim()}`,
      email: formData.email.trim(),
      address: formData.address,
      city: formData.city,
      state: formData.state,
      postal_code: formData.postalCode,
      blood_group: formData.blood_group,
      passport_number: formData.passportNumber.trim() || null,
      visit_purpose: effectivePurpose,
      sport_type: effectiveSport,
      billing_category: derivedBillingCategory,
      how_know_css: formData.howKnowCss || null,
    };
    if (isIntern) {
      Object.assign(payload, {
        aadhaar_number: formData.aadhaarNumber.replace(/[^0-9]/g, ''),
        college: formData.college === 'Other' ? formData.otherCollege.trim() : formData.college,
        course_type: formData.courseType || null,
        specialization: formData.specialization || null,
        degree_year: formData.degreeYear || null,
        degree_completion_date: formData.degreeCompletionDate || null,
        coord_name: formData.coordinatorName || null,
        coord_phone: formData.coordinatorPhone || null,
        coord_email: formData.coordinatorEmail || null,
        payment_mode: formData.paymentMode || null,
        utr_no: formData.utrNo || null,
        noc_brought: formData.noc_brought,
        reason_for_internship: formData.reason_for_internship || null,
        photo_base64: formData.intern_photo_data.replace(/^data:[^;]+;base64,/, ''),
        batch_slug: batchSlugFromUrl(),
      });
    } else {
      Object.assign(payload, {
        referred_by: formData.referredBy || null,
        coach_name: formData.coachName || null,
        coach_phone: formData.coachPhone || null,
        coach_email: formData.coachEmail || null,
        current_role: formData.currentRole,
        dominant_side: formData.dominantSide,
        level: formData.level || null,
        strong_area_1: formData.strongArea1 || null,
        strong_area_2: formData.strongArea2 || null,
        strong_area_3: formData.strongArea3 || null,
        preferred_date: formData.preferred_date || null,
        preferred_time_slot: formData.preferred_time_slot || null,
      });
    }

    try {
      const res = await fetch('/api/register', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const data = await res.json().catch(() => ({ success: false, message: `Server returned ${res.status}.` }));
      if (!res.ok || data.success === false) {
        setFormError(data.message || 'Registration failed. Please try again.');
        return;
      }
      setAssignedUid(data.athlete_uid || '');
      setSubmitResult({
        username: data.username,
        password: data.password,
        batchCode: data.batch_code,
        mailSent: Array.isArray(data.mail) ? data.mail.some((m: any) => m.sent) : false,
        mailAttempted: Array.isArray(data.mail) && data.mail.length > 0,
      });
      setCurrentStep(4);
      window.scrollTo({ top: 0, behavior: 'smooth' });
      if (onSuccess) onSuccess({ id: data.registration_id, athlete_uid: data.athlete_uid, category: data.category, full_name: payload.full_name });
    } catch (err: any) {
      setFormError(err?.message ? `Could not reach the server: ${err.message}` : 'Could not reach the server.');
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleReturnToPortal = () => {
    if (onClose) {
      onClose();
    } else {
      if (typeof window !== 'undefined') {
        window.location.hash = '';
        window.history.pushState('', document.title, window.location.pathname);
      }
    }
  };

  // =========================================================================
  // STEP 4: SUCCESS CONFIRMATION
  // =========================================================================
  if (currentStep === 4) {
    return (
      <div className="min-h-screen bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] flex items-center justify-center p-4">
        <div className="max-w-xl w-full bg-white rounded-3xl p-8 md:p-10 shadow-2xl border border-slate-100 text-center space-y-6 animate-in zoom-in-95 duration-200">
          <div className="w-20 h-20 bg-emerald-100 text-emerald-600 rounded-3xl mx-auto flex items-center justify-center text-3xl shadow-lg shadow-emerald-500/10">
            <CheckCircle2 className="w-10 h-10" />
          </div>

          <div className="space-y-2">
            <h2 className="text-2xl font-black text-slate-900 tracking-tight">Registration Successfully Submitted!</h2>
            <p className="text-xs text-slate-500 leading-relaxed font-medium">
              Thank you, <strong className="text-slate-800">{formData.fullName}</strong>. Your profile has been recorded in the Centre for Sports Science database.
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
              Type: <span className="font-bold text-slate-800 uppercase">{formData.category.replace('_', ' ')}</span> • Purpose: <span className="font-bold text-slate-800">{formData.category === 'intern' ? 'Internship' : formData.purpose}</span>
            </p>
          </div>

          {submitResult?.username && (
            <div className="p-4 bg-amber-50 border border-amber-200 rounded-2xl text-left space-y-1 text-xs">
              <p className="font-bold text-amber-900">Your intern login</p>
              <p className="text-amber-900">Username: <strong className="font-mono">{submitResult.username}</strong></p>
              <p className="text-amber-900">Password: <strong className="font-mono">{submitResult.password}</strong></p>
              {submitResult.batchCode && <p className="text-amber-900">Batch: <strong className="font-mono">{submitResult.batchCode}</strong></p>}
              <p className="text-2xs text-amber-800">Note these down now. Sign in with the “Intern” role.</p>
            </div>
          )}
          {submitResult?.mailAttempted && (
            <p className="text-2xs text-slate-500">
              {submitResult.mailSent ? 'A confirmation e-mail has been sent.' : 'The confirmation e-mail could not be sent; please keep a note of the details above.'}
            </p>
          )}

          {/* Instructions specific to category */}
          <div className="p-4 bg-slate-50 border border-slate-200/80 rounded-2xl text-left space-y-2 text-xs">
            <p className="font-bold text-slate-800 flex items-center gap-1.5">
              <Sparkles className="w-4 h-4 text-amber-500" /> 
              {formData.category === 'intern' ? 'Next Steps for Intern Onboarding:' : 'Next Steps upon Arrival at CSS:'}
            </p>
            {formData.category === 'intern' ? (
              <p className="text-slate-600 text-2xs leading-relaxed">
                Please report to the Academic Coordinator with your original NOC document and identity proofs. Your registration reference is <strong className="text-slate-900 font-mono">{assignedUid}</strong>.
              </p>
            ) : (
              <p className="text-slate-600 text-2xs leading-relaxed">
                Please visit the Front Desk upon arrival and quote your Registration ID <strong className="text-slate-900 font-mono">{assignedUid}</strong>. Your consultation bay and specialist will be assigned immediately.
              </p>
            )}
          </div>

          <div className="flex flex-col sm:flex-row gap-3 pt-2">
            <button
              onClick={() => {
                setCurrentStep(1);
                setFormData(prev => ({
                  ...prev,
                  fullName: '',
                  phone: '',
                  email: '',
                  address: '',
                  howKnowCss: ''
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
      {/* Top Header Controls */}
      <div className="max-w-3xl mx-auto mb-4 flex items-center justify-between gap-3 flex-wrap">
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

      {/* Main Glassmorphism Card */}
      <div className="max-w-3xl mx-auto bg-white/90 backdrop-blur-3xl rounded-[2rem] md:rounded-[2.5rem] shadow-[0_20px_50px_-15px_rgba(0,90,245,0.1)] border border-white/60 overflow-hidden transition-all duration-300">
        
        {/* Banner */}
        <div className="bg-gradient-to-r from-[#005af5] to-blue-600 p-6 md:p-10 text-white relative flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 overflow-hidden">
          <div className="absolute top-0 right-[-10%] w-[40%] h-[200%] bg-white/10 blur-[50px] rotate-[-20deg] pointer-events-none" />
          <div className="relative z-10">
            <h1 className="text-2xl md:text-3xl font-extrabold tracking-tight drop-shadow-sm flex items-center gap-2.5">
              <Building2 className="w-7 h-7" /> Registration Form
            </h1>
            <p className="mt-1 text-blue-100 font-medium text-xs md:text-sm">
              Professional registration for Athletes, Interns, and Visitors.
            </p>
          </div>
          <BrandLogo size="lg" className="relative z-10 self-start sm:self-center" />
        </div>

        {/* Step Progress Pill Indicator */}
        <div className="px-6 md:px-10 pt-6 pb-2">
          <div className="flex items-center justify-between border-b border-slate-100 pb-4">
            <div className="flex items-center gap-2">
              <span className={`w-7 h-7 rounded-full flex items-center justify-center text-xs font-black transition ${
                currentStep >= 1 ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-400'
              }`}>
                1
              </span>
              <span className={`text-xs font-bold ${currentStep === 1 ? 'text-blue-600' : 'text-slate-500'}`}>
                Type &amp; Purpose
              </span>
            </div>

            <div className="w-8 md:w-16 h-0.5 bg-slate-200" />

            <div className="flex items-center gap-2">
              <span className={`w-7 h-7 rounded-full flex items-center justify-center text-xs font-black transition ${
                currentStep >= 2 ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-400'
              }`}>
                2
              </span>
              <span className={`text-xs font-bold ${currentStep === 2 ? 'text-blue-600' : 'text-slate-500'}`}>
                Details
              </span>
            </div>

            <div className="w-8 md:w-16 h-0.5 bg-slate-200" />

            <div className="flex items-center gap-2">
              <span className={`w-7 h-7 rounded-full flex items-center justify-center text-xs font-black transition ${
                currentStep >= 3 ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-400'
              }`}>
                3
              </span>
              <span className={`text-xs font-bold ${currentStep === 3 ? 'text-blue-600' : 'text-slate-500'}`}>
                Review
              </span>
            </div>
          </div>
        </div>

        {/* Form Body */}
        <div className="p-6 md:p-10 space-y-6">

          {formError && (
            <div className="p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl text-xs font-bold flex items-center gap-2 animate-in">
              <AlertCircle className="w-4 h-4 shrink-0 text-red-600" />
              <span>{formError}</span>
            </div>
          )}

          {/* ========================================================================= */}
          {/* STEP 1: Registration Type + Purpose of Visit                              */}
          {/* ========================================================================= */}
          {currentStep === 1 && (
            <div className="space-y-6 animate-in fade-in">
              <div>
                <p className="text-center text-slate-600 text-sm leading-relaxed p-3.5 bg-blue-50/70 border border-blue-100 rounded-2xl font-medium">
                  Thank you for choosing Sports Science Engine.<br />
                  Please select your registration type to proceed with your tailored registration flow.
                </p>
              </div>

              <div>
                <h2 className="text-base font-black text-slate-900 mb-1 flex items-center gap-2">
                  <span className="flex items-center justify-center w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold">1</span>
                  Registration Type
                </h2>
                <p className="text-xs text-slate-500 mb-4 font-medium">Select the category that identifies you best:</p>

                {/* 4 Cards Grid */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                  {[
                    { id: 'athlete', label: 'Athlete', desc: 'High performance sports training', icon: '🏃' },
                    { id: 'intern', label: 'Intern', desc: 'Clinical & sports science internship', icon: '🎓' },
                    { id: 'visitor', label: 'Visitor', desc: 'General fitness & health checkup', icon: '👤' },
                    { id: 'special_athlete', label: 'Special Athlete', desc: 'Para-athletes & differently-abled athletes', icon: '♿' }
                  ].map((item) => (
                    <label
                      key={item.id}
                      onClick={() => setFormData(prev => ({ ...prev, category: item.id as RegistrationCategory }))}
                      className={`flex flex-col items-center justify-center text-center p-4 rounded-2xl border-2 cursor-pointer transition-all duration-200 ${
                        formData.category === item.id
                          ? 'border-blue-600 bg-blue-50/80 shadow-sm'
                          : 'border-slate-200 bg-white hover:border-blue-300'
                      }`}
                    >
                      <input
                        type="radio"
                        name="category"
                        value={item.id}
                        checked={formData.category === item.id}
                        onChange={() => {}}
                        className="sr-only"
                      />
                      <span className="text-2xl mb-1">{item.icon}</span>
                      <span className="text-xs font-black text-slate-900">{item.label}</span>
                      <span className="text-3xs text-slate-500 mt-0.5 line-clamp-2">{item.desc}</span>
                    </label>
                  ))}
                </div>
              </div>

              {/* Purpose of Visit: Shown for Athlete, Special Athlete, Visitor; Hidden for Intern */}
              {formData.category !== 'intern' ? (
                <div className="space-y-2 pt-2 animate-in fade-in">
                  <label className="block text-xs font-black text-slate-700 uppercase tracking-wider">
                    Purpose of Visit <span className="text-rose-500">*</span>
                  </label>
                  <select
                    value={formData.purpose}
                    onChange={(e) => setFormData({ ...formData, purpose: e.target.value })}
                    className="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                  >
                    <option value="Physiotherapy">Physiotherapy</option>
                    <option value="Nutrition">Nutrition</option>
                    <option value="Strength and Conditioning">Strength and Conditioning</option>
                    <option value="Psychology">Psychology</option>
                    <option value="Biomechanics">Biomechanics</option>
                    <option value="Consultancy Performance">Consultancy Performance</option>
                    <option value="Consultancy Injury">Consultancy Injury</option>
                    <option value="General Fitness Assessment">General Fitness Assessment</option>
                    <option value="Other">Other</option>
                  </select>

                  {formData.purpose === 'Other' && (
                    <input
                      type="text"
                      placeholder="Please specify purpose of your visit..."
                      value={formData.otherPurpose}
                      onChange={(e) => setFormData({ ...formData, otherPurpose: e.target.value })}
                      className="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-blue-500/20 mt-2"
                    />
                  )}
                </div>
              ) : (
                <div className="p-3.5 bg-blue-50/60 border border-blue-200/70 rounded-2xl text-xs text-blue-900 flex items-center gap-2">
                  <GraduationCap className="w-4 h-4 text-blue-600 shrink-0" />
                  <span>Purpose is automatically calibrated to <strong>Academic Internship</strong>. Academic particulars will be collected in the next step.</span>
                </div>
              )}

              <div className="pt-4">
                <button
                  type="button"
                  onClick={handleProceedToStep2}
                  className="w-full py-4 bg-gradient-to-r from-blue-600 to-indigo-600 hover:to-indigo-500 text-white rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl shadow-blue-500/20 transition-all flex items-center justify-center gap-2 group active:scale-95"
                >
                  <span>Continue to Details</span>
                  <ArrowRight className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
                </button>
              </div>
            </div>
          )}

          {/* ========================================================================= */}
          {/* STEP 2: Tailored Details per Category                                     */}
          {/* ========================================================================= */}
          {currentStep === 2 && (
            <div className="space-y-8 animate-in fade-in">
              
              {/* SECTION: Basic Information (Common to all) */}
              <section className="space-y-4">
                <div className="flex items-center gap-2 border-b border-slate-100 pb-2">
                  <User className="w-4 h-4 text-blue-600" />
                  <h3 className="text-sm font-black uppercase tracking-wider text-slate-900">Basic Information</h3>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">
                      Full Name <span className="text-rose-500">*</span>
                    </label>
                    <input
                      type="text"
                      required
                      placeholder="Letters and spaces only"
                      value={formData.fullName}
                      onChange={(e) => setFormData({ ...formData, fullName: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">
                      Date of Birth <span className="text-rose-500">*</span>
                    </label>
                    <input
                      type="date"
                      required
                      value={formData.dob}
                      onChange={(e) => setFormData({ ...formData, dob: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>

                  {/* Auto-calculated Age: Shown for Athlete, Special Athlete, Visitor; Hidden for Intern */}
                  {formData.category !== 'intern' && (
                    <div>
                      <label className="block text-xs font-bold text-slate-700 mb-1">Age</label>
                      <div className="px-4 py-2.5 bg-slate-100 border border-slate-200 rounded-xl text-xs font-bold text-slate-700">
                        {calculatedAge}
                      </div>
                      <p className="text-3xs text-slate-400 mt-0.5">Auto-calculated from Date of Birth</p>
                    </div>
                  )}

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">{overrideLabel(fieldConfig, 'gender', 'Gender')}</label>
                    <select
                      value={formData.gender}
                      onChange={(e) => setFormData({ ...formData, gender: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    >
                      {overrideOptions(fieldConfig, 'gender', ['Male', 'Female', 'Other', 'Prefer not to say']).map((g) => (
                        <option key={g} value={g}>{g}</option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">{overrideLabel(fieldConfig, 'blood_group', 'Blood Group')}</label>
                    <select
                      value={formData.blood_group}
                      onChange={(e) => setFormData({ ...formData, blood_group: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    >
                      {overrideOptions(fieldConfig, 'blood_group', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']).map(bg => (
                        <option key={bg} value={bg}>{bg}</option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">
                      Phone Number <span className="text-rose-500">*</span>
                    </label>
                    <div className="flex gap-2">
                      <div ref={countryDropdownRef} className="relative shrink-0">
                        <button
                          type="button"
                          onClick={() => setCountryDropdownOpen((open) => !open)}
                          aria-expanded={countryDropdownOpen}
                          aria-haspopup="listbox"
                          title="Select country calling code"
                          className="h-full px-3 py-2.5 bg-slate-100 hover:bg-slate-200/70 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 flex items-center gap-1.5 outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition"
                        >
                          <span>{formData.phoneCountryCode}</span>
                          <ChevronDown
                            className={`w-3.5 h-3.5 text-slate-500 transition-transform duration-150 ${
                              countryDropdownOpen ? 'rotate-180' : ''
                            }`}
                          />
                        </button>

                        {countryDropdownOpen && (
                          <div className="absolute left-0 top-full mt-1.5 w-72 z-50 bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                            <div className="p-2 border-b border-slate-100 bg-slate-50/70">
                              <div className="relative flex items-center">
                                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 pointer-events-none" />
                                <input
                                  type="text"
                                  autoFocus
                                  value={countrySearchQuery}
                                  onChange={(e) => setCountrySearchQuery(e.target.value)}
                                  placeholder="Search country or code (e.g. +91, US)..."
                                  className="w-full pl-8 pr-8 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500"
                                />
                                {countrySearchQuery && (
                                  <button
                                    type="button"
                                    onClick={() => setCountrySearchQuery('')}
                                    className="absolute right-2.5 text-slate-400 hover:text-slate-600"
                                    aria-label="Clear country search"
                                  >
                                    <X className="w-3.5 h-3.5" />
                                  </button>
                                )}
                              </div>
                            </div>

                            <div role="listbox" className="max-h-60 overflow-y-auto divide-y divide-slate-100 custom-scrollbar">
                              {filteredCountryCodes.length === 0 ? (
                                <p className="p-4 text-center text-xs text-slate-500">
                                  No countries match &quot;{countrySearchQuery}&quot;.
                                </p>
                              ) : (
                                filteredCountryCodes.map((c) => {
                                  const isSelected =
                                    formData.phoneCountryIso === c.iso && formData.phoneCountryCode === c.dialCode;
                                  return (
                                    <button
                                      key={c.iso}
                                      type="button"
                                      role="option"
                                      aria-selected={isSelected}
                                      onClick={() => {
                                        setFormData((prev) => ({
                                          ...prev,
                                          phoneCountryIso: c.iso,
                                          phoneCountryCode: c.dialCode,
                                        }));
                                        setCountryDropdownOpen(false);
                                        setCountrySearchQuery('');
                                      }}
                                      className={`w-full px-3.5 py-2 text-left text-xs flex items-center justify-between gap-2 transition ${
                                        isSelected
                                          ? 'bg-blue-50 text-blue-900 font-bold'
                                          : 'hover:bg-slate-50 text-slate-800 font-medium'
                                      }`}
                                    >
                                      <span className="truncate flex items-center gap-2">
                                        <span className="text-[10px] font-mono font-bold text-slate-400 w-6 shrink-0">
                                          {c.iso}
                                        </span>
                                        <span className="truncate">{c.name}</span>
                                      </span>
                                      <span className="font-mono font-bold text-slate-600 shrink-0 flex items-center gap-1.5">
                                        {c.dialCode}
                                        {isSelected && <Check className="w-3.5 h-3.5 text-blue-600" />}
                                      </span>
                                    </button>
                                  );
                                })
                              )}
                            </div>
                          </div>
                        )}
                      </div>

                      <input
                        type="tel"
                        required
                        maxLength={formData.phoneCountryCode === '+91' ? 10 : 15}
                        placeholder={formData.phoneCountryCode === '+91' ? '10 digits only' : 'Enter phone number'}
                        value={formData.phone}
                        onChange={(e) => setFormData({ ...formData, phone: e.target.value.replace(/[^0-9]/g, '') })}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      />
                    </div>
                  </div>

                  <div className="md:col-span-2">
                    <label className="block text-xs font-bold text-slate-700 mb-1">Email Address</label>
                    <input
                      type="email"
                      placeholder="john@example.com"
                      value={formData.email}
                      onChange={(e) => setFormData({ ...formData, email: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                    <p className="text-3xs text-blue-600 font-medium mt-0.5">(All reports &amp; analytics will be sent here)</p>
                  </div>

                  {/* Aadhaar Section: Shown prominently for Interns */}
                  {formData.category === 'intern' && (
                    <div className="md:col-span-2">
                      <label className="block text-xs font-bold text-slate-700 mb-1">
                        Aadhaar Number <span className="text-rose-500">*</span>
                      </label>
                      <input
                        type="text"
                        maxLength={14}
                        placeholder="XXXX XXXX XXXX (12 digits)"
                        value={formData.aadhaarNumber}
                        onChange={(e) => {
                          const val = e.target.value.replace(/[^0-9]/g, '').slice(0, 12);
                          const formatted = val.match(/.{1,4}/g)?.join(' ') || val;
                          setFormData({ ...formData, aadhaarNumber: formatted });
                        }}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      />
                    </div>
                  )}

                  <div className="md:col-span-2">
                    <label className="block text-xs font-bold text-slate-700 mb-1">
                      Passport Number <span className="text-slate-400 font-normal">(Optional)</span>
                    </label>
                    <input
                      type="text"
                      maxLength={20}
                      placeholder="Enter passport number (if applicable)"
                      value={formData.passportNumber}
                      onChange={(e) => {
                        const cleaned = e.target.value.replace(/[^a-zA-Z0-9-\s]/g, '').toUpperCase().slice(0, 20);
                        setFormData({ ...formData, passportNumber: cleaned });
                      }}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>

                  <div className="md:col-span-2">
                    <label className="block text-xs font-bold text-slate-700 mb-1">
                      Residential Address <span className="text-rose-500">*</span>
                    </label>
                    <textarea
                      rows={2}
                      placeholder="House No, Street Name, Area"
                      value={formData.address}
                      onChange={(e) => setFormData({ ...formData, address: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">Postal Code</label>
                    <input
                      type="text"
                      inputMode="numeric"
                      maxLength={6}
                      placeholder="6 digits PIN"
                      value={formData.postalCode}
                      onChange={(e) => setFormData({ ...formData, postalCode: e.target.value.replace(/[^0-9]/g, '') })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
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

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">State</label>
                    <input
                      type="text"
                      value={formData.state}
                      onChange={(e) => setFormData({ ...formData, state: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">City</label>
                    <input
                      type="text"
                      value={formData.city}
                      onChange={(e) => setFormData({ ...formData, city: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>
                </div>
              </section>

              {/* ========================================================================= */}
              {/* CATEGORY FLOW 1 & 2: ATHLETE & SPECIAL ATHLETE DETAILS                     */}
              {/* ========================================================================= */}
              {(formData.category === 'athlete' || formData.category === 'special_athlete') && (
                <section className="space-y-4 pt-4 border-t border-slate-100">
                  <div className="flex items-center gap-2 border-b border-slate-100 pb-2">
                    <Activity className="w-4 h-4 text-blue-600" />
                    <h3 className="text-sm font-black uppercase tracking-wider text-slate-900">
                      {formData.category === 'special_athlete' ? 'Special Athlete Details' : 'Athlete Details'}
                    </h3>
                  </div>

                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="md:col-span-2">
                      <label className="block text-xs font-bold text-slate-700 mb-1">
                        Select the type of Organization / Referral
                      </label>
                      <select
                        value={formData.referredBy}
                        onChange={(e) => setFormData({ ...formData, referredBy: e.target.value })}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      >
                        <option value="Self / Walk-in">Self / Walk-in</option>
                        <option value="DYES">DYES</option>
                        <option value="GETHNA">GETHNAA</option>
                        <option value="Organization">Organization</option>
                        <option value="College">College</option>
                        <option value="Coach">Coach</option>
                        <option value="Government Employee">Government Employee</option>
                        <option value="Others">Others</option>
                      </select>
                    </div>

                    {/* Coach Details Container: Opens if Coach selected */}
                    {formData.referredBy === 'Coach' && (
                      <div className="md:col-span-2 p-4 bg-slate-50 border border-slate-200 rounded-2xl space-y-3 animate-in fade-in">
                        <p className="text-xs font-extrabold uppercase tracking-wider text-slate-800">
                          Coach / Trainer Particulars
                        </p>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                          <input
                            type="text"
                            placeholder="Coach / Trainer Name"
                            value={formData.coachName}
                            onChange={(e) => setFormData({ ...formData, coachName: e.target.value })}
                            className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                          />
                          <input
                            type="tel"
                            maxLength={10}
                            placeholder="Coach Phone (+91)"
                            value={formData.coachPhone}
                            onChange={(e) => setFormData({ ...formData, coachPhone: e.target.value.replace(/[^0-9]/g, '') })}
                            className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                          />
                          <input
                            type="email"
                            placeholder="Coach Email"
                            value={formData.coachEmail}
                            onChange={(e) => setFormData({ ...formData, coachEmail: e.target.value })}
                            className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                          />
                        </div>
                      </div>
                    )}

                    {formData.category === 'special_athlete' && (
                      <div className="md:col-span-2">
                        <label className="block text-xs font-bold text-slate-700 mb-1">
                          Disability / Adaptive Support Category
                        </label>
                        <input
                          type="text"
                          placeholder="e.g. Mobility / Wheelchair access, Visual impairment, Hearing impairment, Limb difference"
                          value={formData.disabilityDetails}
                          onChange={(e) => setFormData({ ...formData, disabilityDetails: e.target.value })}
                          className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                        />
                      </div>
                    )}

                    {/* Type of Sport & Role */}
                    {(formData.category === 'athlete' || formData.category === 'special_athlete') && (
                      <>
                        <div ref={sportDropdownRef} className="md:col-span-2 relative">
                          <label className="block text-xs font-bold text-slate-700 mb-1">Type of Sport</label>
                          <button
                            type="button"
                            onClick={() => setSportDropdownOpen((open) => !open)}
                            aria-expanded={sportDropdownOpen}
                            aria-haspopup="listbox"
                            className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none flex items-center justify-between gap-2 text-left hover:border-slate-300 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition"
                          >
                            <span className="truncate">{formData.sportType || 'Search & select sport...'}</span>
                            <ChevronDown
                              className={`w-4 h-4 text-slate-500 shrink-0 transition-transform duration-150 ${
                                sportDropdownOpen ? 'rotate-180' : ''
                              }`}
                            />
                          </button>

                          {sportDropdownOpen && (
                            <div className="absolute left-0 right-0 mt-1.5 z-40 bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                              <div className="p-2 border-b border-slate-100 bg-slate-50/70">
                                <div className="relative flex items-center">
                                  <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 pointer-events-none" />
                                  <input
                                    type="text"
                                    autoFocus
                                    value={sportSearchQuery}
                                    onChange={(e) => setSportSearchQuery(e.target.value)}
                                    placeholder="Search sport (e.g. Athletics, Table Tennis, Swimming)..."
                                    className="w-full pl-8 pr-8 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500"
                                  />
                                  {sportSearchQuery && (
                                    <button
                                      type="button"
                                      onClick={() => setSportSearchQuery('')}
                                      className="absolute right-2.5 text-slate-400 hover:text-slate-600"
                                      aria-label="Clear sport search"
                                    >
                                      <X className="w-3.5 h-3.5" />
                                    </button>
                                  )}
                                </div>
                              </div>

                              <div role="listbox" className="max-h-56 overflow-y-auto divide-y divide-slate-100 custom-scrollbar">
                                {filteredSports.map((sp) => {
                                  const isSelected = formData.sportType === sp;
                                  return (
                                    <button
                                      key={sp}
                                      type="button"
                                      role="option"
                                      aria-selected={isSelected}
                                      onClick={() => {
                                        const roles = getRolesForSport(sp);
                                        setFormData({
                                          ...formData,
                                          sportType: sp,
                                          currentRole: roles[0] || 'Athlete'
                                        });
                                        setSportDropdownOpen(false);
                                        setSportSearchQuery('');
                                      }}
                                      className={`w-full px-3.5 py-2.5 text-left text-xs font-semibold flex items-center justify-between gap-2 transition ${
                                        isSelected
                                          ? 'bg-blue-50 text-blue-900'
                                          : 'hover:bg-slate-50 text-slate-800'
                                      }`}
                                    >
                                      <span className="truncate">{sp}</span>
                                      {isSelected && <Check className="w-4 h-4 text-blue-600 shrink-0" />}
                                    </button>
                                  );
                                })}
                              </div>
                            </div>
                          )}

                          {formData.sportType === 'Other' && (
                            <input
                              type="text"
                              placeholder="Specify your sport name"
                              value={formData.otherSport}
                              onChange={(e) => setFormData({ ...formData, otherSport: e.target.value })}
                              className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none mt-2"
                            />
                          )}
                        </div>

                        <div className="md:col-span-2">
                          <label className="block text-xs font-bold text-slate-700 mb-1">
                            Current Role / Position / Discipline
                          </label>
                          <select
                            value={formData.currentRole}
                            onChange={(e) => setFormData({ ...formData, currentRole: e.target.value })}
                            className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                          >
                            {availableRoles.map(r => (
                              <option key={r} value={r}>{r}</option>
                            ))}
                          </select>
                        </div>
                      </>
                    )}

                    {/* 3 Strong Areas */}
                    <div className="md:col-span-2 p-4 bg-slate-50 border border-slate-200 rounded-2xl space-y-2">
                      <p className="text-xs font-bold text-slate-800">
                        Enter the 3 best areas in which you think you are strong:
                      </p>
                      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <input
                          type="text"
                          placeholder="e.g. Speed / Agility"
                          value={formData.strongArea1}
                          onChange={(e) => setFormData({ ...formData, strongArea1: e.target.value })}
                          className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                        />
                        <input
                          type="text"
                          placeholder="e.g. Endurance / Power"
                          value={formData.strongArea2}
                          onChange={(e) => setFormData({ ...formData, strongArea2: e.target.value })}
                          className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                        />
                        <input
                          type="text"
                          placeholder="e.g. Technique / Recovery"
                          value={formData.strongArea3}
                          onChange={(e) => setFormData({ ...formData, strongArea3: e.target.value })}
                          className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                        />
                      </div>
                    </div>

                    <div>
                      <label className="block text-xs font-bold text-slate-700 mb-1">Level of Play</label>
                      <select
                        value={formData.level}
                        onChange={(e) => setFormData({ ...formData, level: e.target.value })}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      >
                        {LEVEL_OF_PLAY_OPTIONS.map((lvl) => (
                          <option key={lvl} value={lvl}>{lvl}</option>
                        ))}
                      </select>
                    </div>

                    <div>
                      <label className="block text-xs font-bold text-slate-700 mb-1">{overrideLabel(fieldConfig, 'dominantSide', 'Dominant Side')}</label>
                      <select
                        value={formData.dominantSide}
                        onChange={(e) => setFormData({ ...formData, dominantSide: e.target.value })}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      >
                        {overrideOptions(fieldConfig, 'dominantSide', ['Right', 'Left', 'Ambidextrous/Both']).map((side) => (
                          <option key={side} value={side}>{side}</option>
                        ))}
                      </select>
                    </div>

                    <div className="md:col-span-2">
                      <label className="block text-xs font-bold text-slate-700 mb-1">How did you come to know about CSS?</label>
                      <input
                        type="text"
                        placeholder="e.g. Referral, Coach recommendation, Social Media, Website"
                        value={formData.howKnowCss}
                        onChange={(e) => setFormData({ ...formData, howKnowCss: e.target.value })}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      />
                    </div>
                  </div>
                </section>
              )}

              {/* ========================================================================= */}
              {/* CATEGORY FLOW 3: INTERN ACADEMIC DETAILS                                 */}
              {/* ========================================================================= */}
              {formData.category === 'intern' && (
                <section className="space-y-4 pt-4 border-t border-slate-100">
                  <div className="flex items-center gap-2 border-b border-slate-100 pb-2">
                    <GraduationCap className="w-4 h-4 text-blue-600" />
                    <h3 className="text-sm font-black uppercase tracking-wider text-slate-900">Academic &amp; Internship Details</h3>
                  </div>
                  {batchSlug && (
                    <p className="text-2xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl px-3 py-2">
                      You are registering through the internship batch link for {batchSlug}.
                    </p>
                  )}

                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="md:col-span-2">
                      <label className="block text-xs font-bold text-slate-700 mb-1">College / University</label>
                      <select
                        value={formData.college}
                        onChange={(e) => handleCollegeChange(e.target.value)}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      >
                        {colleges.map(c => (
                          <option key={c.name} value={c.name}>{c.name}</option>
                        ))}
                      </select>

                      {formData.college === 'Other' && (
                        <input
                          type="text"
                          placeholder="Enter your college / university name"
                          value={formData.otherCollege}
                          onChange={(e) => setFormData({ ...formData, otherCollege: e.target.value })}
                          className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none mt-2"
                        />
                      )}
                    </div>

                    <div>
                      <label className="block text-xs font-bold text-slate-700 mb-1">Type of Course</label>
                      <select
                        value={formData.courseType}
                        onChange={(e) => setFormData({ ...formData, courseType: e.target.value })}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      >
                        <option value="Bachelors degree (BPT)">Bachelors degree (BPT)</option>
                        <option value="Masters degree (MPT)">Masters degree (MPT)</option>
                        <option value="Master of Science">Master of Science</option>
                      </select>
                    </div>

                    <div>
                      <label className="block text-xs font-bold text-slate-700 mb-1">Degree Year</label>
                      <select
                        value={formData.degreeYear}
                        onChange={(e) => setFormData({ ...formData, degreeYear: e.target.value })}
                        className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                      >
                        {availableDegreeYears.map(yr => (
                          <option key={yr} value={yr}>{yr}</option>
                        ))}
                      </select>
                    </div>

                    {/* Specialization if Masters */}
                    {(formData.courseType === 'Masters degree (MPT)' || formData.courseType === 'Master of Science') && (
                      <div className="md:col-span-2">
                        <label className="block text-xs font-bold text-slate-700 mb-1">Specialization</label>
                        <input
                          type="text"
                          placeholder="e.g. Sports Physiotherapy, Musculoskeletal, Neuro, Cardio"
                          value={formData.specialization}
                          onChange={(e) => setFormData({ ...formData, specialization: e.target.value })}
                          className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                        />
                      </div>
                    )}

                    {formData.degreeYear === 'Completed' && (
                      <div className="md:col-span-2">
                        <label className="block text-xs font-bold text-slate-700 mb-1">Degree Completion Date</label>
                        <input
                          type="date"
                          value={formData.degreeCompletionDate}
                          onChange={(e) => setFormData({ ...formData, degreeCompletionDate: e.target.value })}
                          className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                        />
                      </div>
                    )}
                  </div>

                  {/* Internship Coordinator Details Container */}
                  <div className="pt-2">
                    <p className="text-3xs uppercase tracking-widest font-black text-slate-500 mb-2">
                      Internship Coordinator Details
                    </p>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 bg-slate-50 border border-slate-200 rounded-2xl">
                      <input
                        type="text"
                        placeholder="Coordinator Name"
                        value={formData.coordinatorName}
                        onChange={(e) => setFormData({ ...formData, coordinatorName: e.target.value })}
                        className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                      />
                      <input
                        type="tel"
                        maxLength={10}
                        placeholder="Phone (+91)"
                        value={formData.coordinatorPhone}
                        onChange={(e) => setFormData({ ...formData, coordinatorPhone: e.target.value.replace(/[^0-9]/g, '') })}
                        className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                      />
                      <input
                        type="email"
                        placeholder="Email"
                        value={formData.coordinatorEmail}
                        onChange={(e) => setFormData({ ...formData, coordinatorEmail: e.target.value })}
                        className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                      />
                    </div>
                  </div>

                  {/* Mode of Payment & UTR */}
                  <div className="pt-2 space-y-3">
                    <p className="text-3xs uppercase tracking-widest font-black text-slate-500">
                      Mode of Payment
                    </p>
                    <div className="grid grid-cols-2 gap-3">
                      {(['Cash', 'Online payment'] as const).map(mode => (
                        <label
                          key={mode}
                          onClick={() => setFormData({ ...formData, paymentMode: mode })}
                          className={`flex items-center gap-2 p-3 rounded-xl border cursor-pointer transition ${
                            formData.paymentMode === mode
                              ? 'border-blue-600 bg-blue-50/80 font-bold text-blue-900'
                              : 'border-slate-200 bg-white text-slate-700'
                          }`}
                        >
                          <input
                            type="radio"
                            name="paymentMode"
                            value={mode}
                            checked={formData.paymentMode === mode}
                            onChange={() => {}}
                            className="sr-only"
                          />
                          <CreditCard className="w-4 h-4 text-blue-600" />
                          <span className="text-xs">{mode}</span>
                        </label>
                      ))}
                    </div>

                    {formData.paymentMode === 'Online payment' && (
                      <div className="p-4 bg-slate-50 border border-slate-200 rounded-2xl animate-in fade-in">
                        <label className="block text-xs font-bold text-slate-700 mb-1">
                          UTR Number <span className="text-rose-500">*</span>
                        </label>
                        <input
                          type="text"
                          placeholder="Enter banking UTR reference number"
                          value={formData.utrNo}
                          onChange={(e) => setFormData({ ...formData, utrNo: e.target.value })}
                          className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none"
                        />
                      </div>
                    )}
                  </div>

                  {/* Document & NOC Checkbox */}
                  <div className="pt-2 space-y-3">
                    <p className="text-3xs uppercase tracking-widest font-black text-slate-500">
                      Document Verification
                    </p>

                    {/* Passport Size Photograph Upload (Max 50 KB) */}
                    <div className="p-4 bg-slate-50 border border-slate-200 rounded-2xl space-y-3">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                          <label className="block text-xs font-bold text-slate-800">
                            Passport Size Photograph <span className="text-rose-500">*</span>
                          </label>
                          <p className="text-3xs text-slate-500 font-medium">
                            Upload a recent passport-size photo (JPG or PNG &bull; Max size: 50 KB)
                          </p>
                        </div>
                        <span className="text-3xs font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-200">
                          Max 50 KB
                        </span>
                      </div>

                      <input
                        ref={internPhotoInputRef}
                        type="file"
                        accept="image/jpeg,image/png,.jpg,.jpeg,.png"
                        onChange={handleInternPhotoChange}
                        className="hidden"
                        id="intern-passport-photo-upload"
                      />

                      {formData.intern_photo_data ? (
                        <div className="flex flex-col sm:flex-row sm:items-center gap-4 p-3 bg-white border border-slate-200 rounded-xl">
                          <div className="w-20 h-24 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 shrink-0 shadow-sm">
                            <img
                              src={formData.intern_photo_data}
                              alt="Intern passport size preview"
                              className="w-full h-full object-cover"
                            />
                          </div>
                          <div className="flex-1 min-w-0 space-y-1">
                            <p className="text-xs font-bold text-slate-800 truncate">
                              {formData.intern_photo_name}
                            </p>
                            {internPhotoSizeBytes !== null && (
                              <p className="text-3xs font-semibold text-emerald-700">
                                Uploaded &bull; {(internPhotoSizeBytes / 1024).toFixed(1)} KB / 50 KB
                              </p>
                            )}
                            <div className="flex items-center gap-2 pt-1">
                              <button
                                type="button"
                                onClick={() => internPhotoInputRef.current?.click()}
                                className="px-3 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 text-3xs font-bold transition"
                              >
                                Replace Photo
                              </button>
                              <button
                                type="button"
                                onClick={handleRemoveInternPhoto}
                                className="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-3xs font-bold transition"
                              >
                                Remove
                              </button>
                            </div>
                          </div>
                        </div>
                      ) : (
                        <label
                          htmlFor="intern-passport-photo-upload"
                          className="flex flex-col items-center justify-center gap-2 p-5 bg-white border-2 border-dashed border-slate-300 hover:border-blue-500 hover:bg-blue-50/30 rounded-xl cursor-pointer transition text-center"
                        >
                          <div className="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center">
                            <Upload className="w-5 h-5" />
                          </div>
                          <div>
                            <p className="text-xs font-bold text-slate-800">
                              Click to upload passport size photograph
                            </p>
                            <p className="text-3xs text-slate-500 font-medium mt-0.5">
                              Supported formats: JPG, PNG, WEBP &bull; Maximum file size: 50 KB
                            </p>
                          </div>
                        </label>
                      )}

                      {internPhotoError && (
                        <div className="flex items-start gap-2 p-2.5 bg-rose-50 border border-rose-200 rounded-xl text-rose-700 text-xs font-semibold">
                          <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                          <span>{internPhotoError}</span>
                        </div>
                      )}
                    </div>

                    <label className="flex items-start gap-2.5 p-3.5 bg-slate-50 border border-slate-200 rounded-2xl cursor-pointer">
                      <input
                        type="checkbox"
                        checked={formData.noc_brought}
                        onChange={(e) => setFormData({ ...formData, noc_brought: e.target.checked })}
                        className="mt-0.5 w-4 h-4 rounded text-blue-600 border-slate-300 focus:ring-blue-500"
                      />
                      <span className="text-xs text-slate-700 font-medium">
                        I acknowledge that I have brought the official No Objection Certificate (NOC) document along with me from my college.
                      </span>
                    </label>
                  </div>

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">
                      Reason for joining internship?
                    </label>
                    <textarea
                      rows={3}
                      placeholder="Describe your learning objectives, clinical interests, or goals..."
                      value={formData.reason_for_internship}
                      onChange={(e) => setFormData({ ...formData, reason_for_internship: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>
                </section>
              )}

              {/* ========================================================================= */}
              {/* CATEGORY FLOW 4: VISITOR DETAILS                                          */}
              {/* ========================================================================= */}
              {formData.category === 'visitor' && (
                <section className="space-y-4 pt-4 border-t border-slate-100">
                  <div className="flex items-center gap-2 border-b border-slate-100 pb-2">
                    <User className="w-4 h-4 text-blue-600" />
                    <h3 className="text-sm font-black uppercase tracking-wider text-slate-900">Visitor Details</h3>
                  </div>

                  <div>
                    <label className="block text-xs font-bold text-slate-700 mb-1">How did you come to know about CSS?</label>
                    <input
                      type="text"
                      placeholder="e.g. Referral, Doctor recommendation, Social Media, Website"
                      value={formData.howKnowCss}
                      onChange={(e) => setFormData({ ...formData, howKnowCss: e.target.value })}
                      className="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                    />
                  </div>
                </section>
              )}

              {/* ========================================================================= */}
              {/* PREFERRED DATE & TIME SLOT (Shown for Athlete, Visitor, Special Athlete)  */}
              {/* ========================================================================= */}
              {formData.category !== 'intern' && (
                <section className="space-y-4 p-5 bg-blue-50/70 border border-blue-200/80 rounded-2xl">
                  <div className="flex items-center gap-2">
                    <Clock className="w-4 h-4 text-blue-600" />
                    <h3 className="text-xs font-black uppercase tracking-wider text-blue-950">
                      Preferred Visit Date &amp; Time Slot
                    </h3>
                  </div>
                  <p className="text-3xs text-blue-800/80">
                    Select a date (Sundays are closed) and your preferred slot for clinical or biomechanical assessment.
                  </p>

                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <label className="block text-xs font-bold text-slate-700 mb-1">Preferred Date</label>
                      <input
                        type="date"
                        min={new Date().toISOString().split('T')[0]}
                        value={formData.preferred_date}
                        onChange={(e) => setFormData({ ...formData, preferred_date: e.target.value })}
                        className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-blue-500/20"
                      />
                    </div>

                    <div>
                      <label className="block text-xs font-bold text-slate-700 mb-1">Time Slot</label>
                      <select
                        value={formData.preferred_time_slot}
                        onChange={(e) => setFormData({ ...formData, preferred_time_slot: e.target.value })}
                        className="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-blue-500/20"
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
                  </div>
                </section>
              )}

              {/* Action Buttons */}
              <div className="flex gap-3 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setCurrentStep(1)}
                  className="py-3.5 px-6 border border-slate-200 text-slate-700 font-bold rounded-xl text-xs hover:bg-slate-50 transition"
                >
                  &larr; Back
                </button>
                <button
                  type="button"
                  onClick={handleProceedToStep3}
                  className="flex-1 py-3.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl text-xs shadow-md transition flex items-center justify-center gap-1.5"
                >
                  <span>Continue to Review &amp; Preview</span>
                  <ArrowRight className="w-4 h-4" />
                </button>
              </div>
            </div>
          )}

          {/* ========================================================================= */}
          {/* STEP 3: Review Preview & Submit (Exact legacy Review Card)                 */}
          {/* ========================================================================= */}
          {currentStep === 3 && (
            <div className="space-y-6 animate-in fade-in">
              <div>
                <h2 className="text-base font-black text-slate-900 mb-1 flex items-center gap-2">
                  <span className="flex items-center justify-center w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold">3</span>
                  Review &amp; Confirm
                </h2>
                <p className="text-xs text-slate-500 font-medium">Please review your submitted details. You can return to edit if needed.</p>
              </div>

              {/* Structured Summary Preview (matching register.html line 1417) */}
              <div className="bg-slate-50/80 border border-slate-200/80 rounded-2xl p-5 md:p-6 text-xs space-y-4 divide-y divide-slate-200">
                
                {/* 1. Type & Purpose */}
                <div className="space-y-2">
                  <p className="font-extrabold uppercase tracking-wider text-3xs text-blue-700">Registration Type &amp; Purpose</p>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                    <p><span className="text-slate-400">Registration Type:</span> <strong className="uppercase">{formData.category.replace('_', ' ')}</strong></p>
                    <p><span className="text-slate-400">Purpose of Visit:</span> <strong>{formData.category === 'intern' ? 'Internship' : (formData.purpose === 'Other' ? formData.otherPurpose : formData.purpose)}</strong></p>
                  </div>
                </div>

                {/* 2. Basic Info */}
                <div className="pt-3 space-y-2">
                  <p className="font-extrabold uppercase tracking-wider text-3xs text-blue-700">Basic Information</p>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                    <p><span className="text-slate-400">Full Name:</span> <strong>{formData.fullName}</strong></p>
                    <p><span className="text-slate-400">Date of Birth:</span> <strong>{formData.dob}</strong></p>
                    {formData.category !== 'intern' && (
                      <p><span className="text-slate-400">Age:</span> <strong>{calculatedAge}</strong></p>
                    )}
                    <p><span className="text-slate-400">Gender / Blood:</span> <strong>{formData.gender} ({formData.blood_group})</strong></p>
                    <p><span className="text-slate-400">Phone:</span> <strong>{formData.phoneCountryCode} {formData.phone}</strong></p>
                    <p><span className="text-slate-400">Email:</span> <strong>{formData.email || '—'}</strong></p>
                    {formData.aadhaarNumber && (
                      <p><span className="text-slate-400">Aadhaar:</span> <strong>{formData.aadhaarNumber}</strong></p>
                    )}
                    {formData.passportNumber && (
                      <p><span className="text-slate-400">Passport:</span> <strong>{formData.passportNumber}</strong></p>
                    )}
                    <p className="col-span-2"><span className="text-slate-400">Address:</span> {formData.address}, {formData.city}, {formData.state} - {formData.postalCode}</p>
                  </div>
                </div>

                {/* 3. Athlete details if athlete */}
                {(formData.category === 'athlete' || formData.category === 'special_athlete') && (
                  <div className="pt-3 space-y-2">
                    <p className="font-extrabold uppercase tracking-wider text-3xs text-blue-700">Athlete Particulars</p>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                      <p><span className="text-slate-400">Organization:</span> <strong>{formData.referredBy}</strong></p>
                      {formData.referredBy === 'Coach' && (
                        <p><span className="text-slate-400">Coach:</span> <strong>{formData.coachName} ({formData.coachPhone})</strong></p>
                      )}
                      {formData.category === 'special_athlete' && formData.disabilityDetails && (
                        <p className="sm:col-span-2">
                          <span className="text-slate-400">Disability / Adaptive Support:</span>{' '}
                          <strong>{formData.disabilityDetails}</strong>
                        </p>
                      )}
                      {(formData.category === 'athlete' || formData.category === 'special_athlete') && (
                        <>
                          <p><span className="text-slate-400">Sport:</span> <strong>{formData.sportType === 'Other' ? formData.otherSport : formData.sportType}</strong></p>
                          <p><span className="text-slate-400">Role / Position:</span> <strong>{formData.currentRole}</strong></p>
                        </>
                      )}
                      <p><span className="text-slate-400">Level of Play:</span> <strong>{formData.level}</strong></p>
                      <p><span className="text-slate-400">Dominant Side:</span> <strong>{formData.dominantSide}</strong></p>
                      <p className="col-span-2"><span className="text-slate-400">3 Strong Areas:</span> {[formData.strongArea1, formData.strongArea2, formData.strongArea3].filter(Boolean).join(', ') || '—'}</p>
                    </div>
                  </div>
                )}

                {/* 4. Academic details if intern */}
                {formData.category === 'intern' && (
                  <div className="pt-3 space-y-2">
                    <p className="font-extrabold uppercase tracking-wider text-3xs text-blue-700">Academic &amp; Internship Particulars</p>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                      <p><span className="text-slate-400">College:</span> <strong>{formData.college === 'Other' ? formData.otherCollege : formData.college}</strong></p>
                      <p><span className="text-slate-400">Course / Year:</span> <strong>{formData.courseType} ({formData.degreeYear})</strong></p>
                      {formData.specialization && (
                        <p><span className="text-slate-400">Specialization:</span> <strong>{formData.specialization}</strong></p>
                      )}
                      <p><span className="text-slate-400">Coordinator:</span> <strong>{formData.coordinatorName} ({formData.coordinatorPhone})</strong></p>
                      <p><span className="text-slate-400">Payment Mode:</span> <strong>{formData.paymentMode} {formData.utrNo ? `(UTR: ${formData.utrNo})` : ''}</strong></p>
                      <p><span className="text-slate-400">NOC:</span> <strong>Brought Along (Acknowledged)</strong></p>
                      {formData.intern_photo_data && (
                        <div className="sm:col-span-2 flex items-center gap-3 pt-1">
                          <img
                            src={formData.intern_photo_data}
                            alt="Uploaded passport size preview"
                            className="w-12 h-14 rounded-lg object-cover border border-slate-200 bg-white shrink-0"
                          />
                          <div>
                            <p className="text-3xs text-slate-400">Passport Size Photograph:</p>
                            <p className="font-bold text-slate-800">{formData.intern_photo_name}</p>
                          </div>
                        </div>
                      )}
                    </div>
                  </div>
                )}

                {/* 5. Visit Slot (for non-interns) */}
                {formData.category !== 'intern' && (
                  <div className="pt-3 space-y-2">
                    <p className="font-extrabold uppercase tracking-wider text-3xs text-blue-700">Preferred Visit Slot</p>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                      <p><span className="text-slate-400">Date:</span> <strong>{formData.preferred_date}</strong></p>
                      <p><span className="text-slate-400">Time Slot:</span> <strong>{formData.preferred_time_slot}</strong></p>
                    </div>
                  </div>
                )}
              </div>

              {/* Submit / Back Controls */}
              <div className="flex gap-3 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setCurrentStep(2)}
                  className="py-3.5 px-6 border border-slate-200 text-slate-700 font-bold rounded-xl text-xs hover:bg-slate-50 transition"
                >
                  &larr; Back to Edit
                </button>
                <button
                  type="button"
                  disabled={isSubmitting}
                  onClick={handleFinalSubmit}
                  className={`flex-1 py-4 bg-gradient-to-r from-blue-600 to-indigo-600 hover:to-indigo-500 text-white rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl shadow-blue-500/20 transition-all flex items-center justify-center gap-2 group ${
                    isSubmitting ? 'opacity-70 cursor-not-allowed' : 'active:scale-95'
                  }`}
                >
                  {isSubmitting ? (
                    <>
                      <div className="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin" />
                      <span>Submitting Registration...</span>
                    </>
                  ) : (
                    <>
                      <Send className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
                      <span>Submit Registration</span>
                    </>
                  )}
                </button>
              </div>
            </div>
          )}

        </div>
      </div>
    </div>
  );
};
