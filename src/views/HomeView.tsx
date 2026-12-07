import React, { useEffect, useRef, useState } from 'react';
import {
  Activity,
  ArrowRight,
  BookOpen,
  Building2,
  ClipboardList,
  Cpu,
  Dumbbell,
  GraduationCap,
  HeartPulse,
  Layers,
  LogIn,
  ShieldCheck,
  Sparkles,
  Stethoscope,
  Users,
  Utensils,
  X,
} from 'lucide-react';
import { BrandLogo } from '../components/BrandLogo';

interface HomeViewProps {
  onLoginClick: () => void;
  onRegisterClick: () => void;
  onJoiningFormClick?: () => void;
}

interface MetricSnapshot {
  badge: string;
  title: string;
  metricLabel: string;
  delta: string;
  barWidth: string;
}

const ATHLETE_SNAPSHOTS: MetricSnapshot[] = [
  {
    badge: 'Athlete Profile',
    title: 'Normal Status',
    metricLabel: 'Performance',
    delta: '+12%',
    barWidth: '75%',
  },
  {
    badge: 'Biomechanics Index',
    title: 'Peak Readiness',
    metricLabel: 'Force Symmetry',
    delta: '+18%',
    barWidth: '88%',
  },
  {
    badge: 'Physio & Recovery',
    title: 'Cleared For Play',
    metricLabel: 'Load Balance',
    delta: '+9%',
    barWidth: '82%',
  },
];

const SERVICES = [
  {
    icon: Stethoscope,
    title: 'Physiotherapy & Rehab',
    desc: 'Structured injury rehabilitation protocols, musculoskeletal screenings, and return-to-play tracking.',
    accent: 'from-blue-500 to-cyan-500',
    bg: 'bg-blue-50 text-blue-600',
  },
  {
    icon: Activity,
    title: 'Biomechanics & Motion',
    desc: '3D gait analysis, force-plate symmetry diagnostics, and high-speed kinetic profiling.',
    accent: 'from-indigo-500 to-blue-600',
    bg: 'bg-indigo-50 text-indigo-600',
  },
  {
    icon: Dumbbell,
    title: 'Strength & Conditioning',
    desc: 'Periodized power, speed, and agility programming tailored to competitive sport demands.',
    accent: 'from-amber-500 to-orange-500',
    bg: 'bg-amber-50 text-amber-600',
  },
  {
    icon: Utensils,
    title: 'Sports Nutrition',
    desc: '24-hour dietary recall telemetry, body composition logs, and competition hydration fueling.',
    accent: 'from-emerald-500 to-teal-500',
    bg: 'bg-emerald-50 text-emerald-600',
  },
  {
    icon: HeartPulse,
    title: 'Sports Psychology',
    desc: 'Cognitive resilience, focus conditioning, competition readiness, and confidential session notes.',
    accent: 'from-purple-500 to-pink-500',
    bg: 'bg-purple-50 text-purple-600',
  },
  {
    icon: GraduationCap,
    title: 'Internships & Academy',
    desc: 'University partner cohorts, mentor rotation matrices, weekly competency reviews, and certification.',
    accent: 'from-sky-500 to-blue-600',
    bg: 'bg-sky-50 text-sky-600',
  },
];

const FLOW_GUIDES = [
  {
    group: 'User Portals',
    items: [
      {
        title: 'Athlete & Visitor Flow',
        summary: 'Public registration intake, VIP classification, booked appointments roster, and downloadable clinical assessment reports.',
      },
      {
        title: 'Intern & Cohort Flow',
        summary: 'University batch mapping, biometric daily attendance marking, weekly mentor competency evaluations, and graduation certificates.',
      },
      {
        title: 'Coach & Partner Organizations',
        summary: 'Squad readiness monitoring, multi-athlete progress views, and direct clinical referrals across CSS centres.',
      },
    ],
  },
  {
    group: 'Operational & Clinical Workflows',
    items: [
      {
        title: 'Front Desk & Billing Ledger',
        summary: 'Walk-in intake, package allocations, GST tax invoices, instalment receipts, and multi-department appointment scheduling.',
      },
      {
        title: 'Specialists & HOD Oversight',
        summary: 'In-office clinical status sync, case assignment routing, session reports, and controlled report edit/unlock governance.',
      },
      {
        title: 'IT Control & Governance',
        summary: 'Supabase cloud user provisioning, branch & role access control, attendance geo-fencing, payroll management, and audit trails.',
      },
    ],
  },
];

