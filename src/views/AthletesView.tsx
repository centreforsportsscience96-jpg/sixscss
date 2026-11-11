import React, { useState } from 'react';
import { AthleteRegistration } from '../types';
import { DEMO_ATHLETES, supabase, isSupabaseConfigured } from '../lib/supabase';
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
  Award
} from 'lucide-react';

export const AthletesView: React.FC = () => {
  const [athletes, setAthletes] = useState<AthleteRegistration[]>(DEMO_ATHLETES);
  const [search, setSearch] = useState('');
  const [categoryFilter, setCategoryFilter] = useState('All');
  const [showModal, setShowModal] = useState(false);
  const [selectedAthlete, setSelectedAthlete] = useState<AthleteRegistration | null>(null);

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
    current_role: '',
    visit_purpose: '',
    coach_name: '',
    coach_phone: '',
    payment_mode: 'UPI'
  });

  const handleRegister = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!formData.full_name || !formData.phone) {
      alert('Please enter athlete name and contact phone number');
      return;
    }

    const newId = athletes.length + 1;
    const newUid = `ATH-2026-${String(newId).padStart(3, '0')}`;
    const newRecord: AthleteRegistration = {
      id: newId,
      athlete_uid: newUid,
      full_name: formData.full_name,
      dob: formData.dob || '2004-01-01',
      gender: formData.gender,
      phone: formData.phone,
      email: formData.email || '',
      category: formData.category as any,
      billing_category: formData.billing_category as any,
      sport_type: formData.sport_type || 'General Athletics',
      blood_group: formData.blood_group,
      current_role: formData.current_role,
      visit_purpose: formData.visit_purpose,
      coach_name: formData.coach_name,
      coach_phone: formData.coach_phone,
      payment_mode: formData.payment_mode,
      created_at: new Date().toISOString().split('T')[0]
    };

    // If Supabase is connected, insert into live PostgreSQL database
    if (isSupabaseConfigured) {
      try {
        await supabase.from('registrations').insert([newRecord]);
      } catch (err) {
        console.warn('Supabase sync note:', err);
      }
    }

    setAthletes([newRecord, ...athletes]);
    setShowModal(false);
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
      current_role: '',
      visit_purpose: '',
      coach_name: '',
      coach_phone: '',
      payment_mode: 'UPI'
    });
  };

  const filtered = athletes.filter(a => {
    const matchesSearch = 
      a.full_name.toLowerCase().includes(search.toLowerCase()) ||
      a.athlete_uid.toLowerCase().includes(search.toLowerCase()) ||
      a.sport_type.toLowerCase().includes(search.toLowerCase()) ||
      a.phone.includes(search);
    const matchesCategory = categoryFilter === 'All' || a.category === categoryFilter;
    return matchesSearch && matchesCategory;
  });

  return (
    <div className="space-y-6">
      {/* Header bar */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
            <Users className="w-5 h-5 text-blue-600" />
            Athlete Registry & Registrations
          </h1>
          <p className="text-2xs text-slate-500 mt-0.5">
            Directory of registered athletes, visitors, DYES scholars, and patient files
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => setShowModal(true)}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
          >
            <UserPlus className="w-4 h-4" />
            New Registration
          </button>
        </div>
      </div>

      {/* Filter and Search controls */}
      <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row gap-3 items-center justify-between">
        <div className="relative w-full sm:w-80">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Search by name, UID, sport, or phone..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div className="flex items-center gap-2 w-full sm:w-auto">
          <Filter className="w-3.5 h-3.5 text-slate-400" />
          <span className="text-2xs font-semibold text-slate-500">Category:</span>
          <select
            value={categoryFilter}
            onChange={(e) => setCategoryFilter(e.target.value)}
            className="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs text-slate-800 font-medium focus:outline-none focus:ring-2 focus:ring-blue-500"
          >
            <option value="All">All Categories ({athletes.length})</option>
            <option value="Athlete">Athletes</option>
            <option value="Visitor">Visitors</option>
            <option value="DYES">DYES Government</option>
            <option value="VIP">VIP</option>
          </select>
        </div>
      </div>

      {/* Athletes Table */}
      <div className="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-2xs">
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="bg-slate-50/80 border-b border-slate-200/80 text-3xs font-bold text-slate-500 uppercase tracking-wider">
                <th className="px-4 py-3">UID</th>
                <th className="px-4 py-3">Athlete Name</th>
                <th className="px-4 py-3">Sport / Discipline</th>
                <th className="px-4 py-3">Category</th>
                <th className="px-4 py-3">Contact</th>
                <th className="px-4 py-3">Coach / Referral</th>
                <th className="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-xs">
              {filtered.map((athlete) => (
                <tr key={athlete.id} className="hover:bg-slate-50/60 transition">
                  <td className="px-4 py-3 font-mono font-bold text-blue-600 text-2xs">
                    {athlete.athlete_uid}
                  </td>
                  <td className="px-4 py-3">
                    <div className="font-bold text-slate-900">{athlete.full_name}</div>
                    <div className="text-3xs text-slate-400">{athlete.gender} • {athlete.dob}</div>
                  </td>
                  <td className="px-4 py-3 font-medium text-slate-800">
                    {athlete.sport_type}
                  </td>
                  <td className="px-4 py-3">
                    <span className={`px-2 py-0.5 rounded-full text-3xs font-bold ${
                      athlete.category === 'DYES' 
                        ? 'bg-purple-100 text-purple-700'
                        : athlete.category === 'VIP'
                        ? 'bg-amber-100 text-amber-700'
                        : 'bg-blue-100 text-blue-700'
                    }`}>
                      {athlete.category}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <div className="text-slate-800 flex items-center gap-1">
                      <Phone className="w-3 h-3 text-slate-400" /> {athlete.phone}
                    </div>
                    {athlete.email && (
                      <div className="text-3xs text-slate-400 flex items-center gap-1">
                        <Mail className="w-3 h-3 text-slate-400" /> {athlete.email}
                      </div>
                    )}
                  </td>
                  <td className="px-4 py-3 text-slate-600 text-2xs">
                    {athlete.coach_name || 'Direct / Walk-In'}
                  </td>
                  <td className="px-4 py-3 text-right">
                    <button
                      onClick={() => setSelectedAthlete(athlete)}
                      className="px-2.5 py-1 text-2xs font-semibold text-blue-600 hover:bg-blue-50 rounded-lg transition inline-flex items-center gap-1"
                    >
                      <Eye className="w-3 h-3" /> View Profile
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Athlete Registration Modal */}
      {showModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 max-h-[90vh] overflow-y-auto">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <h3 className="text-base font-bold text-slate-900 flex items-center gap-2">
                <UserPlus className="w-4 h-4 text-blue-600" />
                Register New Athlete
              </h3>
              <button onClick={() => setShowModal(false)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleRegister} className="space-y-4 text-xs">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Full Name *</label>
                  <input
                    type="text"
                    required
                    value={formData.full_name}
                    onChange={(e) => setFormData({ ...formData, full_name: e.target.value })}
                    placeholder="Athlete full name"
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Phone Number *</label>
                  <input
                    type="text"
                    required
                    value={formData.phone}
                    onChange={(e) => setFormData({ ...formData, phone: e.target.value })}
                    placeholder="+91 98765 43210"
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Date of Birth</label>
                  <input
                    type="date"
                    value={formData.dob}
                    onChange={(e) => setFormData({ ...formData, dob: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Gender</label>
                  <select
                    value={formData.gender}
                    onChange={(e) => setFormData({ ...formData, gender: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                  </select>
                </div>
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Blood Group</label>
                  <select
                    value={formData.blood_group}
                    onChange={(e) => setFormData({ ...formData, blood_group: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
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

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Sport / Discipline *</label>
                  <input
                    type="text"
                    required
                    value={formData.sport_type}
                    onChange={(e) => setFormData({ ...formData, sport_type: e.target.value })}
                    placeholder="e.g. Cricket, Athletics, Badminton"
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Category</label>
                  <select
                    value={formData.category}
                    onChange={(e) => setFormData({ ...formData, category: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    <option value="Athlete">Athlete</option>
                    <option value="Visitor">Visitor</option>
                    <option value="DYES">DYES Government</option>
                    <option value="VIP">VIP</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-slate-600 font-semibold mb-1">Visit Purpose / Clinical Complaint</label>
                <textarea
                  rows={2}
                  value={formData.visit_purpose}
                  onChange={(e) => setFormData({ ...formData, visit_purpose: e.target.value })}
                  placeholder="Primary complaint or goal (e.g. ACL rehabilitation, VO2 max test)"
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Coach Name</label>
                  <input
                    type="text"
                    value={formData.coach_name}
                    onChange={(e) => setFormData({ ...formData, coach_name: e.target.value })}
                    placeholder="Coach or academy"
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-slate-600 font-semibold mb-1">Payment Mode</label>
                  <select
                    value={formData.payment_mode}
                    onChange={(e) => setFormData({ ...formData, payment_mode: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    <option value="UPI">UPI / GPay / PhonePe</option>
                    <option value="Credit Card">Credit / Debit Card</option>
                    <option value="Net Banking">Net Banking</option>
                    <option value="Cash">Cash</option>
                    <option value="DYES Sponsored">DYES Sponsored</option>
                  </select>
                </div>
              </div>

              <div className="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setShowModal(false)}
                  className="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl hover:bg-slate-50 font-semibold"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold shadow-sm"
                >
                  Save Registration
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Selected Athlete Profile Modal */}
      {selectedAthlete && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <div>
                <span className="text-3xs font-mono font-bold text-blue-600 uppercase">{selectedAthlete.athlete_uid}</span>
                <h3 className="text-lg font-bold text-slate-900">{selectedAthlete.full_name}</h3>
              </div>
              <button onClick={() => setSelectedAthlete(null)} className="text-slate-400 hover:text-slate-600">
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="space-y-3 text-xs">
              <div className="grid grid-cols-2 gap-2 bg-slate-50 p-3 rounded-xl">
                <div><span className="text-slate-400">Sport:</span> <strong className="text-slate-800">{selectedAthlete.sport_type}</strong></div>
                <div><span className="text-slate-400">Category:</span> <strong className="text-slate-800">{selectedAthlete.category}</strong></div>
                <div><span className="text-slate-400">Blood Group:</span> <strong className="text-slate-800">{selectedAthlete.blood_group || 'N/A'}</strong></div>
                <div><span className="text-slate-400">Phone:</span> <strong className="text-slate-800">{selectedAthlete.phone}</strong></div>
              </div>

              <div>
                <p className="text-2xs font-semibold text-slate-500 uppercase">Primary Complaint / Goal</p>
                <p className="mt-1 p-2.5 rounded-lg bg-blue-50/50 text-slate-700">{selectedAthlete.visit_purpose || 'General assessment'}</p>
              </div>

              <div>
                <p className="text-2xs font-semibold text-slate-500 uppercase">Coach & Referral</p>
                <p className="mt-1 text-slate-700">{selectedAthlete.coach_name ? `${selectedAthlete.coach_name} (${selectedAthlete.coach_phone || 'No phone'})` : 'Self / Walk-in'}</p>
              </div>
            </div>

            <div className="mt-5 pt-3 border-t border-slate-100 flex justify-end">
              <button
                onClick={() => setSelectedAthlete(null)}
                className="px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-semibold"
              >
                Close
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
