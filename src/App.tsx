import React, { useState, useEffect } from 'react';
import { AuthProvider, useAuth } from './context/AuthContext';
import { Header } from './components/Header';
import { Sidebar } from './components/Sidebar';

import { DashboardView } from './views/DashboardView';
import { ITDashboardView } from './views/ITDashboardView';
import { AnalyticsView } from './views/AnalyticsView';
import { AthletesView } from './views/AthletesView';
import { AppointmentsView } from './views/AppointmentsView';
import { BookedAppointmentsView } from './views/BookedAppointmentsView';
import { SpecialistWorkspaceView } from './views/SpecialistWorkspaceView';
import { SpecialistReportsHubView } from './views/SpecialistReportsHubView';
import { HodAnalyticsView } from './views/HodAnalyticsView';
import { BillingView } from './views/BillingView';
import { AttendanceView } from './views/AttendanceView';
import { ManagementView } from './views/ManagementView';
import { DatabaseView } from './views/DatabaseView';
import { InternsView } from './views/InternsView';
import { CoachView } from './views/CoachView';
import { ITControlView } from './views/ITControlView';
import { InventoryView } from './views/InventoryView';
import { TicketsView } from './views/TicketsView';
import { MessagesView } from './views/MessagesView';
import { ProfileView } from './views/ProfileView';
import { ITFormsView } from './views/ITFormsView';
import { RequestsView } from './views/RequestsView';
import { AthletePortalView } from './views/AthletePortalView';
import { LeaveRequestsView } from './views/LeaveRequestsView';
import { BranchesView } from './views/BranchesView';
import { RolesView } from './views/RolesView';
import { LoginView } from './views/LoginView';
import { JoiningInformationFormView } from './views/JoiningInformationFormView';
import { PublicRegistrationFormView } from './views/PublicRegistrationFormView';
import { MyAttendanceView } from './views/MyAttendanceView';
import { ErrorBoundary } from './components/ErrorBoundary';

const MainLayout: React.FC = () => {
  const { role } = useAuth();
  const [currentTab, setCurrentTab] = useState<string>('dashboard');
  const [mobileSidebarOpen, setMobileSidebarOpen] = useState<boolean>(false);

  // Set default view on role switch
  useEffect(() => {
    switch (role) {
      case 'Specialist':
        setCurrentTab('clinical');
        break;
      case 'Centre Head':
        setCurrentTab('management');
        break;
      case 'Coach':
        setCurrentTab('coach');
        break;
      case 'Athlete':
        setCurrentTab('athlete_portal');
        break;
      case 'Interns':
        setCurrentTab('interns');
        break;
      case 'Intern Coordinator':
        setCurrentTab('interns');
        break;
      case 'Accountant':
        setCurrentTab('billing');
        break;
      case 'IT Support':
        setCurrentTab('dashboard');
        break;
      case 'Director':
      case 'Super Admin':
      case 'Admin':
      default:
        setCurrentTab('dashboard');
        break;
    }
  }, [role]);

  const renderContent = () => {
    switch (currentTab) {
      case 'dashboard':
        return role === 'IT Support' ? (
          <ITDashboardView onNavigate={setCurrentTab} />
        ) : (
          <DashboardView onNavigate={setCurrentTab} />
        );
      case 'analytics':
        return role === 'Specialist' ? (
          <HodAnalyticsView />
        ) : (
          <AnalyticsView />
        );
      case 'athletes':
        return role === 'IT Support' || role === 'Super Admin' ? (
          <AthletesView onNavigate={setCurrentTab} />
        ) : (
          <DashboardView onNavigate={setCurrentTab} />
        );
      case 'register':
        return (
          <PublicRegistrationFormView
            isStandalone={false}
            onClose={() => setCurrentTab('dashboard')}
          />
        );
      case 'appointments':
      case 'scheduler':
        return <AppointmentsView initialViewMode="month" />;
      case 'booked_appts':
        return <BookedAppointmentsView />;
      case 'telehealth':
        return <AppointmentsView initialViewMode="roster" initialRosterTab="telehealth" />;
      case 'group_sessions':
        return <AppointmentsView initialViewMode="roster" initialRosterTab="group" />;
      case 'clinical':
        return <SpecialistWorkspaceView onNavigate={setCurrentTab} />;
      case 'reports':
        return <SpecialistReportsHubView />;
      case 'billing':
      case 'revenue':
        return <BillingView initialTab="invoices" />;
      case 'tariffs':
        return <BillingView initialTab="prices" />;
      case 'expenditures':
        return <BillingView initialTab="expenses" />;
      case 'payroll':
        return <BillingView initialTab="payroll" />;
      case 'my_attendance':
        return <MyAttendanceView />;
      case 'attendance':
      case 'staff_attendance':
        if (role === 'Specialist' || role === 'Interns') {
          return <MyAttendanceView />;
        }
        return <AttendanceView initialTab="staff" />;
      case 'holidays':
        return <AttendanceView initialTab="holidays" />;
      case 'interns':
        return <InternsView initialSubTab="roster" />;
      case 'batch_link':
        return <InternsView initialSubTab="batch_link" />;
      case 'assessments':
        return <InternsView initialSubTab="evaluations" />;
      case 'intern_program':
        return <InternsView initialSubTab="certificate" />;
      case 'intern_feedback':
        return <InternsView initialSubTab="feedback" />;
      case 'colleges':
        return <InternsView initialSubTab="colleges" />;
      case 'coach':
        return <CoachView initialTab="squad" />;
      case 'coach_colleges':
        return <CoachView initialTab="organizations" />;
      case 'management':
        return <ManagementView initialTab="departments" />;
      case 'promotions':
        return <ManagementView initialTab="promotions" />;
      case 'transfers':
        return <ManagementView initialTab="transfers" />;
      case 'meetings':
        return <ManagementView initialTab="meetings" />;
      case 'it_control':
        return <ITControlView />;
      case 'it_faq_roles':
        return <RolesView />;
      case 'it_requests':
      case 'requests':
        return <RequestsView />;
      case 'inventory':
        return <InventoryView />;
      case 'it_tickets':
        return <TicketsView />;
      case 'messages':
        return <MessagesView />;
      case 'profile':
        return <ProfileView />;
      case 'forms':
      case 'it_forms':
        return <ITFormsView />;
      case 'athlete_portal':
        return <AthletePortalView />;
      case 'leave_requests':
        return <LeaveRequestsView />;
      case 'branches':
        return <BranchesView />;
      case 'roles':
        return <RolesView />;
      case 'database':
        return role === 'IT Support' ? <DatabaseView /> : <DashboardView onNavigate={setCurrentTab} />;
      default:
        return <DashboardView onNavigate={setCurrentTab} />;
    }
  };

  return (
    <div className="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
      {/* Decorative ambient background blobs identical to legacy PHP admin_dashboard.php */}
      <div className="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0" />
      <div className="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0" />

      {/* Mobile backdrop */}
      {mobileSidebarOpen && (
        <div
          onClick={() => setMobileSidebarOpen(false)}
          className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 md:hidden"
        />
      )}

      {/* Sidebar with mobile toggle support */}
      <Sidebar
        currentTab={currentTab}
        onSelectTab={(tab) => {
          setCurrentTab(tab);
          setMobileSidebarOpen(false);
        }}
        mobileOpen={mobileSidebarOpen}
        onCloseMobile={() => setMobileSidebarOpen(false)}
      />

      {/* Main viewport area */}
      <main className="flex-1 flex flex-col overflow-hidden relative z-10 min-w-0">
        <Header
          currentTab={currentTab}
          onToggleSidebar={() => setMobileSidebarOpen(!mobileSidebarOpen)}
          onNavigate={setCurrentTab}
        />
        <div id="dashboardMainArea" className="flex-1 overflow-y-auto p-4 md:p-8 custom-scrollbar">
          <div className="max-w-7xl mx-auto space-y-6">
            {renderContent()}
          </div>
        </div>
      </main>
    </div>
  );
};

