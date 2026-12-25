import React, { useEffect, useMemo, useState } from 'react';
import {
  Activity,
  BarChart3,
  CheckCircle2,
  ClipboardCopy,
  FileText,
  History,
  Lock,
  Plus,
  Printer,
  RotateCcw,
  Send,
  ShieldAlert,
  Trash2,
  Unlock,
  Upload
} from 'lucide-react';
import {
  CartesianGrid,
  Legend,
  Line,
  LineChart,
  ReferenceArea,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis
} from 'recharts';
import {
  ALL_PAIN_REGION_NAMES,
  GAIT_OPTIONS,
  JOINT_DATA,
  JOINT_HAS_SIDE,
  MMT_SCALE_FULL,
  MMT_SELECT_JOINTS,
  MUSCLE_TONE_DATA,
  MUSCLE_TONE_GROUPS,
  MUSCLE_TONE_SCALE,
  PATIENT_EDUCATION_OPTIONS,
  PHYSIO_SECTION_TOGGLES,
  ROM_SELECT_JOINTS
} from '../../lib/physioConstants';
import {
  readLocalRecords,
  STORAGE_KEYS,
  upsertLocalRecord
} from '../../lib/departmentHelpers';
import {
  evaluateReportEditAccess,
  loadReportEditRequests,
  submitReportEditRequest
} from '../../lib/reportEditAccess';
import { findOwnReportForSession, isReportAuthor, resolveReportLink } from '../../lib/reportOwnership';
import { isSupabaseConfigured, supabase } from '../../lib/supabase';
import {
  PhysioCaseRecord,
  PhysioJointTable,
  PhysioReportPayload,
  ReportEditRequestRecord
} from '../../types';
import { PhysioBodyPainMap } from './PhysioBodyPainMap';
import { PhysioLibraryModal } from './PhysioLibraryModal';
import { PhysioPrintView } from './PhysioPrintView';
import { ClinicalModuleProps } from './types';

function createEmptyReflexes(): NonNullable<PhysioReportPayload['neuro_reflexes']> {
  return {
    btr: { r: '', l: '', c: '' },
    ttr: { r: '', l: '', c: '' },
    ktr: { r: '', l: '', c: '' },
    atr: { r: '', l: '', c: '' },
    babinsky: { r: '', l: '', c: '' }
  };
}

function createEmptyNeurodynamics(): NonNullable<PhysioReportPayload['neuro_dynamics']> {
  return {
    slr: { r: '', l: '', c: '' },
    slump: { r: '', l: '', c: '' },
    pkb: { r: '', l: '', c: '' },
    ulnt1: { r: '', l: '', c: '' },
    ulnt2: { r: '', l: '', c: '' },
    ulnt3: { r: '', l: '', c: '' }
  };
}

function createBlankReport(
  athleteId: number,
  caseId: number,
  specialistId: number,
  specialistName: string,
  departmentId: number,
  phaseStep: 1 | 2 | 3 | 4 | 5,
  dob?: string,
  chiefComplaintPrefill?: string
): PhysioReportPayload {
  const today = new Date().toISOString().split('T')[0];
  return {
    case_id: caseId,
    athlete_id: athleteId,
    specialist_id: specialistId,
    specialist_name: specialistName,
    department_id: departmentId,
    report_date: today,
    dob: dob || '',
    referred_by: '',
    phase_step: phaseStep,
    workflow_status: 'Draft',
    visible_sections: [],
    other_enabled: false,
    other_assessment_details: '',
    chief_complaints: chiefComplaintPrefill ? { primary: chiefComplaintPrefill } : {},
    chief_complaints_list: [chiefComplaintPrefill || ''],
    hopi: '',
    past_medical_history: '',
    past_surgical_history: '',
    relevant_history: '',
    ongoing_medications: '',
    history_document_name: '',
    history_document_url: '',
    pain_location: '',
    vas_score: 0,
    pain_type: '',
    aggravating_factors: '',
    relieving_factors: '',
    pain_map_scores: {},
    pain_map_data: { regions: [], intensity: 0, notes: '' },
    neuro_reflexes: createEmptyReflexes(),
    neuro_dynamics: createEmptyNeurodynamics(),
    muscle_tone_data: [],
    neuro_balance: { sitting: '', standing: '' },
    neuro_coordination: { ul_l: '', ul_r: '', ll_l: '', ll_r: '', comments: '' },
    neuro_data: {
      reflexes: '',
      neuro_dynamics: '',
      muscle_tone: '',
      balance: '',
      coordination: ''
    },
    observation: { posture: '', gait: '', notes: '' },
    observation_local: [''],
    posture: '',
    gait: '',
    palpation: { tenderness: '', temperature: '', edema: '' },
    palpation_tenderness: [''],
    palpation_temperature: '',
    palpation_edema: '',
    rom_tables: [],
    mmt_tables: [],
    rom_data: [],
    mmt_data: [],
    joint_play_movement: '',
    accessory_joint_movement: '',
    additional_exam_notes: '',
    special_tests_notes: '',
    final_diagnosis: '',
    differential_diagnosis: '',
    investigation_assessment: '',
    special_tests: [],
    provisional_diagnosis: '',
    patient_education: [],
    patient_education_others: '',
    short_term_goals: '',
    long_term_goals: '',
    treatment_given: '',
    total_sessions_required: '',
    exercises_notes: '',
    home_advice: '',
    specialist_signature: specialistName,
    exercise_plan: [],
    treatment_plan: '',
    specialist_free_edit_used: false
  };
}

function normalizeLoadedReport(raw: PhysioReportPayload): PhysioReportPayload {
  const complaintsList =
    raw.chief_complaints_list && raw.chief_complaints_list.length > 0
      ? raw.chief_complaints_list
      : raw.chief_complaints?.primary
      ? [String(raw.chief_complaints.primary)]
      : [''];

  const localObs =
    raw.observation_local && raw.observation_local.length > 0
      ? raw.observation_local
      : raw.observation?.notes
      ? [String(raw.observation.notes)]
      : [''];

  const tenderness =
    raw.palpation_tenderness && raw.palpation_tenderness.length > 0
      ? raw.palpation_tenderness
      : raw.palpation?.tenderness
      ? [String(raw.palpation.tenderness)]
      : [''];

  const autoVisible: string[] = Array.isArray(raw.visible_sections) ? [...raw.visible_sections] : [];
  const pushIf = (id: string, cond: unknown) => {
    if (cond && !autoVisible.includes(id)) autoVisible.push(id);
  };
  pushIf('section-subjective', raw.hopi || raw.past_medical_history || raw.past_surgical_history || raw.relevant_history || raw.ongoing_medications || raw.history_document_name);
  pushIf('section-pain', raw.vas_score > 0 || raw.pain_location || raw.pain_type || raw.aggravating_factors || raw.relieving_factors || (raw.pain_map_scores && Object.keys(raw.pain_map_scores).length > 0));
  pushIf('section-observation', raw.posture || raw.gait || localObs.some((x) => x.trim() !== ''));
  pushIf('section-palpation', raw.palpation_temperature || raw.palpation_edema || tenderness.some((x) => x.trim() !== ''));
  pushIf('section-neuro', (raw.muscle_tone_data && raw.muscle_tone_data.length > 0) || raw.neuro_balance?.sitting || raw.neuro_balance?.standing || raw.neuro_coordination?.comments || raw.neuro_data?.reflexes);
  pushIf('section-examination', (raw.rom_tables && raw.rom_tables.length > 0) || (raw.mmt_tables && raw.mmt_tables.length > 0) || raw.rom_data?.length || raw.mmt_data?.length || raw.joint_play_movement || raw.accessory_joint_movement || raw.additional_exam_notes);
  pushIf('section-diagnosis', raw.special_tests_notes || raw.final_diagnosis || raw.differential_diagnosis || raw.investigation_assessment || raw.provisional_diagnosis || raw.special_tests?.length);
  pushIf('section-management', raw.short_term_goals || raw.long_term_goals || raw.treatment_given || raw.exercises_notes || raw.home_advice || raw.treatment_plan || (raw.patient_education && raw.patient_education.length > 0));

  return {
    ...raw,
    visible_sections: autoVisible,
    chief_complaints_list: complaintsList,
    pain_map_scores: raw.pain_map_scores || {},
    neuro_reflexes: raw.neuro_reflexes || createEmptyReflexes(),
    neuro_dynamics: raw.neuro_dynamics || createEmptyNeurodynamics(),
    muscle_tone_data: raw.muscle_tone_data || [],
    neuro_balance: raw.neuro_balance || { sitting: '', standing: '' },
    neuro_coordination: raw.neuro_coordination || { ul_l: '', ul_r: '', ll_l: '', ll_r: '', comments: '' },
    observation_local: localObs,
    posture: raw.posture ?? String(raw.observation?.posture || ''),
    gait: raw.gait ?? String(raw.observation?.gait || ''),
    palpation_tenderness: tenderness,
    palpation_temperature: raw.palpation_temperature ?? String(raw.palpation?.temperature || ''),
    palpation_edema: raw.palpation_edema ?? String(raw.palpation?.edema || ''),
    rom_tables: raw.rom_tables || [],
    mmt_tables: raw.mmt_tables || [],
    patient_education: raw.patient_education || [],
    final_diagnosis: raw.final_diagnosis ?? raw.provisional_diagnosis ?? '',
    exercises_notes: raw.exercises_notes ?? raw.treatment_plan ?? ''
  };
}