const DISCIPLINE_MARQUEE = [
  'Physiotherapy & Rehabilitation',
  '3D Biomechanics & Force Plates',
  'Strength & Conditioning',
  'Sports Nutrition & Hydration',
  'Sports Psychology',
  'Clinical Internship Fellowships',
  'High-Performance Dossiers',
  'Cloud Scheduler & Billing',
];

function useCountUp(target: number, enabled: boolean, durationMs = 1100): number {
  const [val, setVal] = useState(0);
  useEffect(() => {
    if (!enabled) return;
    let rafId = 0;
    const start = performance.now();
    const step = (now: number) => {
      const progress = Math.min(1, (now - start) / durationMs);
      const eased = 1 - Math.pow(1 - progress, 3);
      setVal(Math.round(target * eased));
      if (progress < 1) rafId = requestAnimationFrame(step);
    };
    rafId = requestAnimationFrame(step);
    return () => cancelAnimationFrame(rafId);
  }, [enabled, target, durationMs]);
  return val;
}

export const HomeView: React.FC<HomeViewProps> = ({
  onLoginClick,
  onRegisterClick,
  onJoiningFormClick,
}) => {
  const [snapshotIdx, setSnapshotIdx] = useState(0);
  const [cardTilt, setCardTilt] = useState<{ rx: number; ry: number }>({ rx: 0, ry: 0 });
  const [showDocsModal, setShowDocsModal] = useState(false);
  const [servicesVisible, setServicesVisible] = useState(false);
  const [aboutVisible, setAboutVisible] = useState(false);

  const servicesRef = useRef<HTMLElement | null>(null);
  const aboutRef = useRef<HTMLElement | null>(null);

  const rolesCount = useCountUp(11, aboutVisible, 950);
  const tablesCount = useCountUp(55, aboutVisible, 1200);
  const deptsCount = useCountUp(6, aboutVisible, 850);

  useEffect(() => {
    const timer = window.setInterval(() => {
      setSnapshotIdx((i) => (i + 1) % ATHLETE_SNAPSHOTS.length);
    }, 5200);
    return () => window.clearInterval(timer);
  }, []);

  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting) {
            if (entry.target === servicesRef.current) setServicesVisible(true);
            if (entry.target === aboutRef.current) setAboutVisible(true);
          }
        }
      },
      { threshold: 0.14 }
    );

    if (servicesRef.current) observer.observe(servicesRef.current);
    if (aboutRef.current) observer.observe(aboutRef.current);
    return () => observer.disconnect();
  }, []);

  const currentSnapshot = ATHLETE_SNAPSHOTS[snapshotIdx];

  const scrollToSection = (ref: React.RefObject<HTMLElement | null>) => {
    ref.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  const handleCardMouseMove = (e: React.MouseEvent<HTMLButtonElement>) => {
    const rect = e.currentTarget.getBoundingClientRect();
    const px = (e.clientX - rect.left) / rect.width - 0.5;
    const py = (e.clientY - rect.top) / rect.height - 0.5;
    setCardTilt({ rx: Number((-py * 10).toFixed(2)), ry: Number((px * 10).toFixed(2)) });
  };

  return (
    <div className="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] relative min-h-screen flex flex-col antialiased overflow-x-hidden">
      {/* Ambient floating gradient blobs */}
      <div className="home-blob-1 fixed top-[-10%] left-[-10%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.07] blur-[100px] pointer-events-none z-0" />
      <div className="home-blob-2 fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.06] blur-[120px] pointer-events-none z-0" />

      {/* Sleek white glass background panel on the right */}
      <div className="absolute top-0 right-0 w-[55%] lg:w-[48%] h-[100vh] bg-white/50 backdrop-blur-2xl border-l border-white/60 shadow-[-20px_0_50px_-10px_rgba(0,0,0,0.02)] rounded-l-[4rem] hidden md:block z-0 pointer-events-none" />

      {/* Top Navigation */}
      <nav className="flex justify-between items-center px-6 sm:px-8 py-4 md:py-6 max-w-[85rem] mx-auto relative z-10 w-full shrink-0">
        <button
          type="button"
          onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })}
          className="text-base md:text-lg font-extrabold tracking-wide flex items-center gap-3 text-[#0a192f] group"
        >
          <BrandLogo
            size="md"
            className="group-hover:scale-105 group-hover:shadow-md transition-all duration-300"
          />
          <div className="hidden sm:flex flex-col items-start text-left leading-tight">
            <span className="text-sm font-black uppercase tracking-wider text-[#0a192f]">
              Sports Science Engine
            </span>
            <span className="text-[10px] font-bold uppercase tracking-widest text-[#005af5]">
              Cloud Management Platform
            </span>
          </div>
        </button>

        <div className="hidden md:flex gap-8 lg:gap-10 items-center text-[#475569] font-medium text-[0.95rem]">
          <button
            type="button"
            onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })}
            className="text-[#005af5] font-semibold transition-colors"
          >
            Home
          </button>
          <button
            type="button"
            onClick={() => scrollToSection(servicesRef)}
            className="hover:text-[#005af5] transition-colors"
          >
            Services
          </button>
          <button
            type="button"
            onClick={() => scrollToSection(aboutRef)}
            className="hover:text-[#005af5] transition-colors"
          >
            About
          </button>
          <button
            type="button"
            onClick={() => setShowDocsModal(true)}
            className="hover:text-[#005af5] transition-colors"
          >
            Documentation
          </button>
          <button
            type="button"
            onClick={onLoginClick}
            className="px-8 py-2.5 bg-white/85 backdrop-blur-md border border-white text-[#0a192f] rounded-full hover:bg-white hover:text-[#005af5] hover:shadow-[0_10px_25px_-5px_rgba(0,90,245,0.18)] hover:-translate-y-0.5 transition-all font-semibold shadow-sm flex items-center gap-2"
          >
            <LogIn className="w-4 h-4" />
            Log In
          </button>
        </div>

        <div className="md:hidden flex items-center gap-2.5">
          <button
            type="button"
            onClick={() => setShowDocsModal(true)}
            className="text-slate-600 font-semibold text-xs px-3 py-2 bg-white/75 rounded-full border border-white shadow-sm"
          >
            Docs
          </button>
          <button
            type="button"
            onClick={onLoginClick}
            className="text-[#005af5] font-bold text-sm px-4 py-2 bg-white/90 rounded-full border border-white shadow-sm"
          >
            Log In
          </button>
        </div>
      </nav>

      {/* Hero Section */}
      <section className="max-w-[85rem] mx-auto px-6 flex flex-col md:flex-row items-center justify-between min-h-[calc(100vh-96px)] w-full relative z-10 py-8 md:py-10 gap-12 md:gap-8">
        {/* Hero Left Copy */}
        <div className="md:w-[52%] space-y-6 md:space-y-8 pr-0 md:pr-4">
          <div className="home-reveal-1 inline-flex items-center gap-2 px-4 py-2 rounded-full bg-blue-50/90 border border-blue-100/80 text-[#005af5] text-[0.7rem] font-bold uppercase tracking-widest backdrop-blur-sm shadow-sm hover:scale-105 transition-transform">
            <span className="relative flex h-2 w-2">
              <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#005af5] opacity-75" />
              <span className="relative inline-flex rounded-full h-2 w-2 bg-[#005af5]" />
            </span>
            New Platform Update • Cloud Synced
          </div>

          <h1 className="home-reveal-2 text-4xl sm:text-5xl md:text-6xl lg:text-7xl xl:text-[5.25rem] font-extrabold leading-[1.08] text-[#0a192f] tracking-tight">
            Unlock <br />
            Your <br />
            <span className="relative inline-block">
              <span className="home-gradient-text text-transparent bg-clip-text bg-gradient-to-r from-[#005af5] via-blue-400 to-[#005af5]">
                Performance
              </span>
              <span className="home-underline-draw block h-1.5 w-full rounded-full bg-gradient-to-r from-[#005af5] via-blue-400 to-cyan-400 mt-1" />
            </span>
          </h1>

          <p className="home-reveal-3 text-[#475569] text-base sm:text-lg max-w-md leading-relaxed font-medium">
            The ultimate athlete management platform. Track progress, manage internships, and optimize sports science data in one secure cloud environment.
          </p>

          <div className="home-reveal-4 flex flex-col sm:flex-row flex-wrap gap-4 pt-2">
            <button
              type="button"
              onClick={onRegisterClick}
              className="relative overflow-hidden bg-gradient-to-r from-[#005af5] to-blue-600 px-8 py-4 rounded-[1.2rem] text-white font-bold hover:shadow-[0_18px_35px_-10px_rgba(0,90,245,0.45)] transition-all transform hover:-translate-y-1 text-center flex items-center justify-center gap-2.5 group"
            >
              <span className="home-btn-sheen pointer-events-none absolute inset-y-0 left-0 w-16 bg-gradient-to-r from-transparent via-white/30 to-transparent" />
              <span className="relative z-10 flex items-center gap-2">
                Register Now
                <ArrowRight className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
              </span>
            </button>

            <button
              type="button"
              onClick={() => setShowDocsModal(true)}
              className="px-8 py-4 rounded-[1.2rem] bg-white/85 backdrop-blur-sm text-[#0a192f] font-bold shadow-sm hover:bg-white hover:shadow-[0_12px_24px_-10px_rgba(0,0,0,0.08)] transition-all border border-white text-center transform hover:-translate-y-1 flex items-center justify-center gap-2"
            >
              <BookOpen className="w-4 h-4 text-[#005af5]" />
              Documentation
            </button>

            {onJoiningFormClick && (
              <button
                type="button"
                onClick={onJoiningFormClick}
                className="px-5 py-4 rounded-[1.2rem] bg-emerald-50/80 hover:bg-emerald-100/90 text-emerald-700 font-bold border border-emerald-200/70 transition-all transform hover:-translate-y-1 flex items-center justify-center gap-2 text-sm"
              >
                <ClipboardList className="w-4 h-4" />
                Staff / Intern Joining
              </button>
            )}
          </div>
        </div>

        {/* Hero Right Floating Glassmorphism Card */}
        <div className="md:w-[46%] flex justify-center mt-4 md:mt-0 relative z-10 w-full overflow-visible">
          <div className="relative w-full max-w-[390px] flex justify-center items-center">
            {/* Concentric orbiting kinetic rings behind showcase card */}
            <div className="home-orbit-spin pointer-events-none absolute w-[340px] h-[340px] sm:w-[410px] sm:h-[410px] rounded-full border border-dashed border-blue-400/25" />
            <div className="home-orbit-spin-reverse pointer-events-none absolute w-[280px] h-[280px] sm:w-[340px] sm:h-[340px] rounded-full border border-indigo-400/20">
              <span className="absolute -top-1.5 left-1/2 -translate-x-1/2 w-3 h-3 rounded-full bg-[#005af5] shadow-[0_0_12px_rgba(0,90,245,0.6)]" />
            </div>

            {/* Floating micro-pill top-left */}
            <div className="home-float-pill hidden sm:flex items-center gap-2 px-3.5 py-2 rounded-2xl bg-white/95 backdrop-blur-xl border border-white shadow-[0_12px_28px_-8px_rgba(0,90,245,0.2)] absolute -top-5 -left-4 z-20">
              <span className="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse" />
              <span className="text-[11px] font-bold text-slate-700">6 Clinical Departments</span>
            </div>

            {/* Floating micro-pill bottom-right */}
            <div className="home-float-pill-delay hidden sm:flex items-center gap-2 px-3.5 py-2 rounded-2xl bg-white/95 backdrop-blur-xl border border-white shadow-[0_12px_28px_-8px_rgba(0,90,245,0.2)] absolute -bottom-4 -right-3 z-20">
              <Sparkles className="w-3.5 h-3.5 text-[#005af5]" />
              <span className="text-[11px] font-bold text-slate-700">Live Analytics</span>
            </div>

            {/* Primary Showcase Card with 3D hover tilt & company emblem */}
            <button
              type="button"
              onClick={() => setSnapshotIdx((i) => (i + 1) % ATHLETE_SNAPSHOTS.length)}
              onMouseMove={handleCardMouseMove}
              onMouseLeave={() => setCardTilt({ rx: 0, ry: 0 })}
              style={{
                transform: `perspective(900px) rotateX(${cardTilt.rx}deg) rotateY(${cardTilt.ry}deg)`,
              }}
              title="Click to preview next athletic telemetry snapshot"
              className="home-reveal-card relative w-full max-w-[360px] bg-white/80 backdrop-blur-3xl shadow-[0_30px_60px_-15px_rgba(0,90,245,0.14)] border border-white p-8 sm:p-10 flex flex-col items-center group transition-transform duration-200 ease-out hover:shadow-[0_40px_80px_-20px_rgba(0,90,245,0.25)] hover:border-blue-100 rounded-[2.5rem] text-center cursor-pointer"
            >
              {/* Company Brand Mark Showcase Badge with pulse ring */}
              <div className="relative mb-6 mt-1 flex items-center justify-center">
                <span className="home-pulse-ring absolute inset-0 rounded-[1.5rem] bg-blue-400/25 pointer-events-none" />
                <div className="relative bg-white border border-slate-100 flex items-center justify-center px-4 py-3 shadow-sm rounded-[1.5rem] group-hover:scale-105 transition-transform duration-500">
                  <BrandLogo size="lg" withContainer={false} />
                  <span className="absolute -bottom-1.5 -right-1.5 w-6 h-6 rounded-full bg-emerald-500 border-2 border-white flex items-center justify-center shadow-xs">
                    <span className="w-2 h-2 rounded-full bg-white" />
                  </span>
                </div>
              </div>

              <p className="text-[0.65rem] font-bold text-slate-500 tracking-[0.2em] uppercase mb-1.5 transition-all">
                {currentSnapshot.badge}
              </p>
              <p className="text-[1.45rem] font-extrabold text-[#0a192f] mb-7 transition-all">
                {currentSnapshot.title}
              </p>

              {/* Animated Performance Progress */}
              <div className="w-full mt-1 mb-4">
                <div className="flex justify-between items-center mb-3">
                  <span className="text-[0.65rem] font-bold text-slate-500 tracking-widest uppercase">
                    {currentSnapshot.metricLabel}
                  </span>
                  <span className="text-sm font-extrabold text-[#005af5]">{currentSnapshot.delta}</span>
                </div>
                <div className="w-full bg-slate-200/60 h-2.5 rounded-full overflow-hidden p-[1px]">
                  <div
                    key={snapshotIdx}
                    style={{ width: currentSnapshot.barWidth }}
                    className="home-progress-bar bg-gradient-to-r from-[#005af5] to-blue-400 h-full rounded-full shadow-[0_0_12px_rgba(0,90,245,0.35)] relative overflow-hidden"
                  >
                    <div className="home-shimmer absolute inset-y-0 left-0 w-10 bg-white/45 blur-[2px]" />
                  </div>
                </div>
              </div>

              {/* Animated Decorative Wave */}
              <div className="mt-4 flex items-center justify-center gap-2 opacity-70 group-hover:opacity-100 transition-opacity">
                <svg
                  width="76"
                  height="18"
                  viewBox="0 0 76 18"
                  fill="none"
                  stroke="#005af5"
                  strokeWidth="1.75"
                  strokeLinecap="round"
                  strokeLinejoin="round"
                >
                  <path className="home-wave-path" d="M2 9 Q 11 1, 20 9 T 38 9 T 56 9 T 74 9" />
                </svg>
              </div>
              <div className="mt-3 flex items-center gap-1.5">
                {ATHLETE_SNAPSHOTS.map((snap, idx) => (
                  <span
                    key={snap.badge}
                    className={`h-1.5 rounded-full transition-all duration-300 ${
                      idx === snapshotIdx ? 'w-5 bg-[#005af5]' : 'w-1.5 bg-slate-300'
                    }`}
                  />
                ))}
              </div>
            </button>
          </div>
        </div>
      </section>

      {/* Smooth Discipline Capabilities Marquee Strip */}
      <div className="home-marquee-wrap w-full overflow-hidden border-y border-white/70 bg-white/45 backdrop-blur-md py-3.5 relative z-10">
        <div className="home-marquee-track items-center gap-8">
          {[...DISCIPLINE_MARQUEE, ...DISCIPLINE_MARQUEE].map((item, idx) => (
            <div key={`${item}-${idx}`} className="flex items-center gap-3 shrink-0 px-2">
              <span className="w-2 h-2 rounded-full bg-[#005af5]/70" />
              <span className="text-xs font-extrabold uppercase tracking-widest text-slate-600">
                {item}
              </span>
            </div>
          ))}
        </div>
      </div>

      {/* Services & Sports Science Disciplines */}
      <section
        ref={servicesRef}
        className="max-w-[85rem] mx-auto px-6 py-16 md:py-24 w-full relative z-10"
      >
        <div
          className={`flex flex-col md:flex-row md:items-end justify-between gap-4 mb-10 transition-all duration-700 ${
            servicesVisible ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          <div>
            <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-[#005af5] text-[11px] font-bold uppercase tracking-wider border border-blue-100">
              <Layers className="w-3.5 h-3.5" /> Multidisciplinary Care
            </span>
            <h2 className="text-3xl sm:text-4xl font-extrabold text-[#0a192f] tracking-tight mt-3">
              Integrated Sports Science Modules
            </h2>
          </div>
          <p className="text-sm text-[#475569] max-w-md font-medium">
            Every clinical department, assessment bay, and internship rotation synchronized in real time across your centres.
          </p>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
          {SERVICES.map((svc, idx) => {
            const Icon = svc.icon;
            return (
              <div
                key={svc.title}
                style={{ transitionDelay: `${idx * 75}ms` }}
                className={`group bg-white/75 backdrop-blur-xl border border-white/80 rounded-[1.75rem] p-7 shadow-[0_12px_30px_-12px_rgba(15,23,42,0.06)] hover:shadow-[0_24px_50px_-14px_rgba(0,90,245,0.16)] hover:-translate-y-1.5 transition-all duration-500 ${
                  servicesVisible ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-8'
                }`}
              >
                <div
                  className={`w-12 h-12 rounded-2xl ${svc.bg} flex items-center justify-center mb-5 group-hover:scale-110 group-hover:rotate-3 transition-transform duration-300`}
                >
                  <Icon className="w-6 h-6" />
                </div>
                <h3 className="text-lg font-extrabold text-[#0a192f] mb-2 group-hover:text-[#005af5] transition-colors">
                  {svc.title}
                </h3>
                <p className="text-sm text-[#475569] leading-relaxed font-medium">{svc.desc}</p>
                <div
                  className={`h-1 w-0 group-hover:w-14 bg-gradient-to-r ${svc.accent} rounded-full mt-5 transition-all duration-300`}
                />
              </div>
            );
          })}
        </div>
      </section>

      {/* About Centre for Sports Science Cloud */}
      <section
        ref={aboutRef}
        className="max-w-[85rem] mx-auto px-6 pb-20 w-full relative z-10"
      >
        <div
          className={`bg-white/75 backdrop-blur-2xl border border-white rounded-[2.5rem] p-8 sm:p-12 shadow-[0_20px_50px_-15px_rgba(0,90,245,0.1)] grid grid-cols-1 lg:grid-cols-12 gap-8 items-center transition-all duration-700 ${
            aboutVisible ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-8'
          }`}
        >
          <div className="lg:col-span-7 space-y-5">
            <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-bold uppercase tracking-wider border border-indigo-100">
              <ShieldCheck className="w-3.5 h-3.5" /> About CSS Cloud Platform
            </span>
            <h2 className="text-2xl sm:text-4xl font-extrabold text-[#0a192f] tracking-tight">
              Built for Centre for Sports Science Operations
            </h2>
            <p className="text-sm sm:text-base text-[#475569] leading-relaxed font-medium">
              From walk-in athlete registration and front-desk consultation scheduling to specialist rehabilitation notes, automated payroll, GST billing, and geofenced staff attendance — the Sports Science Engine unifies every stakeholder portal in one cloud database.
            </p>
            <div className="flex flex-wrap gap-3 pt-2">
              <button
                type="button"
                onClick={onLoginClick}
                className="px-7 py-3.5 rounded-2xl bg-gradient-to-r from-[#005af5] to-blue-600 text-white font-bold text-sm hover:shadow-[0_12px_24px_-8px_rgba(0,90,245,0.45)] hover:-translate-y-0.5 transition-all flex items-center gap-2"
              >
                Enter Role Portal
                <ArrowRight className="w-4 h-4" />
              </button>
              <button
                type="button"
                onClick={() => setShowDocsModal(true)}
                className="px-7 py-3.5 rounded-2xl bg-slate-100 hover:bg-slate-200/80 text-slate-800 font-bold text-sm transition-all"
              >
                Explore Workflows
              </button>
            </div>
          </div>

          <div className="lg:col-span-5 grid grid-cols-2 gap-4">
            {[
              { icon: Building2, value: `${deptsCount} Depts`, label: 'Integrated Clinical Units' },
              { icon: Users, value: `${rolesCount} Roles`, label: 'Role-Based Access Control' },
              { icon: Cpu, value: `${tablesCount} Tables`, label: 'Live Supabase Persistence' },
              { icon: ShieldCheck, value: 'Geo-Fenced', label: 'Biometric & Attendance' },
            ].map((stat, idx) => {
              const Icon = stat.icon;
              return (
                <div
                  key={stat.label}
                  style={{ transitionDelay: `${idx * 80}ms` }}
                  className="bg-gradient-to-br from-[#f8fbff] to-white border border-slate-200/70 rounded-2xl p-5 hover:-translate-y-1.5 hover:border-blue-200 hover:shadow-md transition-all duration-300 shadow-2xs"
                >
                  <Icon className="w-5 h-5 text-[#005af5] mb-3" />
                  <p className="text-lg font-extrabold text-[#0a192f]">{stat.value}</p>
                  <p className="text-xs text-slate-500 font-medium mt-0.5">{stat.label}</p>
                </div>
              );
            })}
          </div>
        </div>
      </section>

      {/* Footer */}
      <footer className="max-w-[85rem] mx-auto px-6 py-6 w-full relative z-10 border-t border-white/60 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500 font-medium">
        <div className="flex items-center gap-3">
          <BrandLogo size="xs" />
          <span>Centre for Sports Science • Sports Science Engine</span>
        </div>
        <div className="flex items-center gap-5">
          <button type="button" onClick={onRegisterClick} className="hover:text-[#005af5] transition-colors">
            Public Registration
          </button>
          {onJoiningFormClick && (
            <button type="button" onClick={onJoiningFormClick} className="hover:text-[#005af5] transition-colors">
              Joining Form
            </button>
          )}
          <button type="button" onClick={onLoginClick} className="hover:text-[#005af5] transition-colors font-semibold text-[#005af5]">
            Staff & Athlete Log In
          </button>
        </div>
      </footer>

      {/* Platform & Workflow Documentation Modal */}
      {showDocsModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-3xl w-full max-h-[85vh] overflow-hidden shadow-2xl border border-slate-200 flex flex-col">
            <div className="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-[#f4f8fb] to-white">
              <div className="flex items-center gap-3">
                <BrandLogo size="sm" />
                <div>
                  <h3 className="text-lg font-extrabold text-[#0a192f]">Sports Science Engine • Flow Guide</h3>
                  <p className="text-xs text-slate-500 font-medium">Operational workflows & portal architecture</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShowDocsModal(false)}
                className="p-2 rounded-full hover:bg-slate-100 text-slate-500 hover:text-slate-800 transition-colors"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="p-6 overflow-y-auto space-y-6">
              {FLOW_GUIDES.map((section) => (
                <div key={section.group} className="space-y-3">
                  <h4 className="text-xs font-extrabold uppercase tracking-wider text-[#005af5]">
                    {section.group}
                  </h4>
                  <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    {section.items.map((item) => (
                      <div
                        key={item.title}
                        className="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/70 hover:border-blue-200 transition-colors"
                      >
                        <p className="text-sm font-bold text-[#0a192f] mb-1.5">{item.title}</p>
                        <p className="text-xs text-slate-600 leading-relaxed">{item.summary}</p>
                      </div>
                    ))}
                  </div>
                </div>
              ))}
            </div>

            <div className="px-6 py-4 border-t border-slate-100 bg-slate-50/70 flex flex-wrap items-center justify-between gap-3">
              <span className="text-xs text-slate-500 font-medium">Ready to access your portal?</span>
              <div className="flex items-center gap-2.5">
                <button
                  type="button"
                  onClick={() => {
                    setShowDocsModal(false);
                    onRegisterClick();
                  }}
                  className="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-100 transition-colors"
                >
                  Open Registration
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setShowDocsModal(false);
                    onLoginClick();
                  }}
                  className="px-5 py-2 rounded-xl bg-[#005af5] text-white font-bold text-xs hover:bg-blue-700 transition-colors"
                >
                  Go to Login
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
