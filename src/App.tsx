import React, { useState, useEffect, Suspense, lazy } from 'react';
import { AuthProvider, useAuth } from './context/AuthContext';
import { Header } from './components/Header';
import { Sidebar } from './components/Sidebar';
import { ErrorBoundary } from './components/ErrorBoundary';
import { flushPending, hydrateSyncedCollections } from './lib/recordSync';
import { loadPage } from './lib/loadPage';

function lazyView<T extends React.ComponentType<any>>(
  loader: () => Promise<Record<string, any>>,
  exportName: string
): React.LazyExoticComponent<T> {
  return lazy(() =>
    loadPage(loader, () => ({
      storage: window.sessionStorage,
      online: navigator.onLine,
      now: Date.now(),
      beforeReload: flushPending,
      reload: () => window.location.reload(),
    })).then((mod) => ({ default: mod[exportName] as T }))
  );
}

const DashboardView = lazyView(() => import('./views/DashboardView'), 'DashboardView');
const ITDashboardView = lazyView(() => import('./views/ITDashboardView'), 'ITDashboardView');
const AnalyticsView = lazyView(() => import('./views/AnalyticsView'), 'AnalyticsView');
const AthletesView = lazyView(() => import('./views/AthletesView'), 'AthletesView');
const AppointmentsView = lazyView(() => import('./views/AppointmentsView'), 'AppointmentsView');
const BookedAppointmentsView = lazyView(() => import('./views/BookedAppointmentsView'), 'BookedAppointmentsView');
const SpecialistWorkspaceView = lazyView(() => import('./views/SpecialistWorkspaceView'), 'SpecialistWorkspaceView');
const SpecialistReportsHubView = lazyView(() => import('./views/SpecialistReportsHubView'), 'SpecialistReportsHubView');
const HodAnalyticsView = lazyView(() => import('./views/HodAnalyticsView'), 'HodAnalyticsView');
const BillingView = lazyView(() => import('./views/BillingView'), 'BillingView');
const AttendanceView = lazyView(() => import('./views/AttendanceView'), 'AttendanceView');
const ManagementView = lazyView(() => import('./views/ManagementView'), 'ManagementView');
const DatabaseView = lazyView(() => import('./views/DatabaseView'), 'DatabaseView');
const InternPortal = lazyView(() => import('./views/internship/InternPortal'), 'InternPortal');
const CoordinatorHub = lazyView(() => import('./views/internship/CoordinatorHub'), 'CoordinatorHub');
const MentorView = lazyView(() => import('./views/internship/MentorView'), 'MentorView');
const ProgrammeSettings = lazyView(() => import('./views/internship/ProgrammeSettings'), 'ProgrammeSettings');
const FeedbackAdmin = lazyView(() => import('./views/internship/FeedbackAdmin'), 'FeedbackAdmin');
const CollegePortal = lazyView(() => import('./views/internship/CollegePortal'), 'CollegePortal');
const CoachView = lazyView(() => import('./views/CoachView'), 'CoachView');
const ITControlView = lazyView(() => import('./views/ITControlView'), 'ITControlView');
const InventoryView = lazyView(() => import('./views/InventoryView'), 'InventoryView');
const TicketsView = lazyView(() => import('./views/TicketsView'), 'TicketsView');
const MessagesView = lazyView(() => import('./views/MessagesView'), 'MessagesView');
const ProfileView = lazyView(() => import('./views/ProfileView'), 'ProfileView');
const ITFormsView = lazyView(() => import('./views/ITFormsView'), 'ITFormsView');
const RequestsView = lazyView(() => import('./views/RequestsView'), 'RequestsView');
const AthletePortalView = lazyView(() => import('./views/AthletePortalView'), 'AthletePortalView');
const LeaveRequestsView = lazyView(() => import('./views/LeaveRequestsView'), 'LeaveRequestsView');
const BranchesView = lazyView(() => import('./views/BranchesView'), 'BranchesView');
const RolesView = lazyView(() => import('./views/RolesView'), 'RolesView');
const LoginView = lazyView(() => import('./views/LoginView'), 'LoginView');
const HomeView = lazyView(() => import('./views/HomeView'), 'HomeView');
const JoiningInformationFormView = lazyView(() => import('./views/JoiningInformationFormView'), 'JoiningInformationFormView');
const PublicRegistrationFormView = lazyView(() => import('./views/PublicRegistrationFormView'), 'PublicRegistrationFormView');
const CoachRegistrationFormView = lazyView(() => import('./views/CoachRegistrationFormView'), 'CoachRegistrationFormView');
const MyAttendanceView = lazyView(() => import('./views/MyAttendanceView'), 'MyAttendanceView');

const ViewFallback: React.FC = () => (
  <div className="flex items-center justify-center min-h-[240px] text-sm font-medium text-slate-500">
    Loading view...
  </div>
);

