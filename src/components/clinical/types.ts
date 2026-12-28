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
  onNotify?: (msg: string, tone?: 'success' | 'info' | 'warning') => void;
}

