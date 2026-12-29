import React from 'react';
import { useAuth } from '../context/AuthContext';
import { AllLeaveRequests } from '../components/AllLeaveRequests';
import { FrontdeskLeaveRequests } from '../components/FrontdeskLeaveRequests';
import { LeaveApprovals } from '../components/LeaveApprovals';

export const LeaveRequestsView: React.FC = () => {
  const { role } = useAuth();
  if (['Admin', 'Admin/Frontdesk', 'Frontdesk', 'Front Desk'].includes(role)) return <FrontdeskLeaveRequests />;
  if (role === 'IT Support') return <AllLeaveRequests />;
  return <LeaveApprovals />;
};