const getPublicFormType = (): 'join' | 'register' | null => {
  if (typeof window === 'undefined') return null;
  const hash = (window.location.hash || '').toLowerCase();
  const search = new URLSearchParams(window.location.search);
  const formParam = (search.get('form') || search.get('view') || search.get('page') || '').toLowerCase();
  const pathname = (window.location.pathname || '').toLowerCase();

  if (
    hash === '#join' || hash === '#/join' || hash === '#joining' || hash === '#joining-form' ||
    formParam === 'join' || formParam === 'joining' ||
    pathname === '/join' || pathname === '/joining-form'
  ) {
    return 'join';
  }

  if (
    hash === '#register' || hash === '#/register' || hash === '#registration' || hash === '#registration-form' ||
    formParam === 'register' || formParam === 'registration' ||
    pathname === '/register' || pathname === '/registration-form'
  ) {
    return 'register';
  }

  return null;
};

const AppContent: React.FC = () => {
  const { user } = useAuth();
  const [publicForm, setPublicForm] = useState<'join' | 'register' | null>(getPublicFormType);

  useEffect(() => {
    const handleUrlChange = () => {
      setPublicForm(getPublicFormType());
    };
    window.addEventListener('hashchange', handleUrlChange);
    window.addEventListener('popstate', handleUrlChange);
    return () => {
      window.removeEventListener('hashchange', handleUrlChange);
      window.removeEventListener('popstate', handleUrlChange);
    };
  }, []);

  const handleClosePublicForm = () => {
    if (typeof window !== 'undefined') {
      window.location.hash = '';
      const cleanUrl = window.location.pathname + (window.location.search ? window.location.search.replace(/[?&]form=[^&]+/, '') : '');
      window.history.pushState('', document.title, cleanUrl || '/');
    }
    setPublicForm(null);
  };

  // Render standalone public forms if accessed via shareable link outside or inside the software
  if (publicForm === 'join') {
    return <JoiningInformationFormView isStandalone={true} onClose={handleClosePublicForm} />;
  }

  if (publicForm === 'register') {
    return <PublicRegistrationFormView isStandalone={true} onClose={handleClosePublicForm} />;
  }

  if (!user) {
    return <LoginView />;
  }
  return <MainLayout />;
};

export function App() {
  return (
    <ErrorBoundary>
      <AuthProvider>
        <AppContent />
      </AuthProvider>
    </ErrorBoundary>
  );
}

export default App;