const MainLayout: React.FC = () => {
  const { role } = useAuth();
  const [currentTab, setCurrentTab] = useState<string>('dashboard');
  const [mobileSidebarOpen, setMobileSidebarOpen] = useState<boolean>(false);
  const [recordsReady, setRecordsReady] = useState<boolean>(false);
  const lastHydrateRef = React.useRef<number>(0);

  // Load Supabase-backed clinical/workflow records into the local cache before views read it.
  useEffect(() => {
    let done = false;
    const finish = () => {
      if (!done) {
        done = true;
        lastHydrateRef.current = Date.now();
        setRecordsReady(true);
      }
    };
    const timeout = window.setTimeout(finish, 8000); // never block the UI on a slow network
    hydrateSyncedCollections().catch((err) => console.warn('Record hydration failed:', err)).finally(finish);
    return () => window.clearTimeout(timeout);
  }, []);

  // Background refresh when navigating so other users' updates appear (throttled).
  useEffect(() => {
    if (!recordsReady || Date.now() - lastHydrateRef.current < 20000) return;
    lastHydrateRef.current = Date.now();
    void hydrateSyncedCollections();
  }, [currentTab, recordsReady]);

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
      case 'Visitor' as any:
        setCurrentTab('athlete_portal');
        break;
      case 'Interns':
        setCurrentTab('interns');
        break;
      case 'Intern Coordinator':
      case 'College Coordinator':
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
        return <AppointmentsView initialViewMode="month" />;
      case 'scheduler':
        return <AppointmentsView initialViewMode="day" />;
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
        if (role === 'Interns') return <InternPortal tab="attendance" />;
        if (role === 'Specialist') {
          return <MyAttendanceView />;
        }
        return <AttendanceView initialTab="staff" />;
      case 'holidays':
        return <AttendanceView initialTab="holidays" />;
      // Internship programme (legacy intern_*.php, internship_coordinator.php, specialist_interns.php, coach_intern_hub.php)
      case 'interns':
        if (role === 'Interns') return <InternPortal tab="dashboard" />;
        if (role === 'College Coordinator') return <CollegePortal />;
        if (role === 'Specialist' || role === 'Centre Head') return <MentorView />;
        return <CoordinatorHub />;
      case 'intern_program':
        return role === 'Interns' ? <InternPortal tab="program" /> : <CoordinatorHub />;
      case 'intern_mentor':
        return <MentorView />;
      case 'batch_link':
        return <ProgrammeSettings section="batch_link" />;
      case 'assessments':
        return <ProgrammeSettings section="assessments" />;
      case 'colleges':
        return <ProgrammeSettings section="colleges" />;
      case 'intern_holidays':
        return <ProgrammeSettings section="holidays" />;
      case 'intern_feedback':
        return <FeedbackAdmin canEdit={role === 'IT Support' || role === 'Super Admin'} />;
      case 'coach':
        return <CoachView initialTab="squad" />;
      case 'coach_colleges':
        return <CoachView initialTab="organizations" />;
      case 'management':
        return <ManagementView initialTab="departments" onNavigate={setCurrentTab} />;
      case 'promotions':
        return <ManagementView initialTab="promotions" onNavigate={setCurrentTab} />;
      case 'transfers':
        return <ManagementView initialTab="transfers" onNavigate={setCurrentTab} />;
      case 'meetings':
        return <ManagementView initialTab="meetings" onNavigate={setCurrentTab} />;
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
            <Suspense fallback={<ViewFallback />}>
              {recordsReady ? renderContent() : <ViewFallback />}
            </Suspense>
          </div>
        </div>
      </main>
    </div>
  );
};

const getPublicFormType = (): 'join' | 'register' | 'coach' | null => {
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

  // Legacy coach_registration_form.php
  if (
    hash === '#coach-register' || hash === '#/coach-register' || hash === '#coach-registration' ||
    formParam === 'coach' || formParam === 'coach-registration' ||
    pathname === '/coach-register' || pathname === '/coach_registration_form.php'
  ) {
    return 'coach';
  }

  return null;
};

const getInitialUnauthPage = (): 'home' | 'login' => {
  if (typeof window === 'undefined') return 'home';
  const hash = (window.location.hash || '').toLowerCase();
  const search = new URLSearchParams(window.location.search);
  const viewParam = (search.get('view') || search.get('page') || '').toLowerCase();
  const pathname = (window.location.pathname || '').toLowerCase();

  if (
    hash === '#login' ||
    hash === '#/login' ||
    viewParam === 'login' ||
    pathname === '/login'
  ) {
    return 'login';
  }
  return 'home';
};

const AppContent: React.FC = () => {
  const { user, authLoading } = useAuth();
  const [publicForm, setPublicForm] = useState<'join' | 'register' | 'coach' | null>(getPublicFormType);
  const [unauthPage, setUnauthPage] = useState<'home' | 'login'>(getInitialUnauthPage);

  useEffect(() => {
    const handleUrlChange = () => {
      setPublicForm(getPublicFormType());
      setUnauthPage(getInitialUnauthPage());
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

  const openLoginFromHome = () => {
    if (typeof window !== 'undefined') {
      window.history.pushState('', document.title, '#/login');
    }
    setUnauthPage('login');
  };

  const backToHome = () => {
    if (typeof window !== 'undefined') {
      window.history.pushState('', document.title, '/');
    }
    setUnauthPage('home');
  };

  // Render standalone public forms if accessed via shareable link outside or inside the software
  if (publicForm === 'join') {
    return <JoiningInformationFormView isStandalone={true} onClose={handleClosePublicForm} />;
  }

  if (publicForm === 'register') {
    return <PublicRegistrationFormView isStandalone={true} onClose={handleClosePublicForm} />;
  }

  if (publicForm === 'coach') {
    return (
      <Suspense fallback={<ViewFallback />}>
        <CoachRegistrationFormView isStandalone={true} onClose={handleClosePublicForm} />
      </Suspense>
    );
  }

  if (authLoading) {
    return <ViewFallback />;
  }

  if (!user) {
    if (unauthPage === 'home') {
      return (
        <HomeView
          onLoginClick={openLoginFromHome}
          onRegisterClick={() => setPublicForm('register')}
          onJoiningFormClick={() => setPublicForm('join')}
        />
      );
    }
    return <LoginView onBackToHome={backToHome} />;
  }
  return <MainLayout />;
};

export function App() {
  return (
    <ErrorBoundary>
      <AuthProvider>
        <Suspense fallback={<ViewFallback />}>
          <AppContent />
        </Suspense>
      </AuthProvider>
    </ErrorBoundary>
  );
}

export default App;
