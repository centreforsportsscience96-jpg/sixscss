import React, { createContext, useContext, useState, useEffect } from 'react';
import { UserRole, UserProfile } from '../types';
import { supabase, isSupabaseConfigured, DEMO_STAFF } from '../lib/supabase';

interface AuthContextType {
  user: UserProfile | null;
  role: UserRole;
  setRole: (role: UserRole) => void;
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
  department_name: 'Centre Administration'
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
  'Athlete',
  'IT Support'
];

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [user, setUser] = useState<UserProfile | null>(() => {
    const saved = localStorage.getItem('sixs_user');
    return saved ? JSON.parse(saved) : DEFAULT_USER;
  });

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
      }
      setUser(updated);
    }
  };

  const login = (email: string, selectedRole: UserRole = 'Admin') => {
    const newUser: UserProfile = {
      id: 'usr-' + Math.random().toString(36).substring(2, 9),
      email,
      full_name: email.split('@')[0],
      role: selectedRole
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
