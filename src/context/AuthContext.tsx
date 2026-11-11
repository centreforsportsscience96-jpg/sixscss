import React, { createContext, useContext, useState, useEffect } from 'react';
import { UserRole, UserProfile, Branch } from '../types';
import { supabase, isSupabaseConfigured, DEMO_STAFF, DEMO_BRANCHES } from '../lib/supabase';

interface AuthContextType {
  user: UserProfile | null;
  role: UserRole;
  setRole: (role: UserRole) => void;
  activeBranch: Branch;
  setActiveBranch: (branch: Branch) => void;
  branchesList: Branch[];
  branches: Branch[];
  addBranch: (branch: Branch) => void;
  isSupabaseConnected: boolean;
  login: (email: string, role?: UserRole) => void;
  logout: () => void;
  rolesList: UserRole[];
}

const DEFAULT_USER: UserProfile = {
  id: 'usr-demo-001',
  email: 'admin@sixscss.com',
  full_name: 'Dr. Arunkumar',
  role: 'Admin',
  phone: '+91 98401 23456',
  department_name: 'Centre Administration',
  branch_id: 1,
  branch_name: 'Bengaluru - Main High Performance Centre'
};

const ROLES_LIST: UserRole[] = [
  'Admin',
  'Specialist',
  'Centre Head',
  'Super Admin',
  'Director',
  'Accountant',
  'Intern Coordinator',
  'Interns',
  'Coach',
  'Athlete',
  'IT Support'
];

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [user, setUser] = useState<UserProfile | null>(() => {
    try {
      const saved = localStorage.getItem('sixs_user');
      if (!saved || saved === 'undefined' || saved === 'null') return DEFAULT_USER;
      const parsed = JSON.parse(saved);
      return (parsed && typeof parsed === 'object' && parsed.full_name) ? parsed : DEFAULT_USER;
    } catch (e) {
      console.warn('Recovered from invalid cached user in localStorage:', e);
      return DEFAULT_USER;
    }
  });

  const [branchesList, setBranchesList] = useState<Branch[]>(DEMO_BRANCHES);
  const [activeBranch, setActiveBranch] = useState<Branch>(() => {
    try {
      const savedBranchId = localStorage.getItem('sixs_branch_id');
      const found = DEMO_BRANCHES.find(b => b.id === Number(savedBranchId));
      return found || DEMO_BRANCHES[0] || {
        id: 1,
        branch_code: 'BLR-CENTRAL',
        name: 'Bengaluru - Main High Performance Centre',
        city: 'Bengaluru',
        state: 'Karnataka',
        address: 'Kanteerava Sports Complex',
        is_active: true
      };
    } catch (e) {
      console.warn('Recovered from invalid cached branch in localStorage:', e);
      return DEMO_BRANCHES[0];
    }
  });

  const addBranch = (branch: Branch) => {
    setBranchesList(prev => [branch, ...prev]);
  };

  const [role, setRoleState] = useState<UserRole>(() => {
    return user?.role || 'Admin';
  });

  const [isSupabaseConnected, setIsSupabaseConnected] = useState<boolean>(isSupabaseConfigured);

  useEffect(() => {
    if (user) {
      localStorage.setItem('sixs_user', JSON.stringify(user));
    } else {
      localStorage.removeItem('sixs_user');
    }
  }, [user]);

  useEffect(() => {
    if (activeBranch) {
      localStorage.setItem('sixs_branch_id', String(activeBranch.id));
    }
  }, [activeBranch]);

  const setRole = (newRole: UserRole) => {
    setRoleState(newRole);
    if (user) {
      const updated = { ...user, role: newRole };
      // Customize default user display based on role
      if (newRole === 'Specialist') {
        updated.full_name = DEMO_STAFF[0].full_name;
        updated.department_name = DEMO_STAFF[0].department_name;
      } else if (newRole === 'Centre Head') {
        updated.full_name = 'Dr. Rajesh (HOD)';
        updated.department_name = 'Biomechanics & Centre Operations';
      } else if (newRole === 'Athlete') {
        updated.full_name = 'Rohan Sharma';
        updated.department_name = 'High Performance Athletics';
      } else if (newRole === 'Accountant') {
        updated.full_name = 'Finance Officer';
        updated.department_name = 'Accounts & Invoicing';
      } else if (newRole === 'Coach') {
        updated.full_name = 'Coach Ramesh';
        updated.department_name = 'State Cricket Academy';
      }
      setUser(updated);
    }
  };

  const login = (email: string, selectedRole: UserRole = 'Admin') => {
    const newUser: UserProfile = {
      id: 'usr-' + Math.random().toString(36).substring(2, 9),
      email,
      full_name: email && email.includes('@') ? email.split('@')[0] : (email || 'User'),
      role: selectedRole,
      branch_id: activeBranch.id,
      branch_name: activeBranch.name
    };
    setUser(newUser);
    setRoleState(selectedRole);
  };

  const logout = () => {
    if (isSupabaseConfigured) {
      supabase.auth.signOut();
    }
    setUser(null);
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        role,
        setRole,
        activeBranch,
        setActiveBranch,
        branchesList,
        branches: branchesList,
        addBranch,
        isSupabaseConnected,
        login,
        logout,
        rolesList: ROLES_LIST
      }}
    >
      {children}
    </AuthContext.Provider>
  );
};

export const useAuth = () => {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return context;
};
