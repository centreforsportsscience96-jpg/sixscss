import React, { useState, useMemo } from 'react';
import { useAuth } from '../context/AuthContext';
import { 
  ShieldCheck, 
  Plus, 
  Search, 
  Filter, 
  Edit2, 
  Trash2, 
  Building2, 
  Lock, 
  Check, 
  X, 
  AlertTriangle, 
  Eye, 
  EyeOff, 
  Users,
  CheckCircle2,
  Sparkles
} from 'lucide-react';
import { AppRole } from '../types';

export const RolesView: React.FC = () => {
  const { 
    rolesList, 
    departmentsList, 
    addRole, 
    updateRole, 
    deleteRole 
  } = useAuth();

  const [searchTerm, setSearchTerm] = useState('');
  const [selectedDeptFilter, setSelectedDeptFilter] = useState('All');

  // Modals state
  const [showAddModal, setShowAddModal] = useState(false);
  const [addForm, setAddForm] = useState({
    label: '',
    department_name: departmentsList[0]?.name || 'Physiotherapy & Rehabilitation',
    description: '',
    icon: '🩺',
    show_in_login: true,
    is_active: true
  });
  const [addError, setAddError] = useState<string | null>(null);

  const [editingRole, setEditingRole] = useState<AppRole | null>(null);
  const [editForm, setEditForm] = useState({
    label: '',
    department_name: '',
    description: '',
    icon: '🩺',
    show_in_login: true,
    is_active: true
  });
  const [editError, setEditError] = useState<string | null>(null);

  const [deletingRole, setDeletingRole] = useState<AppRole | null>(null);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const [toastMessage, setToastMessage] = useState<string | null>(null);

  // Auto-dismiss toast
  React.useEffect(() => {
    if (toastMessage) {
      const timer = setTimeout(() => setToastMessage(null), 4000);
      return () => clearTimeout(timer);
    }
  }, [toastMessage]);

  // Unique departments for filter
  const departmentOptions = useMemo(() => {
    const list = departmentsList.map(d => d.name);
    // Add any departments referenced in roles
    rolesList.forEach(r => {
      if (r.department_name && !list.includes(r.department_name)) {
        list.push(r.department_name);
      }
    });
    return list;
  }, [departmentsList, rolesList]);

  // Filtered roles
  const filteredRoles = useMemo(() => {
    return rolesList.filter(role => {
      const matchesSearch = 
        !searchTerm || 
        role.label.toLowerCase().includes(searchTerm.toLowerCase()) || 
        role.description.toLowerCase().includes(searchTerm.toLowerCase()) ||
        (role.department_name && role.department_name.toLowerCase().includes(searchTerm.toLowerCase()));

      const matchesDept = 
        selectedDeptFilter === 'All' || 
        role.department_name?.toLowerCase() === selectedDeptFilter.toLowerCase();

      return matchesSearch && matchesDept;
    });
  }, [rolesList, searchTerm, selectedDeptFilter]);

  // Quick Emoji options
  const EMOJI_OPTIONS = ['🩺', '⚡', '🏃', '🎯', '⚙️', '💼', '🔬', '🧠', '🍎', '🛡️', '🏛️', '💰', '🎓', '🏫', '📊', '📝', '🧘'];

  // Handlers
  const handleOpenAdd = () => {
    setAddForm({
      label: '',
      department_name: departmentsList[0]?.name || 'Physiotherapy & Rehabilitation',
      description: '',
      icon: '🩺',
      show_in_login: true,
      is_active: true
    });
    setAddError(null);
    setShowAddModal(true);
  };

  const handleSaveAdd = (e: React.FormEvent) => {
    e.preventDefault();
    if (!addForm.label.trim()) {
      setAddError('Role title is required.');
      return;
    }
    const matchedDept = departmentsList.find(d => d.name === addForm.department_name);
    const res = addRole({
      id: addForm.label.trim(),
      label: addForm.label.trim(),
      department_id: matchedDept?.id,
      department_name: addForm.department_name,
      description: addForm.description.trim() || `Designated role under ${addForm.department_name}`,
      icon: addForm.icon || '💼',
      show_in_login: addForm.show_in_login,
      is_active: addForm.is_active
    });
    if (!res.success) {
      setAddError(res.message || 'Failed to create role.');
      return;
    }
    setToastMessage(`Role "${addForm.label}" created successfully and reflected in Login.`);
    setShowAddModal(false);
  };

  const handleOpenEdit = (role: AppRole) => {
    setEditingRole(role);
    setEditForm({
      label: role.label,
      department_name: role.department_name || departmentsList[0]?.name || 'General',
      description: role.description || '',
      icon: role.icon || '💼',
      show_in_login: role.show_in_login !== false,
      is_active: role.is_active !== false
    });
    setEditError(null);
  };

  const handleSaveEdit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingRole) return;
    if (!editForm.label.trim()) {
      setEditError('Role title is required.');
      return;
    }
    const matchedDept = departmentsList.find(d => d.name === editForm.department_name);
    const res = updateRole(editingRole.id, {
      label: editForm.label.trim(),
      department_id: matchedDept?.id,
      department_name: editForm.department_name,
      description: editForm.description.trim(),
      icon: editForm.icon,
      show_in_login: editForm.show_in_login,
      is_active: editForm.is_active
    });
    if (!res.success) {
      setEditError(res.message || 'Failed to update role.');
      return;
    }
    setToastMessage(`Role "${editForm.label}" updated successfully.`);
    setEditingRole(null);
  };

  const handleConfirmDelete = () => {
    if (!deletingRole) return;
    const res = deleteRole(deletingRole.id);
    if (!res.success) {
      setDeleteError(res.message || 'Failed to delete role.');
      return;
    }
    setToastMessage(`Role "${deletingRole.label}" deleted.`);
    setDeletingRole(null);
    setDeleteError(null);
  };

  return (
    <div className="space-y-6 max-w-7xl mx-auto pb-12 animate-in">
      {/* Toast Notification */}
      {toastMessage && (
        <div className="fixed bottom-6 right-6 z-50 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-2xl flex items-center gap-3 border border-slate-800 animate-slide-up">
          <CheckCircle2 className="w-5 h-5 text-emerald-400 shrink-0" />
          <span className="text-xs font-bold">{toastMessage}</span>
          <button 
            type="button" 
            onClick={() => setToastMessage(null)} 
            className="text-slate-400 hover:text-white p-1 ml-2"
          >
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* Header Banner */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white p-6 rounded-3xl border border-slate-200/80 shadow-2xs">
        <div>
          <div className="flex items-center gap-2 mb-1">
            <span className="px-2.5 py-0.5 rounded-full text-3xs font-extrabold uppercase bg-blue-50 text-blue-700 border border-blue-200 tracking-wider">
              Access Governance
            </span>
            <span className="text-3xs text-slate-400 font-bold">•</span>
            <span className="text-3xs text-slate-500 font-bold">Syncs with Login Page</span>
          </div>
          <h2 className="text-xl sm:text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
            <ShieldCheck className="w-6 h-6 text-blue-600" />
            Roles & Department Permissions
          </h2>
          <p className="text-2xs text-slate-500 mt-1">
            Create, edit and map roles to departments. Active roles with login visibility immediately appear on the login screen.
          </p>
        </div>

        <button
          type="button"
          onClick={handleOpenAdd}
          className="px-5 py-2.5 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs hover:shadow transition flex items-center justify-center gap-2 active:scale-95 shrink-0"
        >
          <Plus className="w-4 h-4" />
          + Create New Role
        </button>
      </div>

      {/* Summary Stats Row */}
      <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <p className="text-3xs uppercase font-extrabold text-slate-400 tracking-wider">Total Roles</p>
          <p className="text-xl sm:text-2xl font-black text-slate-900 mt-1">{rolesList.length}</p>
        </div>
        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <p className="text-3xs uppercase font-extrabold text-slate-400 tracking-wider">Active Roles</p>
          <p className="text-xl sm:text-2xl font-black text-emerald-600 mt-1">
            {rolesList.filter(r => r.is_active !== false).length}
          </p>
        </div>
        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <p className="text-3xs uppercase font-extrabold text-slate-400 tracking-wider">Visible on Login</p>
          <p className="text-xl sm:text-2xl font-black text-blue-600 mt-1">
            {rolesList.filter(r => r.show_in_login !== false && r.is_active !== false).length}
          </p>
        </div>
        <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs">
          <p className="text-3xs uppercase font-extrabold text-slate-400 tracking-wider">Departments Covered</p>
          <p className="text-xl sm:text-2xl font-black text-purple-600 mt-1">
            {departmentOptions.length}
          </p>
        </div>
      </div>

      {/* Filter and Search Bar */}
      <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          {/* Search */}
          <div className="relative flex-1">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              placeholder="Search roles by title, department or description..."
              value={searchTerm}
              onChange={e => setSearchTerm(e.target.value)}
              className="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>

          {/* Department Select Filter */}
          <div className="flex items-center gap-2 shrink-0">
            <Filter className="w-3.5 h-3.5 text-slate-400 shrink-0" />
            <span className="text-3xs font-extrabold uppercase text-slate-400">Department:</span>
            <select
              value={selectedDeptFilter}
              onChange={e => setSelectedDeptFilter(e.target.value)}
              className="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500"
            >
              <option value="All">All Departments ({rolesList.length})</option>
              {departmentOptions.map(dept => (
                <option key={dept} value={dept}>{dept}</option>
              ))}
            </select>
          </div>
        </div>

        {/* Quick Filter Pills */}
        <div className="flex items-center gap-1.5 overflow-x-auto pb-1 pt-1 custom-scrollbar text-xs">
          <button
            type="button"
            onClick={() => setSelectedDeptFilter('All')}
            className={`px-3 py-1 rounded-lg font-bold text-2xs transition shrink-0 ${
              selectedDeptFilter === 'All'
                ? 'bg-blue-600 text-white shadow-2xs'
                : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
            }`}
          >
            All Roles
          </button>
          {departmentOptions.map(dept => (
            <button
              key={dept}
              type="button"
              onClick={() => setSelectedDeptFilter(dept)}
              className={`px-3 py-1 rounded-lg font-bold text-2xs transition shrink-0 truncate max-w-[200px] ${
                selectedDeptFilter === dept
                  ? 'bg-blue-600 text-white shadow-2xs'
                  : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
              }`}
            >
              {dept}
            </button>
          ))}
        </div>
      </div>

      {/* Roles Cards Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        {filteredRoles.map(r => {
          const isActive = r.is_active !== false;
          const isLoginVisible = r.show_in_login !== false;

          return (
            <div
              key={r.id}
              className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs hover:shadow-xs transition flex flex-col justify-between space-y-4"
            >
              <div className="space-y-3">
                {/* Top Row: Icon + Role Title + Status Badges */}
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-3">
                    <div className="w-11 h-11 rounded-xl bg-slate-100 flex items-center justify-center text-xl shadow-2xs shrink-0">
                      {r.icon || '💼'}
                    </div>
                    <div>
                      <h3 className="font-extrabold text-slate-900 text-sm sm:text-base leading-snug">
                        {r.label}
                      </h3>
                      {r.department_name && (
                        <p className="text-[11px] font-bold text-blue-600 flex items-center gap-1 mt-0.5">
                          <Building2 className="w-3 h-3 text-blue-500 shrink-0" />
                          <span className="truncate">{r.department_name}</span>
                        </p>
                      )}
                    </div>
                  </div>

                  {/* System Role Lock or Status */}
                  <div className="flex flex-col items-end gap-1">
                    {r.is_system ? (
                      <span className="inline-flex items-center gap-1 text-[10px] font-extrabold uppercase bg-purple-50 text-purple-700 px-2 py-0.5 rounded-md border border-purple-200" title="Core system role">
                        <Lock className="w-2.5 h-2.5" /> System
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-[10px] font-bold uppercase bg-slate-100 text-slate-600 px-2 py-0.5 rounded-md border border-slate-200">
                        Custom
                      </span>
                    )}
                  </div>
                </div>

                {/* Description */}
                <p className="text-3xs text-slate-500 line-clamp-2 leading-relaxed">
                  {r.description || 'No description provided.'}
                </p>

                {/* Feature Tags (Login visibility & Active status) */}
                <div className="flex flex-wrap items-center gap-1.5 pt-2 border-t border-slate-100 text-3xs font-extrabold">
                  {isLoginVisible ? (
                    <span className="inline-flex items-center gap-1 text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md">
                      <Eye className="w-3 h-3 text-emerald-600" />
                      Login Page
                    </span>
                  ) : (
                    <span className="inline-flex items-center gap-1 text-slate-500 bg-slate-100 border border-slate-200 px-2 py-0.5 rounded-md">
                      <EyeOff className="w-3 h-3 text-slate-400" />
                      Hidden from Login
                    </span>
                  )}

                  {isActive ? (
                    <span className="inline-flex items-center gap-1 text-blue-700 bg-blue-50 border border-blue-200 px-2 py-0.5 rounded-md">
                      <span className="w-1.5 h-1.5 rounded-full bg-blue-500" />
                      Active
                    </span>
                  ) : (
                    <span className="inline-flex items-center gap-1 text-slate-500 bg-slate-100 border border-slate-200 px-2 py-0.5 rounded-md">
                      <span className="w-1.5 h-1.5 rounded-full bg-slate-400" />
                      Inactive
                    </span>
                  )}
                </div>
              </div>

              {/* Action Buttons */}
              <div className="pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                <button
                  type="button"
                  onClick={() => handleOpenEdit(r)}
                  className="flex-1 flex items-center justify-center gap-1.5 py-2 px-3 rounded-xl border border-slate-200 bg-white hover:bg-blue-50 hover:border-blue-200 hover:text-blue-600 text-slate-700 text-xs font-bold transition shadow-2xs"
                >
                  <Edit2 className="w-3.5 h-3.5" />
                  Edit Role
                </button>
                
                {r.is_system ? (
                  <button
                    type="button"
                    disabled
                    className="flex items-center justify-center gap-1.5 py-2 px-3 rounded-xl border border-slate-100 bg-slate-50 text-slate-300 text-xs font-bold cursor-not-allowed"
                    title="System roles are essential and cannot be deleted"
                  >
                    <Lock className="w-3.5 h-3.5" />
                    Locked
                  </button>
                ) : (
                  <button
                    type="button"
                    onClick={() => {
                      setDeleteError(null);
                      setDeletingRole(r);
                    }}
                    className="flex items-center justify-center gap-1.5 py-2 px-3 rounded-xl border border-slate-200 bg-white hover:bg-red-50 hover:border-red-200 hover:text-red-600 text-slate-600 text-xs font-bold transition shadow-2xs"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    Delete
                  </button>
                )}
              </div>
            </div>
          );
        })}
      </div>

      {filteredRoles.length === 0 && (
        <div className="bg-white rounded-3xl p-12 text-center border border-slate-200/80 shadow-2xs">
          <ShieldCheck className="w-12 h-12 text-slate-300 mx-auto mb-3" />
          <h3 className="text-base font-extrabold text-slate-800">No matching roles found</h3>
          <p className="text-xs text-slate-500 mt-1">
            Try adjusting your search query or department filter.
          </p>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: CREATE ROLE */}
      {/* ------------------------------------------------------------- */}
      {showAddModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                  <Plus className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900">Create New Role</h3>
                  <p className="text-2xs text-slate-400">Add institutional role and assign department</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShowAddModal(false)}
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl transition"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {addError && (
              <div className="mt-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-xl text-xs font-semibold flex items-center gap-2">
                <AlertTriangle className="w-4 h-4 shrink-0 text-red-500" />
                <span>{addError}</span>
              </div>
            )}

            <form onSubmit={handleSaveAdd} className="space-y-4 mt-4">
              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Role Title *
                </label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Lead Exercise Physiologist, Senior Biomechanist"
                  value={addForm.label}
                  onChange={e => setAddForm({ ...addForm, label: e.target.value })}
                  className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
                />
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Assigned Department *
                </label>
                <select
                  value={addForm.department_name}
                  onChange={e => setAddForm({ ...addForm, department_name: e.target.value })}
                  className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  {departmentsList.map(dept => (
                    <option key={dept.id} value={dept.name}>{dept.name} ({dept.code})</option>
                  ))}
                  <option value="Management & Administration">Management & Administration</option>
                  <option value="IT Infrastructure & Security">IT Infrastructure & Security</option>
                  <option value="General">General / Cross-Departmental</option>
                </select>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Role Emoji / Icon
                </label>
                <div className="flex items-center gap-2 flex-wrap mb-2">
                  {EMOJI_OPTIONS.slice(0, 10).map(em => (
                    <button
                      key={em}
                      type="button"
                      onClick={() => setAddForm({ ...addForm, icon: em })}
                      className={`w-8 h-8 rounded-lg text-base flex items-center justify-center border transition ${
                        addForm.icon === em ? 'border-blue-600 bg-blue-50 scale-110' : 'border-slate-200 hover:bg-slate-50'
                      }`}
                    >
                      {em}
                    </button>
                  ))}
                </div>
                <input
                  type="text"
                  placeholder="Or paste any custom emoji or icon symbol"
                  value={addForm.icon}
                  onChange={e => setAddForm({ ...addForm, icon: e.target.value })}
                  className="w-full px-3 py-1.5 border border-slate-200 rounded-xl text-xs font-medium"
                />
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Description / Responsibilities
                </label>
                <textarea
                  rows={2}
                  placeholder="Primary duties, clinical scope, and authority..."
                  value={addForm.description}
                  onChange={e => setAddForm({ ...addForm, description: e.target.value })}
                  className="w-full px-3.5 py-2 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                />
              </div>

              {/* Login Page Visibility Toggle */}
              <div className="p-3 bg-slate-50 rounded-xl border border-slate-100 flex items-center justify-between">
                <div>
                  <p className="text-xs font-bold text-slate-800">Show on Login Page</p>
                  <p className="text-3xs text-slate-500">Allow users to select this role in the "Login As" column</p>
                </div>
                <input
                  type="checkbox"
                  checked={addForm.show_in_login}
                  onChange={e => setAddForm({ ...addForm, show_in_login: e.target.checked })}
                  className="w-4 h-4 text-blue-600 rounded focus:ring-blue-500"
                />
              </div>

              <div className="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowAddModal(false)}
                  className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition"
                >
                  Create Role
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: EDIT ROLE */}
      {/* ------------------------------------------------------------- */}
      {editingRole && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center justify-between pb-4 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                  <Edit2 className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="font-extrabold text-base text-slate-900">Edit Role</h3>
                  <p className="text-2xs text-slate-400 font-mono">ID: {editingRole.id}</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setEditingRole(null)}
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-xl transition"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {editError && (
              <div className="mt-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-xl text-xs font-semibold flex items-center gap-2">
                <AlertTriangle className="w-4 h-4 shrink-0 text-red-500" />
                <span>{editError}</span>
              </div>
            )}

            <form onSubmit={handleSaveEdit} className="space-y-4 mt-4">
              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Role Title *
                </label>
                <input
                  type="text"
                  required
                  value={editForm.label}
                  onChange={e => setEditForm({ ...editForm, label: e.target.value })}
                  className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
                />
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Assigned Department *
                </label>
                <select
                  value={editForm.department_name}
                  onChange={e => setEditForm({ ...editForm, department_name: e.target.value })}
                  className="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  {departmentsList.map(dept => (
                    <option key={dept.id} value={dept.name}>{dept.name} ({dept.code})</option>
                  ))}
                  <option value="Management & Administration">Management & Administration</option>
                  <option value="IT Infrastructure & Security">IT Infrastructure & Security</option>
                  <option value="General">General / Cross-Departmental</option>
                </select>
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Role Emoji / Icon
                </label>
                <div className="flex items-center gap-2 flex-wrap mb-2">
                  {EMOJI_OPTIONS.slice(0, 10).map(em => (
                    <button
                      key={em}
                      type="button"
                      onClick={() => setEditForm({ ...editForm, icon: em })}
                      className={`w-8 h-8 rounded-lg text-base flex items-center justify-center border transition ${
                        editForm.icon === em ? 'border-blue-600 bg-blue-50 scale-110' : 'border-slate-200 hover:bg-slate-50'
                      }`}
                    >
                      {em}
                    </button>
                  ))}
                </div>
                <input
                  type="text"
                  value={editForm.icon}
                  onChange={e => setEditForm({ ...editForm, icon: e.target.value })}
                  className="w-full px-3 py-1.5 border border-slate-200 rounded-xl text-xs font-medium"
                />
              </div>

              <div>
                <label className="block text-3xs font-extrabold uppercase text-slate-400 mb-1">
                  Description
                </label>
                <textarea
                  rows={2}
                  value={editForm.description}
                  onChange={e => setEditForm({ ...editForm, description: e.target.value })}
                  className="w-full px-3.5 py-2 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div className="p-3 bg-slate-50 rounded-xl border border-slate-100 flex items-center justify-between">
                  <div>
                    <p className="text-xs font-bold text-slate-800">Login Page</p>
                    <p className="text-3xs text-slate-400">Visible on login</p>
                  </div>
                  <input
                    type="checkbox"
                    checked={editForm.show_in_login}
                    onChange={e => setEditForm({ ...editForm, show_in_login: e.target.checked })}
                    className="w-4 h-4 text-blue-600 rounded focus:ring-blue-500"
                  />
                </div>

                <div className="p-3 bg-slate-50 rounded-xl border border-slate-100 flex items-center justify-between">
                  <div>
                    <p className="text-xs font-bold text-slate-800">Active Status</p>
                    <p className="text-3xs text-slate-400">Enable role</p>
                  </div>
                  <input
                    type="checkbox"
                    checked={editForm.is_active}
                    onChange={e => setEditForm({ ...editForm, is_active: e.target.checked })}
                    className="w-4 h-4 text-emerald-600 rounded focus:ring-emerald-500"
                  />
                </div>
              </div>

              <div className="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setEditingRole(null)}
                  className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 bg-[#005af5] hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-sm transition"
                >
                  Save Changes
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* ------------------------------------------------------------- */}
      {/* MODAL: DELETE ROLE */}
      {/* ------------------------------------------------------------- */}
      {deletingRole && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 animate-scale-up">
            <div className="flex items-center gap-3 text-red-600 mb-3">
              <div className="w-10 h-10 rounded-2xl bg-red-50 flex items-center justify-center border border-red-100">
                <AlertTriangle className="w-5 h-5 text-red-600" />
              </div>
              <div>
                <h3 className="font-extrabold text-base text-slate-900">Delete Role</h3>
                <p className="text-2xs text-slate-400">Irreversible action</p>
              </div>
            </div>

            <p className="text-xs text-slate-600 mt-2">
              Are you sure you want to permanently delete the role:
            </p>

            <div className="my-3 p-3 bg-red-50/60 rounded-xl border border-red-100 space-y-1">
              <p className="text-xs font-black text-slate-900 flex items-center gap-2">
                <span>{deletingRole.icon || '💼'}</span>
                <span>{deletingRole.label}</span>
              </p>
              <p className="text-2xs text-slate-500">
                Department: {deletingRole.department_name || 'General'}
              </p>
            </div>

            <p className="text-2xs text-slate-500 leading-relaxed">
              This role will also be removed from the department assignment and login screen.
            </p>

            {deleteError && (
              <div className="mt-3 p-2.5 bg-red-100 text-red-800 rounded-xl text-xs font-bold">
                {deleteError}
              </div>
            )}

            <div className="flex items-center justify-end gap-2.5 mt-5 pt-4 border-t border-slate-100">
              <button
                type="button"
                onClick={() => {
                  setDeletingRole(null);
                  setDeleteError(null);
                }}
                className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={handleConfirmDelete}
                className="px-5 py-2 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-bold shadow-sm transition flex items-center gap-1.5"
              >
                <Trash2 className="w-3.5 h-3.5" />
                Yes, Delete Role
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

