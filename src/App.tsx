import React, { useState } from 'react';
import { AuthProvider, useAuth } from './context/AuthContext';
import { Header } from './components/Header';
import { Sidebar } from './components/Sidebar';
import { SupabaseBanner } from './components/SupabaseBanner';

import { DashboardView } from './views/DashboardView';
import { AthletesView } from './views/AthletesView';
import { AppointmentsView } from './views/AppointmentsView';
import { ClinicalWorkspaceView } from './views/ClinicalWorkspaceView';
import { BillingView } from './views/BillingView';
import { AttendanceView } from './views/AttendanceView';
import { ManagementView } from './views/ManagementView';
import { DatabaseView } from './views/DatabaseView';
import { InternsView } from './views/InternsView';
import { CoachView } from './views/CoachView';
import { ITControlView } from './views/ITControlView';

const MainLayout: React.FC = () => {
  const [currentTab, setCurrentTab] = useState<string>('dashboard');
  const { role } = useAuth();

  const renderContent = () => {
    switch (currentTab) {
      case 'dashboard':
        return <DashboardView onSelectTab={setCurrentTab} onNavigate={setCurrentTab} />;
      case 'athletes':
        return <AthletesView />;
      case 'appointments':
        return <AppointmentsView />;
      case 'clinical':
        return <ClinicalWorkspaceView />;
      case 'billing':
        return <BillingView />;
      case 'attendance':
        return <AttendanceView />;
      case 'interns':
        return <InternsView />;
      case 'coach':
        return <CoachView />;
      case 'management':
        return <ManagementView />;
      case 'it_control':
        return <ITControlView />;
      case 'database':
        return <DatabaseView />;
      default:
        return <DashboardView onSelectTab={setCurrentTab} onNavigate={setCurrentTab} />;
    }
  };

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900 flex flex-col font-sans antialiased">
      <Header />
      <SupabaseBanner />
      <div className="flex-1 flex overflow-hidden">
        <Sidebar currentTab={currentTab} onSelectTab={setCurrentTab} />
        <main className="flex-1 overflow-y-auto p-4 md:p-8 bg-slate-50/50">
          <div className="max-w-7xl mx-auto">
            {renderContent()}
          </div>
        </main>
      </div>
    </div>
  );
};

export function App() {
  return (
    <AuthProvider>
      <MainLayout />
    </AuthProvider>
  );
}

export default App;
