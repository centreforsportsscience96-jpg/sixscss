import React, { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import {
  Building2,
  Plus,
  MapPin,
  Phone,
  Mail,
  Users,
  CheckCircle2,
  ArrowRightLeft,
  Search,
  ShieldCheck
} from 'lucide-react';
import { Branch } from '../types';

export const BranchesView: React.FC = () => {
  const { branches, addBranch, activeBranch, setActiveBranch } = useAuth();
  const [activeTab, setActiveTab] = useState<'network' | 'add' | 'assignments' | 'transfers'>('network');

  const [newBranch, setNewBranch] = useState({
    code: '',
    name: '',
    city: '',
    state: '',
    address: '',
    phone: '',
    email: '',
  });

  const [staffAssignments, setStaffAssignments] = useState([
    { id: 1, name: 'Dr. Sarah Jenkins', role: 'Specialist (Physio HOD)', email: 'sarah.jenkins@centreforsportsscience.org', branch_id: 'BLR-CENTRAL' },
    { id: 2, name: 'Marcus Vance', role: 'Specialist (S&C HOD)', email: 'marcus.vance@centreforsportsscience.org', branch_id: 'BLR-CENTRAL' },
    { id: 3, name: 'Dr. Rahul Verma', role: 'Specialist (Physio)', email: 'rahul.verma@centreforsportsscience.org', branch_id: 'CHN-ANNEX' },
    { id: 4, name: 'Vikram Seth', role: 'Specialist (Biomechanics)', email: 'vikram.seth@centreforsportsscience.org', branch_id: 'BLR-CENTRAL' },
    { id: 5, name: 'Pooja Hegde', role: 'Specialist (Nutrition)', email: 'pooja.hegde@centreforsportsscience.org', branch_id: 'MYS-ACAD' },
  ]);

  const [isAddedSuccess, setIsAddedSuccess] = useState(false);

  const handleCreateBranch = (e: React.FormEvent) => {
    e.preventDefault();
    const branch: Branch = {
      id: Date.now(),
      branch_code: newBranch.code.toUpperCase(),
      code: newBranch.code.toUpperCase(),
      name: newBranch.name,
      city: newBranch.city,
      state: newBranch.state,
      address: newBranch.address,
      contact_person: 'Facility Lead',
      phone: newBranch.phone,
      email: newBranch.email,
      is_active: true,
      created_at: new Date().toISOString(),
    };
    addBranch(branch);
    setIsAddedSuccess(true);
    setNewBranch({ code: '', name: '', city: '', state: '', address: '', phone: '', email: '' });
    setTimeout(() => {
      setIsAddedSuccess(false);
      setActiveTab('network');
    }, 1200);
  };

  const handleAssignBranch = (staffId: number, targetBranchId: string) => {
    setStaffAssignments(
      staffAssignments.map((s) => (s.id === staffId ? { ...s, branch_id: targetBranchId } : s))
    );
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
              <Building2 className="w-5 h-5" />
            </span>
            <div>
              <h1 className="text-xl font-black text-slate-800 tracking-tight">Regional Branches & Facilities</h1>
              <p className="text-xs text-slate-500 mt-0.5">
                Centralized multi-facility management created by IT Support to assign users, isolate data, and coordinate regional operations
              </p>
            </div>
          </div>
        </div>

        <button
          onClick={() => setActiveTab('add')}
          className="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm"
        >
          <Plus className="w-4 h-4" />
          Add Regional Branch
        </button>
      </div>

      {/* Tabs (Legacy PHP Style) */}
      <div>
        <div className="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1 shadow-xs">
          <button
            onClick={() => setActiveTab('network')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'network'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Building2 className="w-3.5 h-3.5" />
            <span>Network ({branches.length})</span>
          </button>

          <button
            onClick={() => setActiveTab('assignments')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'assignments'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Users className="w-3.5 h-3.5" />
            <span>Staff Assignments ({staffAssignments.length})</span>
          </button>

          <button
            onClick={() => setActiveTab('transfers')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'transfers'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <ArrowRightLeft className="w-3.5 h-3.5" />
            <span>Inter-Branch Transfers</span>
          </button>

          <button
            onClick={() => setActiveTab('add')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'add'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Plus className="w-3.5 h-3.5" />
            <span>Add Branch</span>
          </button>
        </div>
      </div>

      {/* Tab 1: Network */}
      {activeTab === 'network' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-6">
          <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
            {branches.map((b) => (
              <div
                key={b.id}
                className="p-6 rounded-2xl border border-slate-200/80 hover:border-blue-300 transition space-y-4 flex flex-col justify-between"
              >
                <div className="space-y-3">
                  <div className="flex items-center justify-between">
                    <span className="font-mono text-3xs font-black uppercase text-blue-700 bg-blue-50 px-2.5 py-1 rounded-md border border-blue-200">
                      {b.code}
                    </span>
                    <span className="text-3xs font-black uppercase tracking-wider text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full border border-emerald-200">
                      Active Facility
                    </span>
                  </div>

                  <div>
                    <h3 className="text-sm font-bold text-slate-900">{b.name}</h3>
                    <p className="text-xs text-slate-500 mt-1 flex items-center gap-1.5">
                      <MapPin className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                      {b.address || `${b.city}, ${b.state}`}
                    </p>
                  </div>

                  <div className="space-y-1 text-2xs text-slate-600 pt-2 border-t border-slate-100">
                    <p className="flex items-center gap-1.5">
                      <Phone className="w-3.5 h-3.5 text-slate-400" />
                      {b.phone || '+91 80 4567 8900'}
                    </p>
                    <p className="flex items-center gap-1.5">
                      <Mail className="w-3.5 h-3.5 text-slate-400" />
                      {b.email || 'centre@sports-science.org'}
                    </p>
                  </div>
                </div>

                <div className="pt-3 border-t border-slate-100 flex items-center justify-between">
                  <span className="text-2xs text-slate-500">
                    Staff: <b>{staffAssignments.filter((s) => s.branch_id === b.branch_code).length} specialists</b>
                  </span>
                  <button
                    onClick={() => setActiveBranch(b)}
                    className="text-xs font-bold text-blue-600 hover:text-blue-800"
                  >
                    Select Node →
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Tab 2: Assignments */}
      {activeTab === 'assignments' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <div className="flex items-center justify-between">
            <div>
              <h3 className="text-sm font-bold text-slate-800">Specialist & Staff Branch Allocation Matrix</h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Assign specialists and front desk users to their primary clinical branch facility.
              </p>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs border-collapse">
              <thead>
                <tr className="bg-slate-50 text-slate-500 font-bold border-b border-slate-200">
                  <th className="py-3 px-4">Staff Member</th>
                  <th className="py-3 px-4">Role & Specialization</th>
                  <th className="py-3 px-4">Work Email</th>
                  <th className="py-3 px-4">Assigned Branch Facility</th>
                  <th className="py-3 px-4">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {staffAssignments.map((staff) => (
                  <tr key={staff.id} className="hover:bg-slate-50/60 transition">
                    <td className="py-3 px-4 font-bold text-slate-800">{staff.name}</td>
                    <td className="py-3 px-4 text-slate-600">{staff.role}</td>
                    <td className="py-3 px-4 text-slate-500 font-mono text-2xs">{staff.email}</td>
                    <td className="py-3 px-4">
                      <select
                        value={staff.branch_id}
                        onChange={(e) => handleAssignBranch(staff.id, e.target.value)}
                        className="px-3 py-1.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 bg-white"
                      >
                        {branches.map((b) => (
                          <option key={b.id} value={b.branch_code}>
                            {b.name} ({b.branch_code})
                          </option>
                        ))}
                      </select>
                    </td>
                    <td className="py-3 px-4">
                      <span className="text-emerald-600 font-bold text-3xs flex items-center gap-1">
                        <CheckCircle2 className="w-3.5 h-3.5" /> Assigned
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Tab 3: Add Regional Branch */}
      {activeTab === 'add' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 max-w-xl">
          <form onSubmit={handleCreateBranch} className="space-y-4">
            {isAddedSuccess && (
              <div className="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs font-bold flex items-center gap-2">
                <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                Regional Branch created and registered to Supabase!
              </div>
            )}

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Branch Code</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. HYD-EXP"
                  value={newBranch.code}
                  onChange={(e) => setNewBranch({ ...newBranch, code: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1 uppercase"
                />
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">City</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Hyderabad"
                  value={newBranch.city}
                  onChange={(e) => setNewBranch({ ...newBranch, city: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>
            </div>

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Branch Facility Full Name</label>
              <input
                type="text"
                required
                placeholder="e.g. Hyderabad Olympic Sports Science Centre"
                value={newBranch.name}
                onChange={(e) => setNewBranch({ ...newBranch, name: e.target.value })}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <div>
              <label className="text-3xs uppercase font-bold text-slate-500">Street Address</label>
              <input
                type="text"
                placeholder="e.g. Gachibowli Stadium Enclave"
                value={newBranch.address}
                onChange={(e) => setNewBranch({ ...newBranch, address: e.target.value })}
                className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
              />
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Phone</label>
                <input
                  type="text"
                  placeholder="+91 40 2345 6789"
                  value={newBranch.phone}
                  onChange={(e) => setNewBranch({ ...newBranch, phone: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Facility Email</label>
                <input
                  type="email"
                  placeholder="hyderabad@centreforsportsscience.org"
                  value={newBranch.email}
                  onChange={(e) => setNewBranch({ ...newBranch, email: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>
            </div>

            <button
              type="submit"
              className="px-5 py-2.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition"
            >
              Register Regional Facility
            </button>
          </form>
        </div>
      )}

      {/* Tab 4: Transfers */}
      {activeTab === 'transfers' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Inter-Branch Cross-Facility Referrals</h3>
          <p className="text-xs text-slate-500">
            Athletes traveling between regional facilities can have their active treatment packages and medical records seamlessly transitioned.
          </p>
          <div className="p-4 rounded-xl border border-slate-200/70 bg-slate-50/50 flex items-center justify-between">
            <div>
              <p className="text-xs font-bold text-slate-800">Arjun Patel (Cricket)</p>
              <p className="text-2xs text-slate-500">
                Transfer from <b>Bangalore Central Hub</b> to <b>Chennai Sports Arena Annex</b> for Ranji Trophy camp.
              </p>
            </div>
            <span className="px-3 py-1 bg-emerald-100 text-emerald-800 rounded-full text-3xs font-black uppercase">
              Completed
            </span>
          </div>
        </div>
      )}
    </div>
  );
};

