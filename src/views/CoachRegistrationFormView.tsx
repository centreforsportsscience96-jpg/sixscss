import React, { useEffect, useMemo, useState } from 'react';
import { CheckCircle2, Loader2, X } from 'lucide-react';
import { BrandLogo } from '../components/BrandLogo';
import { lookupPostalCode } from '../lib/postalLookup';

/**
 * Public "Coach & Professional Profile Registration" (legacy coach_registration_form.php →
 * api_submit_coach_registration.php). Field set, option lists and "Other" handling match legacy.
 */

const ROLE_OPTIONS = ['Head Coach', 'Assistant Coach', 'Strength & Conditioning', 'Technical/Skills', 'Rehab Specialist', 'Other'];
const LEVEL_OPTIONS = ['Elite/Professional', 'National', 'State', 'Collegiate/University', 'Youth/Academy', 'Amateur'];
const CLUB_OPTIONS = ['ROOTS Academy', 'Other'];
const INSTITUTION_TYPES = ['DYES', 'Government', 'Private Academy', 'School/University', 'Independent/Freelance'];
const DYES_LOCATIONS = ['Bengaluru', 'Mysuru', 'Belagavi', 'Dharwad', 'Kalaburagi', 'Mangaluru', 'Other'];
const GENDERS = ['Male', 'Female', 'Other', 'Prefer not to say'];

const EMPTY = {
  firstName: '', middleName: '', lastName: '', dob: '', gender: '', otherGenderText: '', nationality: '', language: '',
  email: '', phone: '', addressLine1: '', addressLine2: '', pin: '', city: '', state: '', sport: '', experience: '',
  role: '', otherRoleText: '', level: '', certifications: '', club: '', otherClubText: '', instType: '',
  dyesLocation: '', otherDyesLocationText: '', consent: false,
};

function ageFromDob(dob: string): string {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(dob)) return '';
  const d = new Date(`${dob}T00:00:00`);
  const now = new Date();
  let age = now.getFullYear() - d.getFullYear();
  const m = now.getMonth() - d.getMonth();
  if (m < 0 || (m === 0 && now.getDate() < d.getDate())) age -= 1;
  return age >= 0 && age < 130 ? String(age) : '';
}

interface Props {
  isStandalone?: boolean;
  onClose?: () => void;
}

const inputCls =
  'w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 outline-none focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20';
const labelCls = 'block text-xs font-bold text-slate-700 mb-1';

