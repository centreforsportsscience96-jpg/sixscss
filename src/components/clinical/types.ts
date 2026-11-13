import { ExtendedRegistration } from '../../types';

export interface ClinicalModuleProps {
  athlete: ExtendedRegistration;
  specialistId: number;
  specialistName: string;
  departmentId: number;
  sessionAllocationId?: number | null;
  initialReportId?: number | null;
  defaultView?: 'entry' | 'report' | 'analytics';
  isReadOnly?: boolean;
  onSessionCompleted?: () => void;
  onNotify?: (msg: string, tone?: 'success' | 'info' | 'warning') => void;
}

