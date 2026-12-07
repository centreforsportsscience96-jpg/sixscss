import React, { useState, useEffect, useMemo } from 'react';
import { useAuth } from '../context/AuthContext';
import { 
  ArrowLeft, 
  Lock, 
  ArrowRight, 
  Eye, 
  EyeOff, 
  CheckCircle, 
  Info,
  ShieldAlert,
  Sparkles,
  ClipboardList,
  UserPlus,
  Copy,
  Check,
  ExternalLink,
  Building2
} from 'lucide-react';
import { JoiningInformationFormView } from './JoiningInformationFormView';
import { PublicRegistrationFormView } from './PublicRegistrationFormView';

interface RoleOption {
  id: string;
  label: string;
  icon: string;
  iconBg: string;
  iconColor: string;
  description: string;
  title?: string;
  department_name?: string;
}

const ROLE_OPTIONS: RoleOption[] = [
  {
    id: 'Super Admin',
    label: 'Super Admin',
    icon: '⚡',
    iconBg: 'bg-purple-100/80',
    iconColor: 'text-purple-600',
    description: 'Full System Control'
  },
  {
    id: 'Director',
    label: 'Director',
    icon: '🏛️',
    iconBg: 'bg-indigo-100/80',
    iconColor: 'text-indigo-700',
    description: 'Executive oversight',
    title: 'Log in to Director dashboard'
  },
  {
    id: 'IT Support',
    label: 'IT Support',
    icon: '⚙',
    iconBg: 'bg-slate-100/80',
    iconColor: 'text-slate-600',
    description: 'IT Control Panel & Joining Form',
    title: 'Log in to IT Control Panel'
  },
  {
    id: 'Admin/Frontdesk',
    label: 'Admin/Frontdesk',
    icon: '🛡️',
    iconBg: 'bg-blue-100/80',
    iconColor: 'text-blue-600',
    description: 'Management Dashboard'
  },
  {
    id: 'Accountant',
    label: 'Accountant',
    icon: '💰',
    iconBg: 'bg-emerald-100/80',
    iconColor: 'text-emerald-600',
    description: 'Financial Dashboard'
  },
  {
    id: 'Specialist',
    label: 'Specialist',
    icon: '🩺',
    iconBg: 'bg-green-100/80',
    iconColor: 'text-green-600',
    description: 'Physio, Nutrition & Science'
  },
  {
    id: 'Centre Head',
    label: 'Centre Head',
    icon: '🏛️',
    iconBg: 'bg-violet-100/80',
    iconColor: 'text-violet-700',
    description: 'Multi-department oversight & approvals'
  },
  {
    id: 'Interns',
    label: 'Intern',
    icon: '🎓',
    iconBg: 'bg-yellow-100/80',
    iconColor: 'text-yellow-600',
    description: 'Learning & Reports'
  },
  {
    id: 'Coach',
    label: 'Coach',
    icon: '🎯',
    iconBg: 'bg-sky-100/80',
    iconColor: 'text-sky-600',
    description: 'Coach / Trainer email & dashboard'
  },
  {
    id: 'College/Company',
    label: 'College / Company',
    icon: '🏫',
    iconBg: 'bg-cyan-100/80',
    iconColor: 'text-cyan-600',
    description: 'Internship coordinator & organization'
  },
  {
    id: 'Athlete',
    label: 'Athlete',
    icon: '🏃',
    iconBg: 'bg-rose-100/80',
    iconColor: 'text-rose-600',
    description: 'My Performance Data'
  },
  {
    id: 'Visitor',
    label: 'Visitor',
    icon: '👤',
    iconBg: 'bg-emerald-100/80',
    iconColor: 'text-emerald-600',
    description: 'Visit & Reports'
  }
];

export interface LoginViewProps {
  onBackToHome?: () => void;
}