export const CoachRegistrationFormView: React.FC<Props> = ({ isStandalone = true, onClose }) => {
  const [form, setForm] = useState(EMPTY);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');
  const [done, setDone] = useState('');
  const age = useMemo(() => ageFromDob(form.dob), [form.dob]);
  const set = (k: keyof typeof EMPTY) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) =>
    setForm((f) => ({ ...f, [k]: e.target.type === 'checkbox' ? (e.target as HTMLInputElement).checked : e.target.value }));

  useEffect(() => {
    const pin = form.pin.replace(/\D/g, '');
    if (pin.length !== 6) return;
    const ctrl = new AbortController();
    lookupPostalCode(pin, ctrl.signal)
      .then((r) => {
        if (r.success) setForm((f) => ({ ...f, city: f.city || r.city, state: f.state || r.state }));
      })
      .catch(() => {});
    return () => ctrl.abort();
  }, [form.pin]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    if (form.instType === 'DYES' && !form.dyesLocation) {
      setError('Please select the DYES location.');
      return;
    }
    setSubmitting(true);
    try {
      const res = await fetch('/api/coach-registration', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...form, age }),
      });
      const data = await res.json().catch(() => null);
      if (!res.ok || !data?.success) {
        setError(data?.message || 'Registration could not be submitted.');
      } else {
        setDone(data.message);
        setForm(EMPTY);
      }
    } catch (err: any) {
      setError(err?.message || 'Network error. Please try again.');
    } finally {
      setSubmitting(false);
    }
  };

  const shell = (children: React.ReactNode) => (
    <div className={isStandalone ? 'min-h-screen bg-slate-50 py-8 px-4' : ''}>
      <div className="max-w-3xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
        <div className="flex items-start justify-between gap-4">
          <div className="space-y-2">
            <BrandLogo size="sm" withContainer={false} />
            <h1 className="text-xl font-black text-[#0a192f]">Coach &amp; Professional Profile Registration</h1>
          </div>
          {onClose && (
            <button onClick={onClose} className="p-2 rounded-xl hover:bg-slate-100 text-slate-500" aria-label="Close">
              <X className="w-5 h-5" />
            </button>
          )}
        </div>
        {children}
      </div>
    </div>
  );

  if (done) {
    return shell(
      <div className="text-center py-10 space-y-4">
        <CheckCircle2 className="w-14 h-14 text-emerald-500 mx-auto" />
        <h2 className="text-lg font-black text-slate-800">Registration successful!</h2>
        <p className="text-sm text-slate-500 max-w-md mx-auto">{done}</p>
        {onClose && (
          <button onClick={onClose} className="px-6 py-3 bg-[#0a192f] text-white rounded-2xl text-xs font-black uppercase tracking-widest">
            Done
          </button>
        )}
      </div>
    );
  }

  return shell(
    <form onSubmit={handleSubmit} className="space-y-6">
      <section className="space-y-4">
        <h2 className="text-sm font-black text-slate-800 uppercase tracking-wider">Personal details</h2>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div><label className={labelCls}>First Name *</label><input required value={form.firstName} onChange={set('firstName')} className={inputCls} /></div>
          <div><label className={labelCls}>Middle Name</label><input value={form.middleName} onChange={set('middleName')} className={inputCls} /></div>
          <div><label className={labelCls}>Last Name *</label><input required value={form.lastName} onChange={set('lastName')} className={inputCls} /></div>
        </div>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div><label className={labelCls}>Date of Birth *</label><input required type="date" value={form.dob} onChange={set('dob')} className={inputCls} /></div>
          <div><label className={labelCls}>Age</label><input readOnly value={age} className={`${inputCls} bg-slate-100`} /></div>
          <div>
            <label className={labelCls}>Gender *</label>
            <select required value={form.gender} onChange={set('gender')} className={inputCls}>
              <option value="">Select…</option>
              {GENDERS.map((g) => <option key={g} value={g}>{g}</option>)}
            </select>
          </div>
        </div>
        {form.gender === 'Other' && (
          <input value={form.otherGenderText} onChange={set('otherGenderText')} placeholder="Please specify gender" className={inputCls} />
        )}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div><label className={labelCls}>Nationality *</label><input required value={form.nationality} onChange={set('nationality')} className={inputCls} /></div>
          <div><label className={labelCls}>Primary Language *</label><input required value={form.language} onChange={set('language')} className={inputCls} /></div>
        </div>
      </section>

      <section className="space-y-4">
        <h2 className="text-sm font-black text-slate-800 uppercase tracking-wider">Contact</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div><label className={labelCls}>Primary Email Address *</label><input required type="email" value={form.email} onChange={set('email')} className={inputCls} /></div>
          <div><label className={labelCls}>Mobile Number *</label><input required type="tel" value={form.phone} onChange={set('phone')} className={inputCls} /></div>
        </div>
        <div className="space-y-3">
          <label className={labelCls}>Work Address *</label>
          <input required value={form.addressLine1} onChange={set('addressLine1')} placeholder="Address Line 1" className={inputCls} />
          <input value={form.addressLine2} onChange={set('addressLine2')} placeholder="Address Line 2" className={inputCls} />
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <input required value={form.pin} onChange={set('pin')} maxLength={6} inputMode="numeric" placeholder="PIN Code (6 digits)" className={inputCls} />
            <input required value={form.city} onChange={set('city')} placeholder="City" className={inputCls} />
            <input required value={form.state} onChange={set('state')} placeholder="State" className={inputCls} />
          </div>
        </div>
      </section>

      <section className="space-y-4">
        <h2 className="text-sm font-black text-slate-800 uppercase tracking-wider">Coaching profile</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div><label className={labelCls}>Primary Sport(s) *</label><input required value={form.sport} onChange={set('sport')} placeholder="e.g., Track & Field, Swimming" className={inputCls} /></div>
          <div><label className={labelCls}>Years of Experience *</label><input required type="number" min={0} value={form.experience} onChange={set('experience')} className={inputCls} /></div>
          <div>
            <label className={labelCls}>Coaching Specialization/Role *</label>
            <select required value={form.role} onChange={set('role')} className={inputCls}>
              <option value="">Select Role…</option>
              {ROLE_OPTIONS.map((o) => <option key={o} value={o}>{o === 'Strength & Conditioning' ? 'Strength & Conditioning Coach' : o === 'Technical/Skills' ? 'Technical/Skills Coach' : o}</option>)}
            </select>
            {form.role === 'Other' && <input value={form.otherRoleText} onChange={set('otherRoleText')} placeholder="Please specify role" className={`${inputCls} mt-2`} />}
          </div>
          <div>
            <label className={labelCls}>Coaching Level *</label>
            <select required value={form.level} onChange={set('level')} className={inputCls}>
              <option value="">Select Level…</option>
              {LEVEL_OPTIONS.map((o) => <option key={o} value={o}>{o}</option>)}
            </select>
          </div>
        </div>
        <div>
          <label className={labelCls}>Certifications &amp; Licenses</label>
          <textarea rows={3} value={form.certifications} onChange={set('certifications')} placeholder="e.g., UEFA A License, CSCS, ASCA Level 2, NIS Diploma" className={inputCls} />
        </div>
      </section>

      <section className="space-y-4">
        <h2 className="text-sm font-black text-slate-800 uppercase tracking-wider">Organisation</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className={labelCls}>Current Club / Team / Academy Name *</label>
            <select required value={form.club} onChange={set('club')} className={inputCls}>
              <option value="">Select Club/Academy…</option>
              {CLUB_OPTIONS.map((o) => <option key={o} value={o}>{o}</option>)}
            </select>
            {form.club === 'Other' && <input required value={form.otherClubText} onChange={set('otherClubText')} placeholder="Please specify club/team/academy" className={`${inputCls} mt-2`} />}
          </div>
          <div>
            <label className={labelCls}>Institution Type *</label>
            <select required value={form.instType} onChange={set('instType')} className={inputCls}>
              <option value="">Select Institution Type…</option>
              {INSTITUTION_TYPES.map((o) => <option key={o} value={o}>{o}</option>)}
            </select>
          </div>
          {form.instType === 'DYES' && (
            <div>
              <label className={labelCls}>DYES Location *</label>
              <select value={form.dyesLocation} onChange={set('dyesLocation')} className={inputCls}>
                <option value="">Select Location…</option>
                {DYES_LOCATIONS.map((o) => <option key={o} value={o}>{o}</option>)}
              </select>
              {form.dyesLocation === 'Other' && <input value={form.otherDyesLocationText} onChange={set('otherDyesLocationText')} placeholder="Please specify location" className={`${inputCls} mt-2`} />}
            </div>
          )}
        </div>
      </section>

      <label className="flex items-start gap-2.5 p-3.5 bg-slate-50 border border-slate-200 rounded-2xl cursor-pointer text-xs text-slate-600">
        <input type="checkbox" required checked={form.consent} onChange={set('consent')} className="mt-0.5" />
        I confirm the information above is accurate and consent to its use for coach onboarding and athlete programme coordination.
      </label>

      {error && <p className="text-sm font-semibold text-red-600">{error}</p>}

      <button
        type="submit"
        disabled={submitting}
        className="w-full py-4 bg-[#0a192f] hover:bg-slate-800 text-white rounded-2xl font-black uppercase tracking-widest text-xs flex items-center justify-center gap-2 disabled:opacity-60"
      >
        {submitting && <Loader2 className="w-4 h-4 animate-spin" />}
        Submit registration
      </button>
    </form>
  );
};
