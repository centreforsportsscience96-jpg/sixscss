import React from 'react';
import { CalendarX2 } from 'lucide-react';

/** Explains why a booking form is blocked. Shows nothing when there is no message. */
export const ClosedDayNotice: React.FC<{ message: string | null }> = ({ message }) =>
  message ? (
    <p role="alert" className="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-semibold text-red-700">
      <CalendarX2 className="w-4 h-4 shrink-0" />
      <span>{message}</span>
    </p>
  ) : null;