export const LoginView: React.FC<LoginViewProps> = ({ onBackToHome }) => {
  const { loginWithCredentials, rolesList } = useAuth();
  
  const [selectedRole, setSelectedRole] = useState<string | null>(null);
  const [selectedDeptFilter, setSelectedDeptFilter] = useState('All');

  // Available roles dynamically derived from AuthContext / created by IT Support
  const availableRoles: RoleOption[] = useMemo(() => {
    const list = rolesList && rolesList.length > 0 ? rolesList : ROLE_OPTIONS;
    return list
      .filter((r: any) => r.is_active !== false && r.show_in_login !== false)
      .map((r: any) => ({
        id: r.id,
        label: r.label || r.id,
        icon: r.icon || '💼',
        iconBg: r.iconBg || 'bg-blue-100/80',
        iconColor: r.iconColor || 'text-blue-600',
        description: r.description || `Access workspace for ${r.label || r.id}`,
        title: r.title || `Log in as ${r.label || r.id}`,
        department_name: r.department_name
      }));
  }, [rolesList]);

  // Unique departments for filter tabs on login
  const departmentsOnLogin = useMemo(() => {
    const set = new Set<string>();
    availableRoles.forEach(r => {
      if (r.department_name) set.add(r.department_name);
    });
    return Array.from(set);
  }, [availableRoles]);

  const filteredRolesOnLogin = useMemo(() => {
    if (selectedDeptFilter === 'All') return availableRoles;
    return availableRoles.filter(r => r.department_name === selectedDeptFilter);
  }, [availableRoles, selectedDeptFilter]);

  const selectedRoleObj = useMemo(() => {
    return availableRoles.find(r => r.id === selectedRole);
  }, [availableRoles, selectedRole]);
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [college, setCollege] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  
  const [isLoading, setIsLoading] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [isShaking, setIsShaking] = useState(false);
  const [showHelpModal, setShowHelpModal] = useState(false);
  const [showJoiningForm, setShowJoiningForm] = useState(() => {
    return typeof window !== 'undefined' && (
      window.location.hash === '#join' || 
      window.location.hash === '#joining-form' ||
      window.location.hash === '#joining'
    );
  });
  const [showRegistrationForm, setShowRegistrationForm] = useState(() => {
    return typeof window !== 'undefined' && (
      window.location.hash === '#register' || 
      window.location.hash === '#registration' ||
      window.location.hash === '#registration-form'
    );
  });
  const [copiedJoin, setCopiedJoin] = useState(false);
  const [copiedReg, setCopiedReg] = useState(false);

  useEffect(() => {
    const handleHashChange = () => {
      const hash = window.location.hash.toLowerCase();
      if (hash === '#join' || hash === '#joining-form' || hash === '#joining') {
        setShowJoiningForm(true);
        setShowRegistrationForm(false);
      } else if (hash === '#register' || hash === '#registration' || hash === '#registration-form') {
        setShowRegistrationForm(true);
        setShowJoiningForm(false);
      }
    };
    window.addEventListener('hashchange', handleHashChange);
    return () => window.removeEventListener('hashchange', handleHashChange);
  }, []);

  const handleCopyLink = (type: 'join' | 'register') => {
    const url = typeof window !== 'undefined' 
      ? `${window.location.origin}${window.location.pathname}#${type}`
      : `#${type}`;
    navigator.clipboard.writeText(url);
    if (type === 'join') {
      setCopiedJoin(true);
      setTimeout(() => setCopiedJoin(false), 2000);
    } else {
      setCopiedReg(true);
      setTimeout(() => setCopiedReg(false), 2000);
    }
  };

  const handleRoleSelect = (roleId: string) => {
    setSelectedRole(roleId);
    setErrorMessage('');
    
    // Autofill only when clicking IT Support; clear IT autofill when selecting any other role
    if (roleId === 'IT Support') {
      if (!username) {
        setUsername('itsupport@css.com');
        setPassword('qwerty123');
      }
    } else if (username.trim().toLowerCase() === 'itsupport@css.com') {
      setUsername('');
      setPassword('');
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedRole) return;

    if (!username.trim() || !password.trim()) {
      triggerError('Please enter both username/email and password.');
      return;
    }

    setIsLoading(true);
    setErrorMessage('');

    try {
      const res = await loginWithCredentials(username, password, selectedRole, college);
      if (!res.success) {
        triggerError(res.message || 'Invalid credentials. Please try again.');
        setPassword('');
      }
    } catch (err: any) {
      triggerError(err.message || 'Authentication error. Please try again.');
    } finally {
      setIsLoading(false);
    }
  };

  const triggerError = (msg: string) => {
    setErrorMessage(msg);
    setIsShaking(true);
    setTimeout(() => setIsShaking(false), 600);
  };

  return (
    <div className="bg-gradient-to-br from-[#f2f7fc] via-[#e2ecf9] to-[#d6e4f6] text-[#0a192f] min-h-screen flex items-start lg:items-center justify-center p-4 md:p-8 relative overflow-x-hidden font-sans">
      
      {/* Decorative ambient background blobs (exact replica of legacy login.html) */}
      <div className="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-gradient-to-br from-blue-300 to-[#005af5] opacity-[0.15] blur-[100px] pointer-events-none" />
      <div className="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-gradient-to-tl from-[#005af5] to-purple-400 opacity-[0.12] blur-[100px] pointer-events-none" />

      {/* Main Glassmorphism Card */}
      <div className="bg-white/50 backdrop-blur-2xl p-6 md:p-8 lg:p-10 rounded-[2rem] lg:rounded-[2.5rem] shadow-[0_20px_50px_-15px_rgba(0,90,245,0.1)] w-full max-w-5xl flex flex-col lg:flex-row gap-8 lg:gap-10 border border-white/60 relative z-10 my-auto">
        
        {/* Left Column: Role Selection List */}
        <div className="w-full lg:w-1/2 flex flex-col h-full flex-shrink-0">
          <div className="mb-6 md:mb-8">
            <div className="flex items-center justify-between mb-4 gap-2 flex-wrap">
              <button
                type="button"
                onClick={() => {
                  setSelectedRole(null);
                  setErrorMessage('');
                  onBackToHome?.();
                }}
                className="text-sm text-[#4b5563] font-semibold hover:text-[#005af5] flex items-center gap-1.5 transition-colors px-3 py-1.5 bg-gray-100/80 hover:bg-gray-200/80 rounded-full"
              >
                <ArrowLeft className="w-4 h-4" /> Back to Home
              </button>
              
              <div className="flex items-center gap-2 flex-wrap">
                <button
                  type="button"
                  onClick={() => setShowJoiningForm(true)}
                  className="text-xs font-bold text-emerald-700 hover:text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/70 px-3 py-1.5 rounded-full flex items-center gap-1.5 transition shadow-2xs"
                  title="New staff, doctor or intern? Fill your official joining information form"
                >
                  <ClipboardList className="w-3.5 h-3.5 text-emerald-600" />
                  <span>Joining Form</span>
                </button>

                <button
                  type="button"
                  onClick={() => setShowRegistrationForm(true)}
                  className="text-xs font-bold text-blue-700 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 border border-blue-200/70 px-3 py-1.5 rounded-full flex items-center gap-1.5 transition shadow-2xs"
                  title="Athletes & Patients? Fill public registration form"
                >
                  <UserPlus className="w-3.5 h-3.5 text-blue-600" />
                  <span>Registration</span>
                </button>

                <button
                  onClick={() => setShowHelpModal(true)}
                  className="text-xs font-bold text-slate-600 hover:text-slate-800 bg-slate-100 hover:bg-slate-200/80 border border-slate-200 px-2.5 py-1.5 rounded-full flex items-center gap-1 transition"
                  title="View Role & Login Guide"
                >
                  <Info className="w-3.5 h-3.5" /> Guide
                </button>
              </div>
            </div>
            
            <h2 className="text-3xl md:text-4xl font-extrabold tracking-tight text-[#0a192f]">Welcome Back</h2>
            <p className="text-[#4b5563] text-sm mt-2 font-medium">Choose your account type to continue.</p>
          </div>

          {/* Department Filter Tabs */}
          {departmentsOnLogin.length > 0 && (
            <div className="flex items-center gap-1.5 overflow-x-auto pb-2.5 mb-3 no-scrollbar">
              <button
                type="button"
                onClick={() => setSelectedDeptFilter('All')}
                className={`px-3 py-1 rounded-full text-xs font-bold transition shrink-0 ${
                  selectedDeptFilter === 'All'
                    ? 'bg-[#005af5] text-white shadow-xs'
                    : 'bg-white/70 text-slate-600 hover:bg-white hover:text-slate-900 border border-slate-200/70'
                }`}
              >
                All Roles ({availableRoles.length})
              </button>
              {departmentsOnLogin.map((dept) => {
                const count = availableRoles.filter(r => r.department_name === dept).length;
                const isSelected = selectedDeptFilter === dept;
                return (
                  <button
                    key={dept}
                    type="button"
                    onClick={() => setSelectedDeptFilter(dept)}
                    className={`px-3 py-1 rounded-full text-xs font-bold transition shrink-0 flex items-center gap-1.5 ${
                      isSelected
                        ? 'bg-[#005af5] text-white shadow-xs'
                        : 'bg-white/70 text-slate-600 hover:bg-white hover:text-slate-900 border border-slate-200/70'
                    }`}
                  >
                    <span className="truncate max-w-[130px]">{dept}</span>
                    <span className={`text-[10px] px-1.5 py-0.2 rounded-full font-black ${
                      isSelected ? 'bg-blue-400/40 text-white' : 'bg-slate-200/70 text-slate-700'
                    }`}>
                      {count}
                    </span>
                  </button>
                );
              })}
            </div>
          )}

          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-3 lg:max-h-[500px] overflow-y-visible lg:overflow-y-auto lg:pr-3 custom-scrollbar">
            {filteredRolesOnLogin.length === 0 ? (
              <div className="text-center py-8 bg-white/40 rounded-2xl border border-dashed border-slate-300">
                <p className="text-xs font-semibold text-slate-500">No roles found under this department filter.</p>
                <button
                  type="button"
                  onClick={() => setSelectedDeptFilter('All')}
                  className="mt-2 text-xs font-bold text-blue-600 hover:underline"
                >
                  Show all roles
                </button>
              </div>
            ) : (
              filteredRolesOnLogin.map((item) => {
                const isSelected = selectedRole === item.id;
                return (
                  <div
                    key={item.id}
                    onClick={() => handleRoleSelect(item.id)}
                    title={item.title}
                    className={`role-card p-4 rounded-2xl border transition-all duration-300 flex items-center gap-4 group cursor-pointer ${
                      isSelected
                        ? 'border-[#005af5] bg-[#f2f7fc] shadow-[0_0_0_2px_rgba(0,90,245,0.2)]'
                        : 'border-white/50 bg-white/40 backdrop-blur-sm shadow-[0_4px_12px_rgba(0,0,0,0.02)] hover:border-[#005af5] hover:bg-white hover:-translate-y-0.5 hover:shadow-[0_10px_25px_-5px_rgba(0,90,245,0.1)]'
                    }`}
                  >
                    <div
                      className={`w-12 h-12 rounded-xl flex items-center justify-center text-xl shadow-xs group-hover:scale-110 transition-transform ${item.iconBg} ${item.iconColor}`}
                    >
                      {item.icon}
                    </div>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center justify-between gap-1.5">
                        <div className="font-bold text-[1.05rem] text-[#0a192f] truncate">{item.label}</div>
                        <div className="flex items-center gap-1.5 shrink-0">
                          {item.department_name && (
                            <span 
                              className="text-[10px] font-bold text-blue-700 bg-blue-50/90 border border-blue-200/70 px-2 py-0.5 rounded-md truncate max-w-[130px]" 
                              title={`Department: ${item.department_name}`}
                            >
                              {item.department_name}
                            </span>
                          )}
                          {item.id === 'IT Support' && (
                            <span className="text-[10px] uppercase font-black bg-blue-600 text-white px-2 py-0.5 rounded-full tracking-wider">
                              Master
                            </span>
                          )}
                        </div>
                      </div>
                      <div className="text-xs text-gray-500 font-medium truncate">{item.description}</div>
                    </div>
                  </div>
                );
              })
            )}
          </div>

          {/* Public Shareable Forms Section */}
          <div className="mt-4 space-y-2.5">
            {/* 1. Joining Information Form */}
            <div className="p-3.5 rounded-2xl bg-gradient-to-r from-emerald-50 via-teal-50 to-blue-50 border border-emerald-200/70 shadow-2xs flex items-center justify-between gap-3">
              <div className="flex items-center gap-3 min-w-0">
                <div className="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold shadow-xs flex-shrink-0">
                  <ClipboardList className="w-5 h-5" />
                </div>
                <div className="min-w-0">
                  <h4 className="text-xs font-bold text-slate-900 truncate">Staff / Intern Joining Form</h4>
                  <p className="text-[11px] text-slate-500 font-medium truncate">Self-service onboarding form for IT login.</p>
                </div>
              </div>
              <div className="flex items-center gap-1.5 flex-shrink-0">
                <button
                  type="button"
                  onClick={() => handleCopyLink('join')}
                  className="p-2 bg-white hover:bg-emerald-50 text-slate-600 hover:text-emerald-700 border border-slate-200 rounded-xl transition shadow-2xs"
                  title="Copy shareable joining link"
                >
                  {copiedJoin ? <Check className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4" />}
                </button>
                <button
                  type="button"
                  onClick={() => setShowJoiningForm(true)}
                  className="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-xs transition flex items-center gap-1"
                >
                  <span>Fill Form</span>
                  <ArrowRight className="w-3 h-3" />
                </button>
              </div>
            </div>

            {/* 2. Public Registration Form */}
            <div className="p-3.5 rounded-2xl bg-gradient-to-r from-blue-50 via-indigo-50 to-purple-50 border border-blue-200/70 shadow-2xs flex items-center justify-between gap-3">
              <div className="flex items-center gap-3 min-w-0">
                <div className="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center font-bold shadow-xs flex-shrink-0">
                  <UserPlus className="w-5 h-5" />
                </div>
                <div className="min-w-0">
                  <h4 className="text-xs font-bold text-slate-900 truncate">Athlete &amp; Visitor Registration</h4>
                  <p className="text-[11px] text-slate-500 font-medium truncate">Public registration gateway for consultations.</p>
                </div>
              </div>
              <div className="flex items-center gap-1.5 flex-shrink-0">
                <button
                  type="button"
                  onClick={() => handleCopyLink('register')}
                  className="p-2 bg-white hover:bg-blue-50 text-slate-600 hover:text-blue-700 border border-slate-200 rounded-xl transition shadow-2xs"
                  title="Copy shareable registration link"
                >
                  {copiedReg ? <Check className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4" />}
                </button>
                <button
                  type="button"
                  onClick={() => setShowRegistrationForm(true)}
                  className="px-3 py-2 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl shadow-xs transition flex items-center gap-1"
                >
                  <span>Register</span>
                  <ArrowRight className="w-3 h-3" />
                </button>
              </div>
            </div>
          </div>
        </div>

        {/* Right Column: Dynamic Login Panel */}
        <div
          id="login-panel"
          className="w-full lg:w-1/2 flex flex-col justify-center bg-gradient-to-b from-white/60 to-white/20 backdrop-blur-md rounded-[2rem] p-6 lg:p-10 border border-white/70 shadow-[0_10px_40px_-10px_rgba(0,0,0,0.05)] relative overflow-hidden min-h-[440px] lg:h-auto transition-all duration-300 flex-shrink-0"
        >
          {!selectedRole ? (
            /* Placeholder when no role is picked yet */
            <div className="text-center text-gray-400 py-12 flex flex-col items-center h-full justify-center opacity-80">
              <div className="w-20 h-20 bg-white/70 rounded-2xl shadow-[0_8px_30px_rgb(0,0,0,0.04)] border border-white flex items-center justify-center mb-6 backdrop-blur-sm">
                <svg className="w-10 h-10 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122" />
                </svg>
              </div>
              <p className="text-[1.05rem] font-medium text-[#4b5563] leading-relaxed">
                Select your role from the list <br />to access your secure login.
              </p>
              <div className="mt-6 flex items-center gap-2 text-xs font-semibold text-blue-600 bg-blue-50/80 px-3.5 py-1.5 rounded-full border border-blue-200/50">
                <Sparkles className="w-3.5 h-3.5" />
                IT Support manages all user accounts
              </div>
            </div>
          ) : (
            /* Active Form when a role is selected */
            <form onSubmit={handleSubmit} className="space-y-6 relative z-10 w-full animate-in fade-in duration-300">
              <div className="border-b border-gray-200 pb-5 mb-6 text-center">
                <div className="w-16 h-16 bg-white rounded-2xl shadow-xs border border-gray-100 flex items-center justify-center mx-auto mb-4">
                  <Lock className="w-8 h-8 text-[#005af5]" />
                </div>
                <p className="text-gray-400 text-xs uppercase tracking-widest font-extrabold mb-1">Logging in as</p>
                <h3 className="text-2xl font-extrabold text-[#005af5]">{selectedRole}</h3>
                
                {selectedRoleObj?.department_name && (
                  <div className="mt-1.5 inline-flex items-center gap-1.5 px-3 py-1 bg-slate-100/90 text-slate-700 text-xs font-semibold rounded-full border border-slate-200">
                    <Building2 className="w-3.5 h-3.5 text-blue-600" />
                    <span>{selectedRoleObj.department_name}</span>
                  </div>
                )}
                
                {selectedRole === 'IT Support' && (
                  <div className="mt-2 inline-flex items-center gap-1.5 px-3 py-1 bg-blue-50 text-blue-700 text-xs font-semibold rounded-full border border-blue-100">
                    <ShieldAlert className="w-3.5 h-3.5 text-blue-600" />
                    <span>Master IT Administrator Login</span>
                  </div>
                )}
              </div>

              <div className="space-y-4">
                <div>
                  <label className="block text-sm font-bold text-[#4b5563] mb-2 uppercase tracking-wide text-[0.7rem]">
                    Username / Email ID
                  </label>
                  <input
                    required
                    type="text"
                    value={username}
                    onChange={(e) => setUsername(e.target.value)}
                    className="w-full bg-white/50 backdrop-blur-md border border-white/60 shadow-[0_4px_16px_rgba(0,0,0,0.02)] rounded-xl px-5 py-4 text-[#0a192f] font-medium placeholder-gray-400 focus:bg-white/80 focus:border-[#005af5] focus:ring-4 focus:ring-blue-500/10 outline-none transition-all"
                    placeholder={selectedRole === 'IT Support' ? 'itsupport@css.com' : 'Enter your username or email'}
                  />
                </div>

                <div>
                  <label className="block text-sm font-bold text-[#4b5563] mb-2 uppercase tracking-wide text-[0.7rem]">
                    Password
                  </label>
                  <div className="relative">
                    <input
                      required
                      type={showPassword ? 'text' : 'password'}
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      className="w-full bg-white/50 backdrop-blur-md border border-white/60 shadow-[0_4px_16px_rgba(0,0,0,0.02)] rounded-xl px-5 py-4 text-[#0a192f] font-medium placeholder-gray-400 focus:bg-white/80 focus:border-[#005af5] focus:ring-4 focus:ring-blue-500/10 outline-none transition-all pr-12"
                      placeholder="••••••••"
                    />
                    <button
                      type="button"
                      onClick={() => setShowPassword(!showPassword)}
                      className="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 hover:text-slate-600 transition"
                    >
                      {showPassword ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
                    </button>
                  </div>
                </div>

                {selectedRole === 'College/Company' && (
                  <div className="space-y-2">
                    <label className="block text-sm font-bold text-[#4b5563] mb-2 uppercase tracking-wide text-[0.7rem]">
                      College / Institution
                    </label>
                    <input
                      type="text"
                      value={college}
                      onChange={(e) => setCollege(e.target.value)}
                      className="w-full bg-white/50 backdrop-blur-md border border-white/60 shadow-[0_4px_16px_rgba(0,0,0,0.02)] rounded-xl px-5 py-4 text-[#0a192f] font-medium placeholder-gray-400 focus:bg-white/80 focus:border-[#005af5] focus:ring-4 focus:ring-blue-500/10 outline-none transition-all"
                      placeholder="e.g. Hosmat College of Physiotherapy"
                    />
                    <p className="text-xs text-slate-500 leading-relaxed">
                      If your coordinator email is the same for more than one college, enter your college name here.
                    </p>
                  </div>
                )}
              </div>

              {/* Submit Button */}
              <div className="pt-2">
                <button
                  type="submit"
                  disabled={isLoading}
                  className={`w-full bg-gradient-to-r from-[#005af5] to-blue-600 hover:to-blue-500 text-white font-bold py-4 rounded-xl transition-all shadow-lg shadow-blue-500/30 flex items-center justify-center gap-2 group ${
                    isLoading ? 'opacity-75 cursor-not-allowed' : ''
                  }`}
                >
                  {isLoading ? (
                    <>
                      <div className="w-5 h-5 border-2 border-white border-t-transparent rounded-full animate-spin" />
                      <span>Authenticating...</span>
                    </>
                  ) : (
                    <>
                      <span>Access Dashboard</span>
                      <ArrowRight className="w-5 h-5 group-hover:translate-x-1 transition-transform" />
                    </>
                  )}
                </button>
              </div>

              {/* Error Notification */}
              {errorMessage && (
                <div
                  className={`p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold text-center ${
                    isShaking ? 'shake' : ''
                  }`}
                >
                  {errorMessage}
                </div>
              )}

              <div className="text-center mt-4">
                <a
                  href="#forgot"
                  onClick={(e) => {
                    e.preventDefault();
                    alert('Please contact the IT Support team (itsupport@css.com) to reset your account password.');
                  }}
                  className="text-sm font-medium text-gray-400 hover:text-[#005af5] transition-colors"
                >
                  Forgot your password?
                </a>
              </div>
            </form>
          )}
        </div>
      </div>

      {/* Credentials Guide Modal */}
      {showHelpModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4 animate-in fade-in">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-100 space-y-4">
            <div className="flex items-center justify-between border-b pb-3">
              <h3 className="text-base font-extrabold text-slate-900 flex items-center gap-2">
                <Lock className="w-5 h-5 text-blue-600" />
                Role-Based Authentication Guide
              </h3>
              <button
                onClick={() => setShowHelpModal(false)}
                className="text-slate-400 hover:text-slate-700 text-xl font-bold"
              >
                ✕
              </button>
            </div>

            <div className="space-y-3 text-xs text-slate-600 leading-relaxed">
              <div className="p-3 bg-blue-50 rounded-xl border border-blue-200/60 space-y-1">
                <p className="font-bold text-blue-900 text-sm flex items-center gap-1.5">
                  <CheckCircle className="w-4 h-4 text-blue-600" /> IT Support Master Login (.env):
                </p>
                <p><span className="font-semibold text-slate-700">Username:</span> <code className="bg-white px-2 py-0.5 rounded font-mono text-blue-800">itsupport@css.com</code></p>
                <p><span className="font-semibold text-slate-700">Password:</span> <code className="bg-white px-2 py-0.5 rounded font-mono text-blue-800">qwerty123</code></p>
                <p className="text-2xs text-blue-700 mt-1">
                  Once logged into IT Support, you can open <strong>User &amp; Access Matrix</strong> to create new users for any role (Physio, Admin, Centre Head, Coach, Athlete, etc.).
                </p>
              </div>

              <div className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                <p className="font-bold text-slate-800">Pre-Configured Demo Accounts:</p>
                <ul className="list-disc list-inside space-y-0.5 text-slate-600 text-2xs">
                  <li><strong>Specialist:</strong> <code>dr.arunkumar</code> / <code>password123</code></li>
                  <li><strong>Admin/Frontdesk:</strong> <code>frontdesk</code> / <code>password123</code></li>
                  <li><strong>Centre Head:</strong> <code>centre.head</code> / <code>password123</code></li>
                  <li><strong>Super Admin:</strong> <code>superadmin</code> / <code>password123</code></li>
                  <li><strong>Coach:</strong> <code>coach.vikram</code> / <code>password123</code></li>
                  <li><strong>Accountant:</strong> <code>accountant</code> / <code>password123</code></li>
                </ul>
              </div>
            </div>

            <div className="pt-2 text-right">
              <button
                onClick={() => setShowHelpModal(false)}
                className="px-4 py-2 bg-slate-900 text-white rounded-xl text-xs font-bold hover:bg-black transition"
              >
                Got It
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Public Joining Information Form Overlay */}
      {showJoiningForm && (
        <div className="fixed inset-0 z-50 overflow-y-auto bg-slate-950/70 backdrop-blur-md p-3 sm:p-6 md:p-8 flex items-start justify-center animate-in fade-in">
          <div className="max-w-4xl w-full my-auto">
            <JoiningInformationFormView 
              onClose={() => {
                setShowJoiningForm(false);
                if (window.location.hash.toLowerCase().includes('join')) {
                  window.history.pushState('', document.title, window.location.pathname + window.location.search);
                }
              }}
              onSuccess={() => {
                if (window.location.hash.toLowerCase().includes('join')) {
                  window.history.pushState('', document.title, window.location.pathname + window.location.search);
                }
              }}
            />
          </div>
        </div>
      )}

      {/* Public Registration Gateway Overlay */}
      {showRegistrationForm && (
        <div className="fixed inset-0 z-50 overflow-y-auto bg-slate-950/70 backdrop-blur-md p-3 sm:p-6 md:p-8 flex items-start justify-center animate-in fade-in">
          <div className="max-w-4xl w-full my-auto">
            <PublicRegistrationFormView 
              onClose={() => {
                setShowRegistrationForm(false);
                if (window.location.hash.toLowerCase().includes('register')) {
                  window.history.pushState('', document.title, window.location.pathname + window.location.search);
                }
              }}
              onSuccess={() => {
                if (window.location.hash.toLowerCase().includes('register')) {
                  window.history.pushState('', document.title, window.location.pathname + window.location.search);
                }
              }}
            />
          </div>
        </div>
      )}
    </div>
  );
};

