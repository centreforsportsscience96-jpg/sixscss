import type { Department, DepartmentKind } from '../types';
import { resolveDepartmentKindFromName } from './departmentHelpers';

/**
 * Who wrote a clinical report, and which appointment and department it belongs to. Shared by all five clinical
 * modules so a replacement specialist can read earlier reports and write their own, without ever changing the
 * author, appointment or department of someone else's.
 */
interface OwnedReport {
  id?: number | null;
  specialist_id?: number | null;
  department_id?: number | null;
  appointment_id?: number | null;
  /** Physiotherapy's name for the same link. */
  session_allocation_id?: number | null;
}

/** A report not saved yet, or an old one without a recorded author, belongs to whoever is writing it. */
export function isReportAuthor(report: OwnedReport | null | undefined, staffId: number): boolean {
  if (!report?.id || !report.specialist_id) return true;
  return Number(report.specialist_id) === Number(staffId);
}

/** A new report takes the open session's appointment and department; a saved one keeps its own. */
export function resolveReportLink(
  report: OwnedReport | null | undefined,
  open: { sessionAllocationId?: number | null; departmentId: number }
): { appointmentId: number | null; departmentId: number } {
  if (!report?.id) {
    return { appointmentId: open.sessionAllocationId || null, departmentId: open.departmentId };
  }
  return {
    appointmentId: report.appointment_id ?? report.session_allocation_id ?? null,
    departmentId: Number(report.department_id) || open.departmentId,
  };
}

/** The report this specialist already wrote for this appointment, if any. */
export function findOwnReportForSession<T extends OwnedReport>(
  reports: T[],
  sessionAllocationId: number | null | undefined,
  staffId: number
): T | undefined {
  if (!sessionAllocationId) return undefined;
  return reports.find(
    (r) =>
      Number(r.appointment_id ?? r.session_allocation_id) === Number(sessionAllocationId) &&
      Number(r.specialist_id) === Number(staffId)
  );
}

/**
 * The department to file under when a clinical module is opened. `matchesSession` is false when the user switched
 * to another department's module: that work must not be filed under the open appointment.
 */
export function resolveModuleDepartment(
  departments: Array<Pick<Department, 'id' | 'name'>>,
  openDepartmentId: number,
  kind: DepartmentKind
): { departmentId: number; matchesSession: boolean } {
  const open = departments.find((d) => Number(d.id) === Number(openDepartmentId));
  const openKind = open ? resolveDepartmentKindFromName(open.name) : 'other';
  if (openKind === kind || openKind === 'other') return { departmentId: openDepartmentId, matchesSession: true };
  const own = departments.find((d) => resolveDepartmentKindFromName(d.name) === kind);
  return { departmentId: own?.id ?? openDepartmentId, matchesSession: false };
}

/** What the button on an appointment should offer: start its report, carry on with it, or read it. */
export function sessionReportAction(
  reports: Array<OwnedReport & { workflow_status?: string; is_completed?: boolean; status?: string; is_final?: boolean }>,
  sessionAllocationId: number,
  staffId: number,
  kind: DepartmentKind
): { label: 'Write Report' | 'Continue Report' | 'View Report'; reportId: number | null } {
  const report = findOwnReportForSession(reports, sessionAllocationId, staffId);
  if (!report) return { label: 'Write Report', reportId: null };
  const unfinished =
    (kind === 'physio' && report.workflow_status === 'Draft') ||
    (kind === 'snc' && !report.is_completed) ||
    (kind === 'biomech' && report.status !== 'Completed') ||
    report.is_final === false;
  // An unfinished report is reopened by the module itself, on its writing page
  return unfinished
    ? { label: 'Continue Report', reportId: null }
    : { label: 'View Report', reportId: Number(report.id) || null };
}