export const PhysioClinicalModule: React.FC<ClinicalModuleProps> = ({
  athlete,
  specialistId,
  specialistName,
  departmentId,
  sessionAllocationId,
  initialReportId,
  defaultView = 'entry',
  isReadOnly: propReadOnly = false,
  onSessionCompleted,
  onNotify
}) => {
  const [activeTab, setActiveTab] = useState<'entry' | 'report' | 'analytics'>(
    initialReportId && defaultView === 'entry' ? 'report' : defaultView
  );
  const [activeCase, setActiveCase] = useState<PhysioCaseRecord | null>(null);
  const [reports, setReports] = useState<PhysioReportPayload[]>([]);
  const [form, setForm] = useState<PhysioReportPayload>(() =>
    createBlankReport(athlete.id, 1, specialistId, specialistName, departmentId, 1, athlete.dob)
  );
  const [selectedRomJoint, setSelectedRomJoint] = useState('');
  const [selectedMmtJoint, setSelectedMmtJoint] = useState('');
  const [selectedToneJoint, setSelectedToneJoint] = useState('');
  const [gaitFocused, setGaitFocused] = useState(false);

  const [libraryModal, setLibraryModal] = useState<'specialTests' | 'exercises' | null>(null);
  const [printOpen, setPrintOpen] = useState(false);
  const [showReferralConfirm, setShowReferralConfirm] = useState(false);
  const [saving, setSaving] = useState(false);

  // Analytics filters matching specialist_clinical_workspace.php
  const [analyticsFrom, setAnalyticsFrom] = useState('');
  const [analyticsTo, setAnalyticsTo] = useState('');
  const [mmtShowLeft, setMmtShowLeft] = useState(true);
  const [mmtShowRight, setMmtShowRight] = useState(true);
  const [romShowLeft, setRomShowLeft] = useState(true);
  const [romShowRight, setRomShowRight] = useState(true);
  const [romFilterJoint, setRomFilterJoint] = useState('');
  const [romFilterMovement, setRomFilterMovement] = useState('');

  // Edit lock state in Report View (1-time free edit then IT unlock required)
  const [editRequests, setEditRequests] = useState<ReportEditRequestRecord[]>([]);
  useEffect(() => {
    loadReportEditRequests().then(setEditRequests);
  }, []);

  // Another specialist's report can be read, never changed
  const isOwnReport = isReportAuthor(form, specialistId);
  const editAccess = evaluateReportEditAccess(
    form.id,
    isOwnReport,
    Boolean(form.specialist_free_edit_used),
    editRequests,
    'physio_report'
  );
  const [unlockModalOpen, setUnlockModalOpen] = useState(false);
  const [unlockSubject, setUnlockSubject] = useState('Physiotherapy Report Edit Access Request');
  const [unlockReason, setUnlockReason] = useState('');

  const isPhaseCompleted = (activeCase?.physio_phase_step || form.phase_step) >= 5;
  const isReportViewMode = activeTab === 'report';
  const canEditInReportView = editAccess.canEdit;
  const requestPending = editAccess.hasPendingRequest;
  const isReadOnly =
    propReadOnly || !isOwnReport || isPhaseCompleted || (isReportViewMode && Boolean(form.id) && !canEditInReportView);

  // Load case + all physio reports for this athlete
  useEffect(() => {
    const allCases = readLocalRecords<PhysioCaseRecord>(STORAGE_KEYS.PHYSIO_CASES, []);
    const athleteCases = allCases.filter((c) => Number(c.athlete_id) === Number(athlete.id));
    let currentCase = athleteCases.find((c) => !c.closed_at) || athleteCases[0];
    if (!currentCase) {
      currentCase = {
        id: Date.now(),
        athlete_id: athlete.id,
        specialist_id: specialistId,
        assessment_name: `${athlete.full_name} — Physio Assessment`,
        primary_complaint: 'General Physiotherapy Case',
        current_phase: 'Initial',
        physio_phase_step: 1,
        physio_next_phase_requested: false,
        created_at: new Date().toISOString()
      };
      upsertLocalRecord(STORAGE_KEYS.PHYSIO_CASES, currentCase);
    }
    setActiveCase(currentCase);

    const allReports = readLocalRecords<PhysioReportPayload>(STORAGE_KEYS.PHYSIO_REPORTS, []);
    const athReports = allReports
      .filter((r) => Number(r.athlete_id) === Number(athlete.id))
      .sort((a, b) => (b.report_date || '').localeCompare(a.report_date || ''));
    setReports(athReports);

    const target = initialReportId
      ? athReports.find((r) => Number(r.id) === Number(initialReportId))
      : findOwnReportForSession(
          athReports.filter((r) => r.workflow_status === 'Draft'),
          sessionAllocationId,
          specialistId
        );

    if (target) {
      setForm(normalizeLoadedReport(target));
    } else {
      setForm(
        createBlankReport(
          athlete.id,
          currentCase.id,
          specialistId,
          specialistName,
          departmentId,
          currentCase.physio_phase_step,
          athlete.dob
        )
      );
    }
  }, [athlete.id, athlete.full_name, athlete.dob, specialistId, specialistName, departmentId, sessionAllocationId, initialReportId]);

  const phaseStep = activeCase?.physio_phase_step || form.phase_step || 1;
  const phaseGroup = phaseStep <= 1 ? 1 : phaseStep <= 3 ? 2 : 3;

  const isSectionVisible = (sectionId: string) =>
    (form.visible_sections || []).includes(sectionId);

  const toggleSection = (sectionId: string) => {
    setForm((prev) => {
      const cur = prev.visible_sections || [];
      const next = cur.includes(sectionId)
        ? cur.filter((x) => x !== sectionId)
        : [...cur, sectionId];
      return { ...prev, visible_sections: next };
    });
  };

  const toggleAllSections = () => {
    const allIds = PHYSIO_SECTION_TOGGLES.map((s) => s.id);
    const allOpen = allIds.every((id) => (form.visible_sections || []).includes(id));
    setForm((prev) => ({
      ...prev,
      visible_sections: allOpen ? [] : allIds
    }));
  };

  const updatePhaseStep = (targetStep: 1 | 2 | 3 | 4 | 5) => {
    if (!activeCase) return;
    if ((activeCase.physio_phase_step || 1) >= 5 && targetStep !== 1) {
      onNotify?.('Treatment is completed. Start Re-assessment to reopen the pathway.', 'warning');
      return;
    }
    const phaseNameMap: Record<number, PhysioCaseRecord['current_phase']> = {
      1: 'Initial',
      2: 'Progress',
      3: 'Reassessment',
      4: 'Reassessment',
      5: 'Discharged'
    };
    const updatedCase: PhysioCaseRecord = {
      ...activeCase,
      physio_phase_step: targetStep,
      current_phase: phaseNameMap[targetStep],
      closed_at: targetStep === 1 ? null : targetStep === 5 ? new Date().toISOString() : activeCase.closed_at,
      snc_referral_at: targetStep === 1 ? null : activeCase.snc_referral_at
    };
    upsertLocalRecord(STORAGE_KEYS.PHYSIO_CASES, updatedCase);
    setActiveCase(updatedCase);
    setForm((prev) => ({ ...prev, phase_step: targetStep }));
    onNotify?.(`Switched working phase to Step ${targetStep} (${phaseNameMap[targetStep]}).`, 'info');
  };

  const handleCopyFromPrevious = () => {
    if (reports.length === 0) {
      onNotify?.('No previous saved Physiotherapy notes found for this athlete.', 'warning');
      return;
    }
    if (
      !window.confirm(
        'Copy all fields from the last saved notes into the current report? This will overwrite current inputs.'
      )
    ) {
      return;
    }
    const prevLatest = normalizeLoadedReport(reports[0]);
    const currentDate = form.report_date;
    setForm({
      ...prevLatest,
      id: undefined,
      report_date: currentDate,
      phase_step: phaseStep,
      workflow_status: 'Draft',
      specialist_free_edit_used: false,
      specialist_signature: specialistName
    });
    onNotify?.(`Copied clinical notes from ${prevLatest.report_date}.`, 'success');
  };

  const handleHistoryFileUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (file.size > 1024 * 1024) {
      onNotify?.('File size exceeds the 1 MB maximum limit allowed by legacy upload.', 'warning');
      return;
    }
    const reader = new FileReader();
    reader.onload = () => {
      setForm((prev) => ({
        ...prev,
        history_document_name: file.name,
        history_document_url: typeof reader.result === 'string' ? reader.result : ''
      }));
      onNotify?.(`Attached history document: ${file.name}`, 'success');
    };
    reader.readAsDataURL(file);
  };

  // Pain Map sync
  const handlePainMapChange = (nextScores: Record<string, number>) => {
    const keys = Object.keys(nextScores)
      .filter((k) => Number(nextScores[k]) > 0)
      .sort((a, b) => Number(nextScores[b]) - Number(nextScores[a]));
    const summaryNames = keys.slice(0, 4).map((k) => ALL_PAIN_REGION_NAMES[k] || k);
    const locationStr = summaryNames.join(', ') + (keys.length > 4 ? '…' : '');
    setForm((prev) => ({
      ...prev,
      pain_map_scores: nextScores,
      pain_location: locationStr,
      pain_map_data: {
        regions: keys,
        intensity: Number(prev.vas_score || 0)
      }
    }));
  };

  // Muscle Tone joint builder
  const handleAddToneJoint = () => {
    const joint = selectedToneJoint;
    if (!joint) return;
    const movements = MUSCLE_TONE_DATA[joint] || ['Movement'];
    if ((form.muscle_tone_data || []).some((j) => j.joint === joint)) {
      onNotify?.(`${joint} muscle tone table is already added.`, 'info');
      return;
    }
    setForm((prev) => ({
      ...prev,
      muscle_tone_data: [
        ...(prev.muscle_tone_data || []),
        { joint, rows: movements.map((m) => ({ movement: m, l: '', r: '' })) }
      ]
    }));
    setSelectedToneJoint('');
  };

  const handleAddJointTable = (kind: 'rom' | 'mmt') => {
    const joint = kind === 'rom' ? selectedRomJoint : selectedMmtJoint;
    if (!joint) return;
    const key = kind === 'rom' ? 'rom_tables' : 'mmt_tables';
    const existing = form[key] || [];
    if (existing.some((t) => t.joint === joint)) {
      onNotify?.(`${joint} is already in the ${kind.toUpperCase()} table list.`, 'info');
      return;
    }
    const movements = JOINT_DATA[joint] || ['Movement'];
    const hasSide = Boolean(JOINT_HAS_SIDE[joint]);
    const newTable: PhysioJointTable = {
      joint,
      hasSide,
      rows: movements.map((m) => ({ movement: m, left: '', right: '', value: '' }))
    };
    setForm((prev) => ({
      ...prev,
      [key]: [...(prev[key] || []), newTable]
    }));
    if (kind === 'rom') setSelectedRomJoint('');
    else setSelectedMmtJoint('');
  };

  const buildPayloadForSave = (
    workflowAction: 'initial_save' | 'draft' | 'complete_treatment' | 'edit_save'
  ): PhysioReportPayload => {
    // Flatten ROM & MMT tables so Recovery Analytics works uniformly
    const flatRom: PhysioReportPayload['rom_data'] = [];
    for (const t of form.rom_tables || []) {
      for (const r of t.rows) {
        if (r.left || r.right || r.value) {
          flatRom.push({
            joint: t.joint,
            movement: r.movement,
            left: t.hasSide ? r.left : r.value || '',
            right: t.hasSide ? r.right : '',
            unit: '°'
          });
        }
      }
    }
    const flatMmt: PhysioReportPayload['mmt_data'] = [];
    for (const t of form.mmt_tables || []) {
      for (const r of t.rows) {
        if (r.left || r.right || r.value) {
          flatMmt.push({
            muscle: t.joint,
            movement: r.movement,
            left: t.hasSide ? r.left : r.value || '',
            right: t.hasSide ? r.right : ''
          });
        }
      }
    }

    const isEditingExisting = Boolean(form.id) && workflowAction === 'edit_save';
    const link = resolveReportLink(form, { sessionAllocationId, departmentId });
    return {
      ...form,
      id: form.id || Date.now(),
      case_id: activeCase?.id || form.case_id || 1,
      athlete_id: athlete.id,
      specialist_id: specialistId,
      specialist_name: form.specialist_signature || specialistName,
      department_id: link.departmentId,
      session_allocation_id: link.appointmentId,
      chief_complaints: {
        primary: (form.chief_complaints_list || []).filter(Boolean).join('; ')
      },
      observation: {
        posture: form.posture || '',
        gait: form.gait || '',
        notes: (form.observation_local || []).filter(Boolean).join('; ')
      },
      palpation: {
        tenderness: (form.palpation_tenderness || []).filter(Boolean).join('; '),
        temperature: form.palpation_temperature || '',
        edema: form.palpation_edema || ''
      },
      rom_data: flatRom,
      mmt_data: flatMmt,
      provisional_diagnosis: form.final_diagnosis || form.provisional_diagnosis || '',
      treatment_plan: form.exercises_notes || form.treatment_plan || '',
      workflow_action: workflowAction,
      workflow_status: workflowAction === 'draft' ? 'Draft' : 'Finalized',
      specialist_free_edit_used: isEditingExisting ? true : form.specialist_free_edit_used,
      created_at: form.created_at || new Date().toISOString()
    };
  };

  const handleSaveWorkflow = async (
    workflowAction: 'initial_save' | 'draft' | 'complete_treatment' | 'edit_save'
  ) => {
    if (!isOwnReport) {
      onNotify?.('This report was written by another specialist. Use "+ New Session" to write your own.', 'warning');
      return;
    }
    if (isPhaseCompleted && workflowAction !== 'edit_save') {
      onNotify?.('This treatment pathway is complete. Start Re-assessment to log new notes.', 'warning');
      return;
    }

    setSaving(true);
    try {
      const payload = buildPayloadForSave(workflowAction);

      // Persist in local store & optional Supabase
      const updatedReports = upsertLocalRecord<PhysioReportPayload>(
        STORAGE_KEYS.PHYSIO_REPORTS,
        payload
      )
        .filter((r) => Number(r.athlete_id) === Number(athlete.id))
        .sort((a, b) => (b.report_date || '').localeCompare(a.report_date || ''));
      setReports(updatedReports);
      setForm(normalizeLoadedReport(payload));

      // Advance case phase according to ajax_save_physio_report.php rules
      if (activeCase && workflowAction !== 'edit_save') {
        let nextStep: 1 | 2 | 3 | 4 | 5 = phaseStep;
        let nextPhase = activeCase.current_phase;
        let closedAt = activeCase.closed_at;
        if (workflowAction === 'initial_save' && phaseStep === 1) {
          nextStep = 2;
          nextPhase = 'Progress';
        } else if (workflowAction === 'complete_treatment' && phaseStep === 4) {
          nextStep = 5;
          nextPhase = 'Discharged';
          closedAt = new Date().toISOString();
        }
        const nextCase: PhysioCaseRecord = {
          ...activeCase,
          physio_phase_step: nextStep,
          current_phase: nextPhase,
          closed_at: closedAt
        };
        upsertLocalRecord(STORAGE_KEYS.PHYSIO_CASES, nextCase);
        setActiveCase(nextCase);
      }

      if (isSupabaseConfigured && sessionAllocationId) {
        try {
          await supabase
            .from('session_allocations')
            .update({ status: 'completed' })
            .eq('id', sessionAllocationId);
        } catch {
          // Best effort
        }
      }

      onSessionCompleted?.();
      onNotify?.(
        workflowAction === 'draft'
          ? 'Physiotherapy session draft saved.'
          : workflowAction === 'complete_treatment'
          ? 'Final treatment saved & case marked Discharged.'
          : workflowAction === 'edit_save'
          ? 'Report changes saved. One-time self-service edit is now locked.'
          : 'Initial Assessment saved & pathway advanced to Follow-up / Progress Notes.',
        'success'
      );
    } finally {
      setSaving(false);
    }
  };

  const handleReferToSncHod = () => {
    if (!activeCase) return;
    const updatedCase: PhysioCaseRecord = {
      ...activeCase,
      snc_referral_at: new Date().toISOString(),
      current_phase: 'Reassessment'
    };
    upsertLocalRecord(STORAGE_KEYS.PHYSIO_CASES, updatedCase);
    setActiveCase(updatedCase);
    setShowReferralConfirm(false);
    onNotify?.(
      `Referred ${athlete.full_name} to S&C HOD (${new Date().toLocaleDateString()}).`,
      'success'
    );
  };

  // Recovery Analytics calculations (mirrors ajax_get_physio_analytics.php)
  const filteredAnalyticsReports = useMemo(() => {
    return [...reports]
      .filter((r) => {
        if (analyticsFrom && (r.report_date || '') < analyticsFrom) return false;
        if (analyticsTo && (r.report_date || '') > analyticsTo) return false;
        return true;
      })
      .sort((a, b) => (a.report_date || '').localeCompare(b.report_date || ''));
  }, [reports, analyticsFrom, analyticsTo]);

  const vasAnalyticsSeries = useMemo(
    () =>
      filteredAnalyticsReports.map((r, idx) => ({
        date: r.report_date || `#${idx + 1}`,
        vas: Number(r.vas_score || 0)
      })),
    [filteredAnalyticsReports]
  );

  const mmtAnalyticsSeries = useMemo(() => {
    return filteredAnalyticsReports.map((r, idx) => {
      const firstRow = r.mmt_tables?.[0]?.rows?.[0];
      const flat = r.mmt_data?.[0];
      return {
        date: r.report_date || `#${idx + 1}`,
        left: firstRow ? Number(firstRow.left || firstRow.value || 0) : flat ? Number(flat.left || 0) : null,
        right: firstRow ? Number(firstRow.right || 0) : flat ? Number(flat.right || 0) : null
      };
    });
  }, [filteredAnalyticsReports]);

  const availableRomJoints = useMemo(() => {
    const s = new Set<string>();
    reports.forEach((r) => {
      r.rom_tables?.forEach((t) => s.add(t.joint));
      r.rom_data?.forEach((d) => s.add(d.joint));
    });
    return Array.from(s);
  }, [reports]);

  const effectiveRomJoint = romFilterJoint || availableRomJoints[0] || '';

  const availableRomMovements = useMemo(() => {
    const s = new Set<string>();
    reports.forEach((r) => {
      r.rom_tables
        ?.filter((t) => t.joint === effectiveRomJoint)
        .forEach((t) => t.rows.forEach((rw) => s.add(rw.movement)));
      r.rom_data
        ?.filter((d) => d.joint === effectiveRomJoint)
        .forEach((d) => s.add(d.movement));
    });
    return Array.from(s);
  }, [reports, effectiveRomJoint]);

  const effectiveRomMovement = romFilterMovement || availableRomMovements[0] || '';

  const romAnalyticsSeries = useMemo(() => {
    const parseDeg = (val?: string) => {
      const m = String(val || '').match(/-?\d+(\.\d+)?/);
      return m ? Number(m[0]) : null;
    };
    return filteredAnalyticsReports.map((r, idx) => {
      const tbl = r.rom_tables?.find((t) => t.joint === effectiveRomJoint);
      const rw = tbl?.rows?.find((row) => row.movement === effectiveRomMovement);
      const flat = r.rom_data?.find(
        (d) => d.joint === effectiveRomJoint && d.movement === effectiveRomMovement
      );
      return {
        date: r.report_date || `#${idx + 1}`,
        left: parseDeg(rw?.left ?? rw?.value ?? flat?.left),
        right: parseDeg(rw?.right ?? flat?.right)
      };
    });
  }, [filteredAnalyticsReports, effectiveRomJoint, effectiveRomMovement]);

  const currentGaitOption = GAIT_OPTIONS.find((g) => g.value === form.gait);
  const showChiefComplaints =
    reports.length === 0 || (form.chief_complaints_list || []).some((c) => c.trim() !== '');

  return (
    <div className="space-y-5">
      {/* Top Case Header & Mode Tabs matching specialist_clinical_workspace.php */}
      <div className="bg-white/95 rounded-3xl border border-slate-200 shadow-sm p-5 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
            <div>
              <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">
                {athlete.category === 'Visitor' ? 'Name' : 'Athlete'}
              </p>
              <p className="font-black text-slate-900">{athlete.full_name}</p>
            </div>
            <div>
              <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">
                Complaint
              </p>
              <p className="font-bold text-slate-700">
                {activeCase?.primary_complaint || 'General Physiotherapy Case'}
              </p>
            </div>
            <div>
              <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">
                Specialist
              </p>
              <p className="font-bold text-slate-700">{specialistName}</p>
            </div>
            <div>
              <p className="text-[10px] font-black uppercase tracking-wider text-slate-400">
                Current Phase
              </p>
              <p className="font-black text-sky-700">
                {phaseStep === 1
                  ? 'Initial Assessment'
                  : phaseStep <= 3
                  ? 'Follow - up/ Progress Notes'
                  : phaseStep === 4
                  ? 'Complete Treatment'
                  : 'Treatment completed'}
              </p>
            </div>
          </div>

          {/* Sub-View Switcher */}
          <div className="flex flex-wrap items-center gap-2">
            {(
              [
                { id: 'entry', label: 'Clinical Assessment', icon: FileText },
                { id: 'report', label: 'Report View', icon: History },
                { id: 'analytics', label: 'Recovery Analytics', icon: BarChart3 }
              ] as const
            ).map((tab) => {
              const Icon = tab.icon;
              return (
                <button
                  key={tab.id}
                  type="button"
                  onClick={() => setActiveTab(tab.id)}
                  className={`px-3.5 py-2 rounded-xl text-xs font-black flex items-center gap-1.5 transition ${
                    activeTab === tab.id
                      ? 'bg-[#005af5] text-white shadow-sm'
                      : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                  }`}
                >
                  <Icon className="w-3.5 h-3.5" />
                  {tab.label}
                </button>
              );
            })}
            <button
              type="button"
              onClick={() => setPrintOpen(true)}
              className="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black flex items-center gap-1.5"
            >
              <Printer className="w-3.5 h-3.5" />
              Print Report
            </button>
          </div>
        </div>

        {/* Jump to Phase Stepper (exact legacy 3-button stepper) */}
        <div className="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="text-[11px] font-black uppercase tracking-wider text-slate-700">
              Jump to phase
            </p>
            <p className="text-[11px] text-slate-400">
              This only changes the current working phase view.
            </p>
          </div>
          <div className="flex flex-wrap gap-2">
            {[
              { step: 1 as const, group: 1, label: 'Initial Assessment' },
              { step: 2 as const, group: 2, label: 'Follow - up/ Progress Notes' },
              { step: 4 as const, group: 3, label: 'Complete Treatment' }
            ].map((btn) => (
              <button
                key={btn.step}
                type="button"
                disabled={isPhaseCompleted}
                onClick={() => updatePhaseStep(btn.step)}
                className={`px-3.5 py-1.5 rounded-xl text-xs font-black border transition ${
                  phaseGroup === btn.group
                    ? 'bg-sky-600 text-white border-sky-600 shadow-sm'
                    : 'bg-white text-slate-700 border-slate-200 hover:border-sky-400 disabled:opacity-40'
                }`}
              >
                {btn.label}
              </button>
            ))}
          </div>
        </div>
      </div>

      {/* Phase 5 Completed Banner */}
      {isPhaseCompleted && (
        <div className="rounded-3xl bg-emerald-50 border border-emerald-200 p-6 flex flex-wrap items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <CheckCircle2 className="w-8 h-8 text-emerald-600" />
            <div>
              <h3 className="text-base font-black text-emerald-950">
                The Treatment for this Person is completed
              </h3>
              <p className="text-xs text-emerald-700">
                All case sessions are finalized and locked. Start Re-assessment to open a new clinical pathway.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={() => updatePhaseStep(1)}
            className="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black flex items-center gap-1.5"
          >
            <RotateCcw className="w-4 h-4" /> Start Re-assessment
          </button>
        </div>
      )}

      {/* RECOVERY ANALYTICS TAB */}
      {activeTab === 'analytics' && (
        <div className="space-y-5">
          {/* Date Filter Bar */}
          <div className="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-end justify-between gap-4">
            <div>
              <h3 className="text-sm font-black text-slate-900">
                Recovery Analytics ({filteredAnalyticsReports.length} sessions)
              </h3>
              <p className="text-xs text-slate-500">
                Time-series VAS pain trajectory, MMT stepped strength progression &amp; bilateral ROM degrees
              </p>
            </div>
            <div className="flex flex-wrap items-end gap-3 text-xs">
              <div>
                <label className="block text-[10px] font-black uppercase text-slate-500 mb-1">
                  From
                </label>
                <input
                  type="date"
                  value={analyticsFrom}
                  onChange={(e) => setAnalyticsFrom(e.target.value)}
                  className="px-3 py-1.5 rounded-xl border border-slate-200"
                />
              </div>
              <div>
                <label className="block text-[10px] font-black uppercase text-slate-500 mb-1">
                  To
                </label>
                <input
                  type="date"
                  value={analyticsTo}
                  onChange={(e) => setAnalyticsTo(e.target.value)}
                  className="px-3 py-1.5 rounded-xl border border-slate-200"
                />
              </div>
              <button
                type="button"
                onClick={() => {
                  setAnalyticsFrom('');
                  setAnalyticsTo('');
                }}
                className="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 font-bold text-slate-700"
              >
                Reset
              </button>
            </div>
          </div>

          {/* Chart 1: VAS Pain Trend with Recovery Zone (0-2) */}
          <div className="bg-white rounded-3xl border border-slate-200 p-5 space-y-3">
            <div className="flex items-center justify-between">
              <h4 className="text-sm font-black text-slate-900">Pain Trend (VAS Scale 0–10)</h4>
              <span className="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                Green band = Recovery Zone (0–2)
              </span>
            </div>
            <div className="h-64 w-full">
              <ResponsiveContainer width="100%" height="100%">
                <LineChart data={vasAnalyticsSeries}>
                  <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                  <XAxis dataKey="date" tick={{ fontSize: 11 }} />
                  <YAxis domain={[0, 10]} tick={{ fontSize: 11 }} />
                  <Tooltip />
                  <ReferenceArea y1={0} y2={2} fill="#10b981" fillOpacity={0.14} label="Recovery Zone" />
                  <Line
                    type="monotone"
                    dataKey="vas"
                    name="VAS Score"
                    stroke="#e11d48"
                    strokeWidth={3}
                    dot={{ r: 4 }}
                  />
                </LineChart>
              </ResponsiveContainer>
            </div>
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
            {/* Chart 2: MMT Strength Progress (stepped) */}
            <div className="bg-white rounded-3xl border border-slate-200 p-5 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <h4 className="text-sm font-black text-slate-900">Strength Progress (MMT 0–5)</h4>
                <div className="flex items-center gap-3 text-xs font-bold">
                  <label className="flex items-center gap-1 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={mmtShowLeft}
                      onChange={(e) => setMmtShowLeft(e.target.checked)}
                    />
                    Left
                  </label>
                  <label className="flex items-center gap-1 cursor-pointer">
                    <input
                      type="checkbox"
                      checked={mmtShowRight}
                      onChange={(e) => setMmtShowRight(e.target.checked)}
                    />
                    Right
                  </label>
                </div>
              </div>
              <div className="h-64 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={mmtAnalyticsSeries}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                    <XAxis dataKey="date" tick={{ fontSize: 11 }} />
                    <YAxis domain={[0, 5]} tick={{ fontSize: 11 }} />
                    <Tooltip />
                    <Legend />
                    {mmtShowLeft && (
                      <Line
                        type="stepAfter"
                        dataKey="left"
                        name="Left (0–5)"
                        stroke="#38bdf8"
                        strokeWidth={2.5}
                      />
                    )}
                    {mmtShowRight && (
                      <Line
                        type="stepAfter"
                        dataKey="right"
                        name="Right (0–5)"
                        stroke="#fb7185"
                        strokeWidth={2.5}
                      />
                    )}
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>

            {/* Chart 3: Mobility Comparison (ROM Degrees) */}
            <div className="bg-white rounded-3xl border border-slate-200 p-5 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <h4 className="text-sm font-black text-slate-900">Mobility Comparison (ROM °)</h4>
                <div className="flex flex-wrap items-center gap-2 text-xs">
                  <select
                    value={effectiveRomJoint}
                    onChange={(e) => {
                      setRomFilterJoint(e.target.value);
                      setRomFilterMovement('');
                    }}
                    className="px-2 py-1 rounded-lg border border-slate-200 font-bold"
                  >
                    {availableRomJoints.length === 0 ? (
                      <option value="">No ROM data</option>
                    ) : (
                      availableRomJoints.map((j) => (
                        <option key={j} value={j}>
                          {j}
                        </option>
                      ))
                    )}
                  </select>
                  <select
                    value={effectiveRomMovement}
                    onChange={(e) => setRomFilterMovement(e.target.value)}
                    className="px-2 py-1 rounded-lg border border-slate-200 font-bold"
                  >
                    {availableRomMovements.length === 0 ? (
                      <option value="">Movement</option>
                    ) : (
                      availableRomMovements.map((m) => (
                        <option key={m} value={m}>
                          {m}
                        </option>
                      ))
                    )}
                  </select>
                  <label className="flex items-center gap-1 font-bold">
                    <input
                      type="checkbox"
                      checked={romShowLeft}
                      onChange={(e) => setRomShowLeft(e.target.checked)}
                    />
                    L
                  </label>
                  <label className="flex items-center gap-1 font-bold">
                    <input
                      type="checkbox"
                      checked={romShowRight}
                      onChange={(e) => setRomShowRight(e.target.checked)}
                    />
                    R
                  </label>
                </div>
              </div>
              <div className="h-64 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={romAnalyticsSeries}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                    <XAxis dataKey="date" tick={{ fontSize: 11 }} />
                    <YAxis tick={{ fontSize: 11 }} />
                    <Tooltip />
                    <Legend />
                    {romShowLeft && (
                      <Line
                        type="monotone"
                        dataKey="left"
                        name="Left (°)"
                        stroke="#0ea5e9"
                        strokeWidth={2.5}
                      />
                    )}
                    {romShowRight && (
                      <Line
                        type="monotone"
                        dataKey="right"
                        name="Right (°)"
                        stroke="#e11d48"
                        strokeWidth={2.5}
                      />
                    )}
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* REPORT FORM / REPORT VIEW GRID */}
      {activeTab !== 'analytics' && (
        <div className={isReportViewMode ? 'grid grid-cols-1 lg:grid-cols-12 gap-5 items-start' : ''}>
          {/* Left History Timeline (matching physio_report_view.php lg:col-span-4) */}
          {isReportViewMode && (
            <aside className="lg:col-span-4 bg-white rounded-3xl border border-slate-200 shadow-sm p-5 space-y-3 no-print">
              <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                  <p className="text-[10px] font-black uppercase tracking-widest text-sky-600">
                    Legacy Timeline
                  </p>
                  <h3 className="text-base font-black text-slate-900">History Timeline</h3>
                </div>
                <button
                  type="button"
                  onClick={() => {
                    setForm(
                      createBlankReport(
                        athlete.id,
                        activeCase?.id || 1,
                        specialistId,
                        specialistName,
                        departmentId,
                        phaseStep,
                        athlete.dob
                      )
                    );
                    setActiveTab('entry');
                  }}
                  className="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 text-[11px] font-black"
                >
                  + New Session
                </button>
              </div>

              {reports.length === 0 ? (
                <p className="text-xs text-slate-400 italic py-4 text-center">
                  No saved physiotherapy reports yet.
                </p>
              ) : (
                <div className="space-y-2 max-h-[600px] overflow-y-auto pr-1">
                  {reports.map((rep, idx) => {
                    const isCurrent = rep.id && rep.id === form.id;
                    return (
                      <div
                        key={rep.id || idx}
                        className={`p-3 rounded-2xl border transition flex items-center justify-between gap-2 ${
                          isCurrent
                            ? 'bg-sky-50 border-sky-300'
                            : 'bg-slate-50/70 border-slate-200 hover:bg-white'
                        }`}
                      >
                        <div>
                          <p className="text-xs font-black text-slate-800">
                            {rep.workflow_status || 'Finalized'} Report #{reports.length - idx}
                          </p>
                          <p className="text-[11px] text-slate-500">
                            {rep.report_date} · VAS {rep.vas_score}/10
                          </p>
                        </div>
                        {isCurrent ? (
                          <span className="px-2 py-0.5 rounded-full bg-sky-600 text-white text-[10px] font-black">
                            Current
                          </span>
                        ) : (
                          <button
                            type="button"
                            onClick={() => setForm(normalizeLoadedReport(rep))}
                            className="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-sky-400 text-[11px] font-bold text-slate-700"
                          >
                            View Report
                          </button>
                        )}
                      </div>
                    );
                  })}
                </div>
              )}
            </aside>
          )}

          {/* Main Report Sheet (#physio-report-root) */}
          <div className={isReportViewMode ? 'lg:col-span-8' : ''}>
            <div className="mx-auto max-w-5xl bg-white rounded-3xl border border-slate-200 shadow-lg overflow-hidden">
              {/* Report View Lock Status Bar */}
              {isReportViewMode && form.id && (
                <div className="px-6 py-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                  <div className="flex items-center gap-2 text-xs">
                    {canEditInReportView ? (
                      <span className="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-black flex items-center gap-1">
                        <Unlock className="w-3.5 h-3.5" />
                        {form.specialist_free_edit_used
                          ? 'Unlocked via IT Grant — save when done'
                          : 'Edit mode — 1 free self-service edit available'}
                      </span>
                    ) : requestPending ? (
                      <span className="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-black flex items-center gap-1">
                        <Lock className="w-3.5 h-3.5" /> Edit request pending IT review
                      </span>
                    ) : (
                      <span className="px-2.5 py-1 rounded-full bg-slate-200 text-slate-700 font-black flex items-center gap-1">
                        <Lock className="w-3.5 h-3.5" /> {isOwnReport ? 'Finalized Report (Locked)' : 'Written by another specialist (read-only)'}
                      </span>
                    )}
                  </div>

                  {isOwnReport && !canEditInReportView && !requestPending && (
                    <button
                      type="button"
                      onClick={() => setUnlockModalOpen(true)}
                      className="px-3.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-black"
                    >
                      Request Edit Access
                    </button>
                  )}
                </div>
              )}

              <fieldset disabled={isReadOnly} className="p-6 sm:p-8 space-y-8 border-0 m-0 min-w-0">
                {/* Report Header Metadata */}
                <div className="border-b border-slate-200 pb-6 space-y-5">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-2xl font-black text-sky-600">Physiotherapy Report</h2>
                    <span className="text-xs font-semibold text-slate-500">
                      Current Date: {new Date().toLocaleDateString()}
                    </span>
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-xs">
                    <div>
                      <label className="block font-bold text-slate-600 mb-1">Athlete Name</label>
                      <input
                        type="text"
                        value={athlete.full_name}
                        disabled
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 font-semibold"
                      />
                    </div>
                    <div>
                      <label className="block font-bold text-slate-600 mb-1">Athlete ID</label>
                      <input
                        type="text"
                        value={String(athlete.id)}
                        disabled
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 font-semibold"
                      />
                    </div>
                    <div>
                      <label className="block font-bold text-slate-600 mb-1">Date of Birth</label>
                      <input
                        type="date"
                        value={form.dob || ''}
                        onChange={(e) => setForm({ ...form, dob: e.target.value })}
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                    <div>
                      <label className="block font-bold text-slate-600 mb-1">Report Date</label>
                      <input
                        type="date"
                        value={form.report_date}
                        onChange={(e) => setForm({ ...form, report_date: e.target.value })}
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                    <div className="sm:col-span-2">
                      <label className="block font-bold text-slate-600 mb-1">Referred by</label>
                      <input
                        type="text"
                        placeholder="Enter referral name"
                        value={form.referred_by || ''}
                        onChange={(e) => setForm({ ...form, referred_by: e.target.value })}
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                  </div>

                  {/* Dynamic Chief Complaints List */}
                  {showChiefComplaints && (
                    <div className="space-y-2 pt-2">
                      <div className="flex items-center justify-between">
                        <label className="text-xs font-black uppercase tracking-wider text-slate-700">
                          Chief complaints
                        </label>
                        {!isReadOnly && (
                          <button
                            type="button"
                            onClick={() =>
                              setForm({
                                ...form,
                                chief_complaints_list: [...(form.chief_complaints_list || ['']), '']
                              })
                            }
                            className="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 text-xs font-black flex items-center gap-1"
                          >
                            <Plus className="w-3.5 h-3.5" /> Add
                          </button>
                        )}
                      </div>
                      <div className="space-y-2">
                        {(form.chief_complaints_list || ['']).map((complaint, idx) => (
                          <div key={idx} className="flex items-center gap-2">
                            <input
                              type="text"
                              placeholder="Enter chief complaint"
                              value={complaint}
                              onChange={(e) => {
                                const next = [...(form.chief_complaints_list || [''])];
                                next[idx] = e.target.value;
                                setForm({ ...form, chief_complaints_list: next });
                              }}
                              className="flex-1 px-3 py-2 rounded-xl border border-slate-200 text-xs outline-none focus:border-sky-500"
                            />
                            {!isReadOnly && (form.chief_complaints_list || []).length > 1 && (
                              <button
                                type="button"
                                onClick={() =>
                                  setForm({
                                    ...form,
                                    chief_complaints_list: (
                                      form.chief_complaints_list || []
                                    ).filter((_, i) => i !== idx)
                                  })
                                }
                                className="p-2 text-rose-500 hover:bg-rose-50 rounded-lg"
                              >
                                <Trash2 className="w-4 h-4" />
                              </button>
                            )}
                          </div>
                        ))}
                      </div>
                    </div>
                  )}
                </div>

                {/* Section Visibility Checkboxes (9 exact toggles matching .section-visibility-wrapper) */}
                {!isReadOnly && (
                  <div className="rounded-2xl bg-slate-50 border border-slate-200 p-4 space-y-3 no-print">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <h3 className="text-xs font-black uppercase tracking-wider text-slate-700">
                          Section visibility
                        </h3>
                        <p className="text-[11px] text-slate-500">
                          Check any clinical section below to reveal and document it in this report.
                        </p>
                      </div>
                      <button
                        type="button"
                        onClick={toggleAllSections}
                        className="px-3 py-1 rounded-lg bg-white border border-slate-200 hover:border-sky-400 text-[11px] font-black text-sky-700"
                      >
                        Toggle All Sections
                      </button>
                    </div>
                    <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 text-xs font-semibold text-slate-700">
                      {PHYSIO_SECTION_TOGGLES.map((sec) => (
                        <label
                          key={sec.id}
                          className="flex items-center gap-2 bg-white px-2.5 py-2 rounded-xl border border-slate-200 cursor-pointer hover:border-sky-400"
                        >
                          <input
                            type="checkbox"
                            checked={isSectionVisible(sec.id)}
                            onChange={() => toggleSection(sec.id)}
                            className="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                          />
                          <span>{sec.label}</span>
                        </label>
                      ))}
                      <label className="flex items-center gap-2 bg-white px-2.5 py-2 rounded-xl border border-slate-200 cursor-pointer hover:border-sky-400">
                        <input
                          type="checkbox"
                          checked={Boolean(form.other_enabled)}
                          onChange={(e) => setForm({ ...form, other_enabled: e.target.checked })}
                          className="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                        />
                        <span>Other</span>
                      </label>
                    </div>

                    {form.other_enabled && (
                      <div className="pt-2">
                        <label className="block text-xs font-bold text-slate-600 mb-1">
                          Other assessment details
                        </label>
                        <textarea
                          rows={3}
                          placeholder="Enter other assessment details"
                          value={form.other_assessment_details || ''}
                          onChange={(e) =>
                            setForm({ ...form, other_assessment_details: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs outline-none focus:border-sky-500"
                        />
                      </div>
                    )}
                  </div>
                )}

                {/* SECTION 1: 1. History (#section-subjective) */}
                {isSectionVisible('section-subjective') && (
                  <section id="section-subjective" className="space-y-4 rounded-2xl border border-slate-200 p-5">
                    <h3 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                      1. History
                    </h3>
                    <div className="space-y-4 text-xs">
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          History of Present Illness (HOPI)
                        </label>
                        <textarea
                          rows={4}
                          value={form.hopi}
                          onChange={(e) => setForm({ ...form, hopi: e.target.value })}
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">
                            Past Medical History
                          </label>
                          <textarea
                            rows={3}
                            value={form.past_medical_history}
                            onChange={(e) =>
                              setForm({ ...form, past_medical_history: e.target.value })
                            }
                            className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                          />
                        </div>
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">
                            Past Trauma / Surgical History
                          </label>
                          <textarea
                            rows={3}
                            value={form.past_surgical_history || ''}
                            onChange={(e) =>
                              setForm({ ...form, past_surgical_history: e.target.value })
                            }
                            className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                          />
                        </div>
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">
                            Relevant History
                          </label>
                          <textarea
                            rows={3}
                            value={form.relevant_history || ''}
                            onChange={(e) =>
                              setForm({ ...form, relevant_history: e.target.value })
                            }
                            className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                          />
                        </div>
                        <div>
                          <label className="block font-bold text-slate-700 mb-1">
                            Ongoing Medications (if any)
                          </label>
                          <textarea
                            rows={3}
                            value={form.ongoing_medications || ''}
                            onChange={(e) =>
                              setForm({ ...form, ongoing_medications: e.target.value })
                            }
                            className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                          />
                        </div>
                      </div>

                      {/* Upload Documents (Max 1 MB) */}
                      <div className="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2">
                        <label className="block font-bold text-slate-700">
                          Upload Documents (Max 1 MB) — PDF / Image / TXT
                        </label>
                        <div className="flex flex-wrap items-center gap-3">
                          <label className="px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:border-sky-400 text-xs font-bold text-slate-700 cursor-pointer flex items-center gap-1.5">
                            <Upload className="w-3.5 h-3.5 text-sky-600" />
                            Choose Document
                            <input
                              type="file"
                              accept=".pdf,.png,.jpg,.jpeg,.gif,.webp,.txt,application/pdf,image/*,text/plain"
                              onChange={handleHistoryFileUpload}
                              className="hidden"
                            />
                          </label>
                          {form.history_document_name && (
                            <span className="text-xs font-bold text-emerald-700">
                              Uploaded: {form.history_document_name}
                            </span>
                          )}
                        </div>
                        {form.history_document_url &&
                          form.history_document_name &&
                          /\.(png|jpg|jpeg|gif|webp)$/i.test(form.history_document_name) && (
                            <img
                              src={form.history_document_url}
                              alt={form.history_document_name}
                              className="max-h-56 rounded-xl border border-slate-200 mt-2"
                            />
                          )}
                      </div>
                    </div>
                  </section>
                )}

                {/* SECTION 2: 2. Pain Assessment (#section-pain) */}
                {isSectionVisible('section-pain') && (
                  <section id="section-pain" className="space-y-5 rounded-2xl border border-slate-200 p-5">
                    <h3 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                      2. Pain Assessment
                    </h3>

                    <PhysioBodyPainMap
                      scores={form.pain_map_scores || {}}
                      onChange={handlePainMapChange}
                      readOnly={isReadOnly}
                    />

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs pt-2">
                      <div>
                        <div className="flex items-center justify-between mb-1">
                          <label className="font-bold text-slate-700">VAS Scale (0–10)</label>
                          <span className="font-black text-rose-600 text-sm">
                            {form.vas_score}/10
                          </span>
                        </div>
                        <input
                          type="range"
                          min={0}
                          max={10}
                          value={form.vas_score}
                          onChange={(e) =>
                            setForm({ ...form, vas_score: Number(e.target.value) })
                          }
                          className="w-full h-2.5 rounded-lg appearance-none bg-gradient-to-r from-emerald-400 via-amber-400 to-rose-600 cursor-pointer"
                        />
                        <div className="flex justify-between text-[10px] font-bold text-slate-400 mt-1">
                          <span>0 (No Pain)</span>
                          <span>5 (Moderate)</span>
                          <span>10 (Severe)</span>
                        </div>
                      </div>

                      <div>
                        <label className="block font-bold text-slate-700 mb-1">Type of Pain</label>
                        <select
                          value={form.pain_type}
                          onChange={(e) => setForm({ ...form, pain_type: e.target.value })}
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500 bg-white"
                        >
                          <option value="">Select type</option>
                          <option value="Sharp">Sharp</option>
                          <option value="Dull">Dull</option>
                          <option value="Aching">Aching</option>
                          <option value="Burning">Burning</option>
                        </select>
                      </div>

                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Aggravating Factors
                        </label>
                        <textarea
                          rows={2}
                          placeholder="What makes the pain worse?"
                          value={form.aggravating_factors}
                          onChange={(e) =>
                            setForm({ ...form, aggravating_factors: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>

                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Relieving Factors
                        </label>
                        <textarea
                          rows={2}
                          placeholder="What makes the pain better?"
                          value={form.relieving_factors}
                          onChange={(e) =>
                            setForm({ ...form, relieving_factors: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                    </div>
                  </section>
                )}

                {/* SECTION 3: 3. Neuro Assessment (#section-neuro) */}
                {isSectionVisible('section-neuro') && (
                  <section id="section-neuro" className="space-y-6 rounded-2xl border border-slate-200 p-5 text-xs">
                    <h3 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                      3. Neuro Assessment
                    </h3>

                    {/* 3A. Reflexes Table */}
                    <div className="space-y-2">
                      <div className="flex items-center justify-between">
                        <h4 className="font-black text-slate-800">Reflexes</h4>
                        <span className="text-[11px] font-semibold text-slate-500">
                          + Hyper reflex; - Hypo reflex
                        </span>
                      </div>
                      <div className="overflow-x-auto rounded-xl border border-slate-200">
                        <table className="min-w-full divide-y divide-slate-200 text-left">
                          <thead className="bg-slate-50">
                            <tr>
                              <th className="px-3 py-2 font-bold">Test</th>
                              <th className="px-3 py-2 font-bold text-center">R</th>
                              <th className="px-3 py-2 font-bold text-center">L</th>
                              <th className="px-3 py-2 font-bold">Comments</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-slate-200 bg-white">
                            {(['btr', 'ttr', 'ktr', 'atr'] as const).map((key) => {
                              const row = form.neuro_reflexes?.[key] || { r: '', l: '', c: '' };
                              return (
                                <tr key={key}>
                                  <td className="px-3 py-2 font-black uppercase text-slate-700">
                                    {key.toUpperCase()}
                                  </td>
                                  {(['r', 'l'] as const).map((side) => (
                                    <td key={side} className="px-3 py-2 text-center">
                                      <div className="inline-flex items-center gap-2.5">
                                        {(['+', '-', 'normal'] as const).map((opt) => (
                                          <label key={opt} className="inline-flex items-center gap-1 cursor-pointer">
                                            <input
                                              type="radio"
                                              name={`neuro_${key}_${side}`}
                                              checked={row[side] === opt}
                                              onChange={() =>
                                                setForm({
                                                  ...form,
                                                  neuro_reflexes: {
                                                    ...(form.neuro_reflexes || createEmptyReflexes()),
                                                    [key]: { ...row, [side]: opt }
                                                  }
                                                })
                                              }
                                            />
                                            <span>{opt}</span>
                                          </label>
                                        ))}
                                      </div>
                                    </td>
                                  ))}
                                  <td className="px-3 py-2">
                                    <input
                                      type="text"
                                      value={row.c}
                                      onChange={(e) =>
                                        setForm({
                                          ...form,
                                          neuro_reflexes: {
                                            ...(form.neuro_reflexes || createEmptyReflexes()),
                                            [key]: { ...row, c: e.target.value }
                                          }
                                        })
                                      }
                                      className="w-full px-2 py-1 rounded border border-slate-200 outline-none focus:border-sky-500"
                                    />
                                  </td>
                                </tr>
                              );
                            })}
                            <tr>
                              <td className="px-3 py-2 font-black text-slate-700">Babinsky</td>
                              <td className="px-3 py-2">
                                <input
                                  type="text"
                                  value={form.neuro_reflexes?.babinsky.r || ''}
                                  onChange={(e) =>
                                    setForm({
                                      ...form,
                                      neuro_reflexes: {
                                        ...(form.neuro_reflexes || createEmptyReflexes()),
                                        babinsky: {
                                          ...(form.neuro_reflexes?.babinsky || { r: '', l: '', c: '' }),
                                          r: e.target.value
                                        }
                                      }
                                    })
                                  }
                                  className="w-full px-2 py-1 rounded border border-slate-200 text-center"
                                />
                              </td>
                              <td className="px-3 py-2">
                                <input
                                  type="text"
                                  value={form.neuro_reflexes?.babinsky.l || ''}
                                  onChange={(e) =>
                                    setForm({
                                      ...form,
                                      neuro_reflexes: {
                                        ...(form.neuro_reflexes || createEmptyReflexes()),
                                        babinsky: {
                                          ...(form.neuro_reflexes?.babinsky || { r: '', l: '', c: '' }),
                                          l: e.target.value
                                        }
                                      }
                                    })
                                  }
                                  className="w-full px-2 py-1 rounded border border-slate-200 text-center"
                                />
                              </td>
                              <td className="px-3 py-2">
                                <input
                                  type="text"
                                  value={form.neuro_reflexes?.babinsky.c || ''}
                                  onChange={(e) =>
                                    setForm({
                                      ...form,
                                      neuro_reflexes: {
                                        ...(form.neuro_reflexes || createEmptyReflexes()),
                                        babinsky: {
                                          ...(form.neuro_reflexes?.babinsky || { r: '', l: '', c: '' }),
                                          c: e.target.value
                                        }
                                      }
                                    })
                                  }
                                  className="w-full px-2 py-1 rounded border border-slate-200"
                                />
                              </td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </div>

                    {/* 3B. Neurodynamics Table */}
                    <div className="space-y-2">
                      <h4 className="font-black text-slate-800">Neurodynamics</h4>
                      <div className="overflow-x-auto rounded-xl border border-slate-200">
                        <table className="min-w-full divide-y divide-slate-200 text-left">
                          <thead className="bg-slate-50">
                            <tr>
                              <th className="px-3 py-2 font-bold">Tests</th>
                              <th className="px-3 py-2 font-bold">R</th>
                              <th className="px-3 py-2 font-bold">L</th>
                              <th className="px-3 py-2 font-bold">Sensitive component</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-slate-200 bg-white">
                            {(['slr', 'slump', 'pkb', 'ulnt1', 'ulnt2', 'ulnt3'] as const).map((key) => {
                              const row = form.neuro_dynamics?.[key] || { r: '', l: '', c: '' };
                              return (
                                <tr key={key}>
                                  <td className="px-3 py-2 font-black uppercase text-slate-700">
                                    {key.toUpperCase()}
                                  </td>
                                  <td className="px-3 py-1.5">
                                    <input
                                      type="text"
                                      value={row.r}
                                      onChange={(e) =>
                                        setForm({
                                          ...form,
                                          neuro_dynamics: {
                                            ...(form.neuro_dynamics || createEmptyNeurodynamics()),
                                            [key]: { ...row, r: e.target.value }
                                          }
                                        })
                                      }
                                      className="w-full px-2 py-1 rounded border border-slate-200"
                                    />
                                  </td>
                                  <td className="px-3 py-1.5">
                                    <input
                                      type="text"
                                      value={row.l}
                                      onChange={(e) =>
                                        setForm({
                                          ...form,
                                          neuro_dynamics: {
                                            ...(form.neuro_dynamics || createEmptyNeurodynamics()),
                                            [key]: { ...row, l: e.target.value }
                                          }
                                        })
                                      }
                                      className="w-full px-2 py-1 rounded border border-slate-200"
                                    />
                                  </td>
                                  <td className="px-3 py-1.5">
                                    <input
                                      type="text"
                                      value={row.c}
                                      onChange={(e) =>
                                        setForm({
                                          ...form,
                                          neuro_dynamics: {
                                            ...(form.neuro_dynamics || createEmptyNeurodynamics()),
                                            [key]: { ...row, c: e.target.value }
                                          }
                                        })
                                      }
                                      className="w-full px-2 py-1 rounded border border-slate-200"
                                    />
                                  </td>
                                </tr>
                              );
                            })}
                          </tbody>
                        </table>
                      </div>
                    </div>

                    {/* 3C. Muscle Tone (Modified Ashworth 0-4) */}
                    <div className="space-y-3">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <h4 className="font-black text-slate-800">Muscle Tone (Ashworth 0–4)</h4>
                        {!isReadOnly && (
                          <div className="flex items-center gap-2">
                            <select
                              value={selectedToneJoint}
                              onChange={(e) => setSelectedToneJoint(e.target.value)}
                              className="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white font-semibold"
                            >
                              <option value="">Select Region...</option>
                              {MUSCLE_TONE_GROUPS.map((grp) => (
                                <optgroup key={grp.group} label={grp.group}>
                                  {grp.joints.map((j) => (
                                    <option key={j} value={j}>
                                      {j}
                                    </option>
                                  ))}
                                </optgroup>
                              ))}
                            </select>
                            <button
                              type="button"
                              onClick={handleAddToneJoint}
                              className="px-3 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-black"
                            >
                              + Add Region
                            </button>
                          </div>
                        )}
                      </div>

                      <div className="rounded-xl bg-slate-50 border border-slate-200 p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2 text-[11px] text-slate-600">
                        {Object.entries(MUSCLE_TONE_SCALE).map(([grade, desc]) => (
                          <div key={grade}>
                            <span className="font-black text-slate-900">{grade}:</span> {desc}
                          </div>
                        ))}
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {(form.muscle_tone_data || []).map((tbl, tIdx) => (
                          <div
                            key={tbl.joint}
                            className="relative rounded-xl border border-slate-200 bg-white overflow-hidden"
                          >
                            {!isReadOnly && (
                              <button
                                type="button"
                                onClick={() =>
                                  setForm({
                                    ...form,
                                    muscle_tone_data: (form.muscle_tone_data || []).filter(
                                      (_, i) => i !== tIdx
                                    )
                                  })
                                }
                                className="absolute right-3 top-2 text-rose-500 text-[11px] font-black"
                              >
                                Remove
                              </button>
                            )}
                            <table className="min-w-full divide-y divide-slate-200 text-center">
                              <thead className="bg-slate-50">
                                <tr>
                                  <th
                                    rowSpan={2}
                                    className="px-3 py-2 border-r border-slate-200 text-left font-black uppercase"
                                  >
                                    {tbl.joint}
                                  </th>
                                  <th colSpan={2} className="px-2 py-1 border-b border-slate-200 font-bold">
                                    Assessment
                                  </th>
                                </tr>
                                <tr className="bg-slate-100/70">
                                  <th className="px-2 py-1 border-r border-slate-200 font-bold">L</th>
                                  <th className="px-2 py-1 font-bold">R</th>
                                </tr>
                              </thead>
                              <tbody className="divide-y divide-slate-200">
                                {tbl.rows.map((r, rIdx) => (
                                  <tr key={r.movement}>
                                    <td className="px-3 py-1.5 border-r border-slate-200 text-left font-semibold text-slate-700">
                                      {r.movement}
                                    </td>
                                    {(['l', 'r'] as const).map((side) => (
                                      <td key={side} className="p-1.5 border-r border-slate-200 align-top">
                                        <select
                                          value={r[side]}
                                          onChange={(e) => {
                                            const copy = [...(form.muscle_tone_data || [])];
                                            copy[tIdx].rows[rIdx] = {
                                              ...copy[tIdx].rows[rIdx],
                                              [side]: e.target.value
                                            };
                                            setForm({ ...form, muscle_tone_data: copy });
                                          }}
                                          className="w-full text-center font-bold text-sky-700 bg-transparent outline-none"
                                        >
                                          <option value="">-</option>
                                          {['0', '1', '2', '3', '4'].map((g) => (
                                            <option key={g} value={g}>
                                              {g}
                                            </option>
                                          ))}
                                        </select>
                                        {r[side] && MUSCLE_TONE_SCALE[r[side]] && (
                                          <p className="text-[9px] text-slate-500 mt-0.5 leading-tight">
                                            {MUSCLE_TONE_SCALE[r[side]]}
                                          </p>
                                        )}
                                      </td>
                                    ))}
                                  </tr>
                                ))}
                              </tbody>
                            </table>
                          </div>
                        ))}
                      </div>
                    </div>

                    {/* 3D. Balance & Coordination */}
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
                      <div className="space-y-2">
                        <h4 className="font-black text-slate-800">Balance disorders</h4>
                        <div className="rounded-xl border border-slate-200 overflow-hidden">
                          <table className="min-w-full divide-y divide-slate-200 text-left">
                            <tbody className="divide-y divide-slate-200 bg-white">
                              {(['sitting', 'standing'] as const).map((pos) => (
                                <tr key={pos}>
                                  <th className="px-3 py-2 bg-slate-50 font-bold capitalize w-28">
                                    {pos}
                                  </th>
                                  <td className="px-3 py-2">
                                    <div className="flex flex-wrap gap-3">
                                      {(['Normal', 'Good', 'Poor', 'Not possible'] as const).map((opt) => (
                                        <label key={opt} className="inline-flex items-center gap-1 cursor-pointer">
                                          <input
                                            type="radio"
                                            name={`bal_${pos}`}
                                            checked={form.neuro_balance?.[pos] === opt}
                                            onChange={() =>
                                              setForm({
                                                ...form,
                                                neuro_balance: {
                                                  ...(form.neuro_balance || { sitting: '', standing: '' }),
                                                  [pos]: opt
                                                }
                                              })
                                            }
                                          />
                                          <span>{opt}</span>
                                        </label>
                                      ))}
                                    </div>
                                  </td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                        </div>
                      </div>

                      <div className="space-y-2">
                        <h4 className="font-black text-slate-800">Coordination</h4>
                        <div className="rounded-xl border border-slate-200 overflow-hidden">
                          <table className="min-w-full divide-y divide-slate-200 text-center">
                            <thead className="bg-slate-50">
                              <tr>
                                <th className="px-2 py-1.5 text-left font-bold">Limb</th>
                                {(['Good', 'Poor', 'Not Possible'] as const).map((hdr) => (
                                  <th key={hdr} className="px-2 py-1.5 font-bold">
                                    {hdr} (L | R)
                                  </th>
                                ))}
                              </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200 bg-white">
                              {(
                                [
                                  { label: 'UPPER LIMBS', lKey: 'ul_l', rKey: 'ul_r' },
                                  { label: 'LOWER LIMBS', lKey: 'll_l', rKey: 'll_r' }
                                ] as const
                              ).map((row) => {
                                const coord = form.neuro_coordination || {
                                  ul_l: '',
                                  ul_r: '',
                                  ll_l: '',
                                  ll_r: '',
                                  comments: ''
                                };
                                return (
                                  <tr key={row.label}>
                                    <td className="px-2 py-2 text-left font-black text-slate-700">
                                      {row.label}
                                    </td>
                                    {(['Good', 'Poor', 'Not Possible'] as const).map((opt) => (
                                      <td key={opt} className="px-2 py-2">
                                        <div className="inline-flex items-center gap-2">
                                          <label className="inline-flex items-center gap-0.5 cursor-pointer">
                                            <input
                                              type="radio"
                                              name={row.lKey}
                                              checked={coord[row.lKey] === opt}
                                              onChange={() =>
                                                setForm({
                                                  ...form,
                                                  neuro_coordination: { ...coord, [row.lKey]: opt }
                                                })
                                              }
                                            />
                                            <span>L</span>
                                          </label>
                                          <label className="inline-flex items-center gap-0.5 cursor-pointer">
                                            <input
                                              type="radio"
                                              name={row.rKey}
                                              checked={coord[row.rKey] === opt}
                                              onChange={() =>
                                                setForm({
                                                  ...form,
                                                  neuro_coordination: { ...coord, [row.rKey]: opt }
                                                })
                                              }
                                            />
                                            <span>R</span>
                                          </label>
                                        </div>
                                      </td>
                                    ))}
                                  </tr>
                                );
                              })}
                            </tbody>
                          </table>
                        </div>
                        <textarea
                          rows={2}
                          placeholder="Coordination comments..."
                          value={form.neuro_coordination?.comments || ''}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              neuro_coordination: {
                                ...(form.neuro_coordination || {
                                  ul_l: '',
                                  ul_r: '',
                                  ll_l: '',
                                  ll_r: '',
                                  comments: ''
                                }),
                                comments: e.target.value
                              }
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                    </div>
                  </section>
                )}

                {/* SECTION 4: 4. Objective Assessment - Observation (#section-observation) */}
                {isSectionVisible('section-observation') && (
                  <section id="section-observation" className="space-y-4 rounded-2xl border border-slate-200 p-5 text-xs">
                    <h3 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                      4. Objective Assessment - Observation
                    </h3>
                    <div className="space-y-2">
                      <div className="flex items-center justify-between">
                        <label className="font-bold text-slate-700">Local Observation</label>
                        {!isReadOnly && (
                          <button
                            type="button"
                            onClick={() =>
                              setForm({
                                ...form,
                                observation_local: [...(form.observation_local || ['']), '']
                              })
                            }
                            className="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 font-black"
                          >
                            + Add
                          </button>
                        )}
                      </div>
                      {(form.observation_local || ['']).map((obs, idx) => (
                        <div key={idx} className="flex items-center gap-2">
                          <input
                            type="text"
                            placeholder="Describe local observation"
                            value={obs}
                            onChange={(e) => {
                              const next = [...(form.observation_local || [''])];
                              next[idx] = e.target.value;
                              setForm({ ...form, observation_local: next });
                            }}
                            className="flex-1 px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                          />
                          {!isReadOnly && (form.observation_local || []).length > 1 && (
                            <button
                              type="button"
                              onClick={() =>
                                setForm({
                                  ...form,
                                  observation_local: (form.observation_local || []).filter(
                                    (_, i) => i !== idx
                                  )
                                })
                              }
                              className="p-2 text-rose-500"
                            >
                              <Trash2 className="w-4 h-4" />
                            </button>
                          )}
                        </div>
                      ))}
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">Posture</label>
                        <input
                          type="text"
                          placeholder="Enter posture observation"
                          value={form.posture || ''}
                          onChange={(e) => setForm({ ...form, posture: e.target.value })}
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">Gait</label>
                        <select
                          value={form.gait || ''}
                          onFocus={() => setGaitFocused(true)}
                          onBlur={() => setGaitFocused(false)}
                          onChange={(e) => {
                            setForm({ ...form, gait: e.target.value });
                            setGaitFocused(false);
                          }}
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500 bg-white"
                        >
                          <option value="">Select gait</option>
                          {GAIT_OPTIONS.map((g) => (
                            <option key={g.value} value={g.value}>
                              {gaitFocused ? g.fullLabel : g.shortLabel}
                            </option>
                          ))}
                        </select>
                        {currentGaitOption && currentGaitOption.fullLabel !== currentGaitOption.shortLabel && (
                          <p className="text-[10px] text-slate-500 mt-1">
                            {currentGaitOption.fullLabel}
                          </p>
                        )}
                      </div>
                    </div>
                  </section>
                )}

                {/* SECTION 5: 5. Objective Assessment - Palpation (#section-palpation) */}
                {isSectionVisible('section-palpation') && (
                  <section id="section-palpation" className="space-y-4 rounded-2xl border border-slate-200 p-5 text-xs">
                    <h3 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                      5. Objective Assessment - Palpation
                    </h3>
                    <div className="space-y-2">
                      <div className="flex items-center justify-between">
                        <label className="font-bold text-slate-700">Tenderness</label>
                        {!isReadOnly && (
                          <button
                            type="button"
                            onClick={() =>
                              setForm({
                                ...form,
                                palpation_tenderness: [...(form.palpation_tenderness || ['']), '']
                              })
                            }
                            className="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 font-black"
                          >
                            + Add
                          </button>
                        )}
                      </div>
                      {(form.palpation_tenderness || ['']).map((t, idx) => (
                        <div key={idx} className="flex items-center gap-2">
                          <input
                            type="text"
                            placeholder="Grade/Description"
                            value={t}
                            onChange={(e) => {
                              const next = [...(form.palpation_tenderness || [''])];
                              next[idx] = e.target.value;
                              setForm({ ...form, palpation_tenderness: next });
                            }}
                            className="flex-1 px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                          />
                          {!isReadOnly && (form.palpation_tenderness || []).length > 1 && (
                            <button
                              type="button"
                              onClick={() =>
                                setForm({
                                  ...form,
                                  palpation_tenderness: (
                                    form.palpation_tenderness || []
                                  ).filter((_, i) => i !== idx)
                                })
                              }
                              className="p-2 text-rose-500"
                            >
                              <Trash2 className="w-4 h-4" />
                            </button>
                          )}
                        </div>
                      ))}
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">Temperature</label>
                        <input
                          type="text"
                          placeholder="Normal/Elevated"
                          value={form.palpation_temperature || ''}
                          onChange={(e) =>
                            setForm({ ...form, palpation_temperature: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">ADIMA / Edema</label>
                        <input
                          type="text"
                          placeholder="Describe swelling"
                          value={form.palpation_edema || ''}
                          onChange={(e) => setForm({ ...form, palpation_edema: e.target.value })}
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                    </div>
                  </section>
                )}

                {/* SECTION 6: 6. On Examination (#section-examination) */}
                {isSectionVisible('section-examination') && (
                  <section id="section-examination" className="space-y-6 rounded-2xl border border-slate-200 p-5 text-xs">
                    <h3 className="text-base font-black text-slate-900 border-b border-slate-100 pb-2">
                      6. On Examination
                    </h3>

                    {/* i) Range of Motion Assessment */}
                    <div className="space-y-3">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <h4 className="font-black text-slate-800">i) Range of Motion Assessment</h4>
                        {!isReadOnly && (
                          <div className="flex items-center gap-2">
                            <select
                              value={selectedRomJoint}
                              onChange={(e) => setSelectedRomJoint(e.target.value)}
                              className="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white font-semibold"
                            >
                              <option value="">Select Joint...</option>
                              {ROM_SELECT_JOINTS.map((j) => (
                                <option key={j} value={j}>
                                  {j}
                                </option>
                              ))}
                            </select>
                            <button
                              type="button"
                              onClick={() => handleAddJointTable('rom')}
                              className="px-3 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-black"
                            >
                              + Add Joint
                            </button>
                          </div>
                        )}
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {(form.rom_tables || []).map((tbl, tIdx) => (
                          <div
                            key={tbl.joint}
                            className="relative rounded-xl border border-slate-200 bg-white overflow-hidden"
                          >
                            {!isReadOnly && (
                              <button
                                type="button"
                                onClick={() =>
                                  setForm({
                                    ...form,
                                    rom_tables: (form.rom_tables || []).filter(
                                      (_, i) => i !== tIdx
                                    )
                                  })
                                }
                                className="absolute right-3 top-2 text-rose-500 text-[11px] font-black"
                              >
                                Remove
                              </button>
                            )}
                            <table className="min-w-full divide-y divide-slate-200">
                              <thead className="bg-slate-50">
                                <tr>
                                  <th className="px-3 py-2 text-left font-black uppercase text-slate-700">
                                    {tbl.joint}
                                  </th>
                                  {tbl.hasSide ? (
                                    <>
                                      <th className="px-2 py-2 text-center font-bold">Left</th>
                                      <th className="px-2 py-2 text-center font-bold">Right</th>
                                    </>
                                  ) : (
                                    <th className="px-2 py-2 text-center font-bold">Value</th>
                                  )}
                                </tr>
                              </thead>
                              <tbody className="divide-y divide-slate-200">
                                {tbl.rows.map((r, rIdx) => (
                                  <tr key={r.movement}>
                                    <td className="px-3 py-1.5 font-semibold text-slate-700">
                                      {r.movement}
                                    </td>
                                    {tbl.hasSide ? (
                                      <>
                                        <td className="px-2 py-1">
                                          <input
                                            type="text"
                                            placeholder="°"
                                            value={r.left}
                                            onChange={(e) => {
                                              const copy = [...(form.rom_tables || [])];
                                              copy[tIdx].rows[rIdx].left = e.target.value;
                                              setForm({ ...form, rom_tables: copy });
                                            }}
                                            className="w-full px-2 py-1 rounded border border-slate-200 text-center"
                                          />
                                        </td>
                                        <td className="px-2 py-1">
                                          <input
                                            type="text"
                                            placeholder="°"
                                            value={r.right}
                                            onChange={(e) => {
                                              const copy = [...(form.rom_tables || [])];
                                              copy[tIdx].rows[rIdx].right = e.target.value;
                                              setForm({ ...form, rom_tables: copy });
                                            }}
                                            className="w-full px-2 py-1 rounded border border-slate-200 text-center"
                                          />
                                        </td>
                                      </>
                                    ) : (
                                      <td className="px-2 py-1">
                                        <input
                                          type="text"
                                          placeholder="°"
                                          value={r.value || ''}
                                          onChange={(e) => {
                                            const copy = [...(form.rom_tables || [])];
                                            copy[tIdx].rows[rIdx].value = e.target.value;
                                            setForm({ ...form, rom_tables: copy });
                                          }}
                                          className="w-full px-2 py-1 rounded border border-slate-200 text-center"
                                        />
                                      </td>
                                    )}
                                  </tr>
                                ))}
                              </tbody>
                            </table>
                          </div>
                        ))}
                      </div>
                    </div>

                    {/* ii) Manual Muscle Testing (MMT) */}
                    <div className="space-y-3">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <h4 className="font-black text-slate-800">ii) Manual Muscle Testing</h4>
                        {!isReadOnly && (
                          <div className="flex items-center gap-2">
                            <select
                              value={selectedMmtJoint}
                              onChange={(e) => setSelectedMmtJoint(e.target.value)}
                              className="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white font-semibold"
                            >
                              <option value="">Select Joint...</option>
                              {MMT_SELECT_JOINTS.map((j) => (
                                <option key={j} value={j}>
                                  {j}
                                </option>
                              ))}
                            </select>
                            <button
                              type="button"
                              onClick={() => handleAddJointTable('mmt')}
                              className="px-3 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-black"
                            >
                              + Add Joint
                            </button>
                          </div>
                        )}
                      </div>

                      <div className="rounded-xl bg-slate-50 border border-slate-200 p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 text-[11px] text-slate-600">
                        {Object.entries(MMT_SCALE_FULL).map(([g, d]) => (
                          <div key={g}>
                            <span className="font-black text-slate-900">Grade {g}:</span> {d}
                          </div>
                        ))}
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {(form.mmt_tables || []).map((tbl, tIdx) => (
                          <div
                            key={tbl.joint}
                            className="relative rounded-xl border border-slate-200 bg-white overflow-hidden"
                          >
                            {!isReadOnly && (
                              <button
                                type="button"
                                onClick={() =>
                                  setForm({
                                    ...form,
                                    mmt_tables: (form.mmt_tables || []).filter(
                                      (_, i) => i !== tIdx
                                    )
                                  })
                                }
                                className="absolute right-3 top-2 text-rose-500 text-[11px] font-black"
                              >
                                Remove
                              </button>
                            )}
                            <table className="min-w-full divide-y divide-slate-200 text-center">
                              <thead className="bg-slate-50">
                                <tr>
                                  <th className="px-3 py-2 text-left font-black uppercase text-slate-700">
                                    {tbl.joint}
                                  </th>
                                  {tbl.hasSide ? (
                                    <>
                                      <th className="px-2 py-2 font-bold">Left</th>
                                      <th className="px-2 py-2 font-bold">Right</th>
                                    </>
                                  ) : (
                                    <th className="px-2 py-2 font-bold">Grade</th>
                                  )}
                                </tr>
                              </thead>
                              <tbody className="divide-y divide-slate-200">
                                {tbl.rows.map((r, rIdx) => (
                                  <tr key={r.movement}>
                                    <td className="px-3 py-1.5 text-left font-semibold text-slate-700">
                                      {r.movement}
                                    </td>
                                    {tbl.hasSide ? (
                                      (['left', 'right'] as const).map((side) => (
                                        <td key={side} className="p-1.5 align-top">
                                          <select
                                            value={r[side]}
                                            onChange={(e) => {
                                              const copy = [...(form.mmt_tables || [])];
                                              copy[tIdx].rows[rIdx][side] = e.target.value;
                                              setForm({ ...form, mmt_tables: copy });
                                            }}
                                            className="w-full text-center font-bold text-sky-700 bg-transparent outline-none"
                                          >
                                            <option value="">-</option>
                                            {['0', '1', '2', '3', '4', '5'].map((g) => (
                                              <option key={g} value={g}>
                                                {g}
                                              </option>
                                            ))}
                                          </select>
                                          {r[side] && MMT_SCALE_FULL[r[side]] && (
                                            <p className="text-[9px] text-slate-500 mt-0.5 leading-tight">
                                              {MMT_SCALE_FULL[r[side]]}
                                            </p>
                                          )}
                                        </td>
                                      ))
                                    ) : (
                                      <td className="p-1.5 align-top">
                                        <select
                                          value={r.value || ''}
                                          onChange={(e) => {
                                            const copy = [...(form.mmt_tables || [])];
                                            copy[tIdx].rows[rIdx].value = e.target.value;
                                            setForm({ ...form, mmt_tables: copy });
                                          }}
                                          className="w-full text-center font-bold text-sky-700 bg-transparent outline-none"
                                        >
                                          <option value="">-</option>
                                          {['0', '1', '2', '3', '4', '5'].map((g) => (
                                            <option key={g} value={g}>
                                              {g}
                                            </option>
                                          ))}
                                        </select>
                                        {r.value && MMT_SCALE_FULL[r.value] && (
                                          <p className="text-[9px] text-slate-500 mt-0.5 leading-tight">
                                            {MMT_SCALE_FULL[r.value]}
                                          </p>
                                        )}
                                      </td>
                                    )}
                                  </tr>
                                ))}
                              </tbody>
                            </table>
                          </div>
                        ))}
                      </div>
                    </div>

                    {/* Additional Examination Inputs */}
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Joint Play Movement
                        </label>
                        <input
                          type="text"
                          value={form.joint_play_movement || ''}
                          onChange={(e) =>
                            setForm({ ...form, joint_play_movement: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Accessory Joint Movement
                        </label>
                        <input
                          type="text"
                          value={form.accessory_joint_movement || ''}
                          onChange={(e) =>
                            setForm({ ...form, accessory_joint_movement: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                    </div>
                    <div>
                      <label className="block font-bold text-slate-700 mb-1">
                        Additional Examination Notes
                      </label>
                      <textarea
                        rows={2}
                        value={form.additional_exam_notes || ''}
                        onChange={(e) =>
                          setForm({ ...form, additional_exam_notes: e.target.value })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                  </section>
                )}

                {/* SECTION 7: 7. Diagnosis & Investigation (#section-diagnosis) */}
                {isSectionVisible('section-diagnosis') && (
                  <section id="section-diagnosis" className="space-y-4 rounded-2xl border border-slate-200 p-5 text-xs">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                      <h3 className="text-base font-black text-slate-900">
                        7. Diagnosis &amp; Investigation
                      </h3>
                      {!isReadOnly && (
                        <button
                          type="button"
                          onClick={() => setLibraryModal('specialTests')}
                          className="px-3.5 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black flex items-center gap-1.5"
                        >
                          <Activity className="w-3.5 h-3.5" /> Special Tests Library
                        </button>
                      )}
                    </div>

                    <div>
                      <label className="block font-bold text-slate-700 mb-1">Special Tests</label>
                      <textarea
                        rows={4}
                        placeholder="Findings..."
                        value={form.special_tests_notes || ''}
                        onChange={(e) =>
                          setForm({ ...form, special_tests_notes: e.target.value })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                    <div>
                      <label className="block font-bold text-slate-700 mb-1">Final Diagnosis</label>
                      <input
                        type="text"
                        value={form.final_diagnosis || ''}
                        onChange={(e) =>
                          setForm({ ...form, final_diagnosis: e.target.value })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Differential Diagnosis
                        </label>
                        <textarea
                          rows={3}
                          value={form.differential_diagnosis || ''}
                          onChange={(e) =>
                            setForm({ ...form, differential_diagnosis: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Assessment of Investigation
                        </label>
                        <textarea
                          rows={3}
                          value={form.investigation_assessment || ''}
                          onChange={(e) =>
                            setForm({ ...form, investigation_assessment: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                    </div>
                  </section>
                )}

                {/* SECTION 8: 8. Physiotherapy Management (#section-management) */}
                {isSectionVisible('section-management') && (
                  <section id="section-management" className="space-y-4 rounded-2xl border border-slate-200 p-5 text-xs">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                      <h3 className="text-base font-black text-slate-900">
                        8. Physiotherapy Management
                      </h3>
                      {!isReadOnly && (
                        <button
                          type="button"
                          onClick={() => setLibraryModal('exercises')}
                          className="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black flex items-center gap-1.5"
                        >
                          <Plus className="w-3.5 h-3.5" /> Exercise Library
                        </button>
                      )}
                    </div>

                    {/* Patient Education checkboxes */}
                    <div className="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2">
                      <label className="block font-black text-slate-700">
                        Patient Education (Select all that apply)
                      </label>
                      <div className="space-y-1.5">
                        {PATIENT_EDUCATION_OPTIONS.map((opt) => {
                          const checked = (form.patient_education || []).includes(opt);
                          return (
                            <label key={opt} className="flex items-center gap-2 cursor-pointer">
                              <input
                                type="checkbox"
                                checked={checked}
                                onChange={(e) => {
                                  const cur = form.patient_education || [];
                                  setForm({
                                    ...form,
                                    patient_education: e.target.checked
                                      ? [...cur, opt]
                                      : cur.filter((x) => x !== opt)
                                  });
                                }}
                              />
                              <span>{opt}</span>
                            </label>
                          );
                        })}
                        <div className="flex flex-wrap items-center gap-2 pt-1">
                          <span className="font-semibold text-slate-600">Others:</span>
                          <input
                            type="text"
                            placeholder="Specify others..."
                            value={form.patient_education_others || ''}
                            onChange={(e) =>
                              setForm({ ...form, patient_education_others: e.target.value })
                            }
                            className="flex-1 min-w-[200px] px-3 py-1.5 rounded-xl border border-slate-200 bg-white"
                          />
                        </div>
                      </div>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Short Term Goals
                        </label>
                        <textarea
                          rows={3}
                          value={form.short_term_goals || ''}
                          onChange={(e) =>
                            setForm({ ...form, short_term_goals: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Long Term Goals
                        </label>
                        <textarea
                          rows={3}
                          value={form.long_term_goals || ''}
                          onChange={(e) =>
                            setForm({ ...form, long_term_goals: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                      <div className="md:col-span-2">
                        <label className="block font-bold text-slate-700 mb-1">
                          Treatment Given
                        </label>
                        <textarea
                          rows={3}
                          placeholder="Enter treatments given (e.g. IFT, TENS, Manual Therapy)..."
                          value={form.treatment_given || ''}
                          onChange={(e) =>
                            setForm({ ...form, treatment_given: e.target.value })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                      <div>
                        <label className="block font-bold text-slate-700 mb-1">
                          Total Sessions Required
                        </label>
                        <input
                          type="number"
                          min={1}
                          step={1}
                          value={form.total_sessions_required ?? ''}
                          onChange={(e) =>
                            setForm({
                              ...form,
                              total_sessions_required:
                                e.target.value === '' ? '' : Number(e.target.value)
                            })
                          }
                          className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                        />
                      </div>
                    </div>

                    <div>
                      <label className="block font-bold text-slate-700 mb-1">
                        Treatment Plan / Exercise Notes
                      </label>
                      <textarea
                        rows={6}
                        placeholder="Enter notes or use Exercise Library..."
                        value={form.exercises_notes || ''}
                        onChange={(e) =>
                          setForm({ ...form, exercises_notes: e.target.value })
                        }
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>

                    <div>
                      <label className="block font-bold text-slate-700 mb-1">Home Advice</label>
                      <textarea
                        rows={3}
                        value={form.home_advice || ''}
                        onChange={(e) => setForm({ ...form, home_advice: e.target.value })}
                        className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500"
                      />
                    </div>
                  </section>
                )}

                {/* Specialist Signature (#section-signature) */}
                <section id="section-signature" className="rounded-2xl border border-slate-200 p-5 text-xs">
                  <h3 className="text-sm font-black text-slate-900 mb-3">Specialist Signature</h3>
                  <div className="max-w-md">
                    <label className="block font-bold text-slate-600 mb-1">Specialist Name</label>
                    <input
                      type="text"
                      value={form.specialist_signature || specialistName}
                      onChange={(e) =>
                        setForm({ ...form, specialist_signature: e.target.value })
                      }
                      className="w-full px-3 py-2 rounded-xl border border-slate-200 outline-none focus:border-sky-500 font-semibold"
                    />
                  </div>
                </section>
              </fieldset>

              {/* Bottom Phase Workflow Action Footer */}
              {!isReadOnly && (
                <div className="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
                  <div className="flex flex-wrap items-center gap-2">
                    <button
                      type="button"
                      onClick={() => setPrintOpen(true)}
                      className="px-4 py-2.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-800 text-xs font-black flex items-center gap-1.5"
                    >
                      <Printer className="w-3.5 h-3.5" /> Preview Report
                    </button>
                    {(phaseStep === 2 || phaseStep === 3) && (
                      <button
                        type="button"
                        onClick={handleCopyFromPrevious}
                        className="px-4 py-2.5 rounded-xl bg-sky-50 border border-sky-200 hover:bg-sky-100 text-sky-800 text-xs font-black flex items-center gap-1.5"
                      >
                        <ClipboardCopy className="w-3.5 h-3.5" /> Copy from Previous Notes
                      </button>
                    )}
                    {!activeCase?.snc_referral_at && phaseStep < 5 && (
                      <button
                        type="button"
                        onClick={() => setShowReferralConfirm(true)}
                        className="px-3.5 py-2.5 rounded-xl bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 text-indigo-800 text-xs font-black flex items-center gap-1.5"
                      >
                        <Send className="w-3.5 h-3.5" /> Refer to S&amp;C HOD
                      </button>
                    )}
                    {activeCase?.snc_referral_at && (
                      <span className="px-3 py-1.5 rounded-xl bg-emerald-100 text-emerald-800 text-[11px] font-black">
                        S&amp;C Referral Sent
                      </span>
                    )}
                  </div>

                  <div className="flex flex-wrap items-center gap-2">
                    {isReportViewMode && form.id ? (
                      <button
                        type="button"
                        disabled={saving}
                        onClick={() => handleSaveWorkflow('edit_save')}
                        className="px-5 py-2.5 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black"
                      >
                        Save Report
                      </button>
                    ) : phaseStep === 1 ? (
                      <button
                        type="button"
                        disabled={saving}
                        onClick={() => handleSaveWorkflow('initial_save')}
                        className="px-5 py-2.5 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black"
                      >
                        Save Report
                      </button>
                    ) : phaseStep === 2 || phaseStep === 3 ? (
                      <>
                        <button
                          type="button"
                          disabled={saving}
                          onClick={() => handleSaveWorkflow('draft')}
                          className="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-black"
                        >
                          Save Session Report
                        </button>
                        <button
                          type="button"
                          disabled={saving}
                          onClick={() => updatePhaseStep(4)}
                          className="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black"
                        >
                          Move to Final Phase
                        </button>
                      </>
                    ) : phaseStep === 4 ? (
                      <button
                        type="button"
                        disabled={saving}
                        onClick={() => handleSaveWorkflow('complete_treatment')}
                        className="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black"
                      >
                        Save Report &amp; Complete Treatment
                      </button>
                    ) : null}
                  </div>
                </div>
              )}
            </div>
          </div>
        </div>
      )}

      {/* Special Tests / Exercise Library Modal */}
      <PhysioLibraryModal
        mode={libraryModal}
        onClose={() => setLibraryModal(null)}
        onInsertText={(textToAppend) => {
          if (libraryModal === 'specialTests') {
            setForm((prev) => ({
              ...prev,
              special_tests_notes: prev.special_tests_notes
                ? `${prev.special_tests_notes}\n${textToAppend}`
                : textToAppend
            }));
          } else {
            setForm((prev) => ({
              ...prev,
              exercises_notes: prev.exercises_notes
                ? `${prev.exercises_notes}\n${textToAppend}`
                : textToAppend
            }));
          }
        }}
      />

      {/* S&C HOD Referral Confirmation Modal */}
      {showReferralConfirm && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-2xl">
            <div className="flex items-center gap-2 text-indigo-700">
              <ShieldAlert className="w-5 h-5" />
              <h3 className="text-base font-black">Confirm S&amp;C HOD Referral</h3>
            </div>
            <p className="text-xs text-slate-600 leading-relaxed">
              Mirrors <code className="bg-slate-100 px-1 rounded">physio_refer_athlete_to_snc_hod()</code>:
              transfers department allotment to Strength &amp; Conditioning, clears pending Physio slots,
              and notifies S&amp;C HODs.
            </p>
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setShowReferralConfirm(false)}
                className="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={handleReferToSncHod}
                className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-black"
              >
                Confirm Referral
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Request IT Edit Access Modal */}
      {unlockModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl border border-slate-200 max-w-md w-full p-6 space-y-4 shadow-2xl">
            <h3 className="text-base font-black text-slate-900">Request Report Edit Access</h3>
            <div className="space-y-3 text-xs">
              <div>
                <label className="block font-bold text-slate-600 mb-1">Subject</label>
                <input
                  type="text"
                  value={unlockSubject}
                  onChange={(e) => setUnlockSubject(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl border border-slate-200"
                />
              </div>
              <div>
                <label className="block font-bold text-slate-600 mb-1">Reason for edit</label>
                <textarea
                  rows={3}
                  value={unlockReason}
                  onChange={(e) => setUnlockReason(e.target.value)}
                  placeholder="Describe clinical reason..."
                  className="w-full px-3 py-2 rounded-xl border border-slate-200"
                />
              </div>
            </div>
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setUnlockModalOpen(false)}
                className="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold"
              >
                Cancel
              </button>
              <button
                type="button"
                onClick={async () => {
                  const res = await submitReportEditRequest({
                    context_type: 'physio_report',
                    context_id: form.id || 0,
                    requester_staff_id: specialistId,
                    requester_name: specialistName,
                    subject: unlockSubject,
                    description: unlockReason || 'Requested clinical update'
                  });
                  if (res.record) setEditRequests((prev) => [res.record!, ...prev]);
                  setUnlockModalOpen(false);
                  onNotify?.('Edit access ticket sent to IT Administrator.', 'info');
                }}
                className="px-4 py-2 rounded-xl bg-[#005af5] text-white text-xs font-black"
              >
                Submit Request
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Print Options + A4 Portrait Print Preview */}
      <PhysioPrintView
        open={printOpen}
        onClose={() => setPrintOpen(false)}
        athlete={athlete}
        report={buildPayloadForSave('draft')}
        history={reports}
      />
    </div>
  );
};
