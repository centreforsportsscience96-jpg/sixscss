import React, { useState } from 'react';
import { Building2, Users, Calendar, Plus, CheckCircle, ShieldCheck } from 'lucide-react';
import { DEMO_DEPARTMENTS, DEMO_STAFF } from '../lib/supabase';

export const ManagementView: React.FC = () => {
  const [departments] = useState(DEMO_DEPARTMENTS);
  const [staffList] = useState(DEMO_STAFF);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-bold text-slate-900">Centre Department Management</h2>
          <p className="text-xs text-slate-500">Oversee multidisciplinary departments, HOD assignments, and specialist mapping.</p>
        </div>
        <button className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-sm">
          <Plus className="w-4 h-4" /> Add Department
        </button>
      </div>

      {/* Departments Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        {departments.map((dept) => (
          <div key={dept.id} className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4 hover:shadow-md transition">
            <div className="flex items-start justify-between">
              <div className="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                <Building2 className="w-5 h-5" />
              </div>
              <span className="px-2 py-0.5 rounded-full text-3xs font-bold bg-emerald-100 text-emerald-800">
                Active
              </span>
            </div>
            <div>
              <h3 className="font-bold text-slate-900 text-sm">{dept.name}</h3>
              <p className="text-2xs text-slate-500 mt-1">{dept.description}</p>
            </div>
            <div className="pt-3 border-t border-slate-100 space-y-2 text-2xs">
              <div className="flex justify-between">
                <span className="text-slate-500">Head of Department:</span>
                <span className="font-semibold text-slate-800">{dept.hod_name}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-500">Department Code:</span>
                <span className="font-mono font-bold text-blue-600">{dept.code}</span>
              </div>
            </div>
          </div>
        ))}
      </div>

      {/* Specialist Mapping Section */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs">
        <h3 className="font-bold text-slate-900 text-sm mb-4">Multi-Department Specialist Mapping</h3>
        <table className="w-full text-left text-xs">
          <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
            <tr>
              <th className="px-4 py-3">Specialist</th>
              <th className="px-4 py-3">Primary Dept</th>
              <th className="px-4 py-3">Cross-Assigned Depts</th>
              <th className="px-4 py-3">Status</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {staffList.map((s) => (
              <tr key={s.id}>
                <td className="px-4 py-3 font-semibold text-slate-800">{s.full_name}</td>
                <td className="px-4 py-3 text-slate-600">{s.department_name}</td>
                <td className="px-4 py-3 text-slate-500">
                  {s.mapped_department_ids && s.mapped_department_ids.length > 1
                    ? 'Biomechanics, Physiotherapy'
                    : 'Single Department'}
                </td>
                <td className="px-4 py-3">
                  <span className="px-2 py-0.5 rounded-full text-3xs font-bold bg-emerald-100 text-emerald-800">
                    Active
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
};
