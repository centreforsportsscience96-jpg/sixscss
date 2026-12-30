import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Bell, CheckCheck } from 'lucide-react';
import { isSupabaseConfigured, supabase } from '../lib/supabase';
import { useAuth } from '../context/AuthContext';

/**
 * In-app notifications (legacy api_get_notifications.php, api_mark_all_notifications_read.php).
 * Row Level Security returns only the signed-in user's own notifications, so no client-side filter is
 * needed for privacy; it is still applied for IT accounts, which may read every row.
 */

interface NotificationRow {
  id: number;
  title: string;
  message: string;
  notification_type?: string;
  is_read: boolean;
  created_at: string;
  recipient_user_id?: string | null;
  recipient_staff_id?: number | null;
}

const POLL_MS = 60_000;

function timeAgo(iso: string): string {
  const ms = Date.now() - Date.parse(iso);
  if (!Number.isFinite(ms)) return '';
  const min = Math.round(ms / 60000);
  if (min < 1) return 'just now';
  if (min < 60) return `${min}m ago`;
  const h = Math.round(min / 60);
  if (h < 24) return `${h}h ago`;
  return new Date(iso).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' });
}

export const NotificationBell: React.FC = () => {
  const { user } = useAuth();
  const [open, setOpen] = useState(false);
  const [items, setItems] = useState<NotificationRow[]>([]);
  const [staffIds, setStaffIds] = useState<number[]>([]);
  const panelRef = useRef<HTMLDivElement | null>(null);

  const userId = user?.id ? String(user.id) : '';

  useEffect(() => {
    if (!isSupabaseConfigured || !userId) return;
    supabase
      .from('staff')
      .select('id')
      .eq('user_id', userId)
      .then(({ data }) => setStaffIds((data || []).map((s: any) => Number(s.id))));
  }, [userId]);

  const isMine = useCallback(
    (n: NotificationRow) =>
      (n.recipient_user_id && n.recipient_user_id === userId) ||
      (n.recipient_staff_id != null && staffIds.includes(Number(n.recipient_staff_id))),
    [userId, staffIds]
  );

  const load = useCallback(async () => {
    if (!isSupabaseConfigured || !userId) return;
    const { data, error } = await supabase
      .from('system_notifications')
      .select('id, title, message, notification_type, is_read, created_at, recipient_user_id, recipient_staff_id')
      .order('created_at', { ascending: false })
      .limit(50);
    if (!error && data) setItems((data as NotificationRow[]).filter(isMine));
  }, [userId, isMine]);

  useEffect(() => {
    void load();
    const t = window.setInterval(() => void load(), POLL_MS);
    return () => window.clearInterval(t);
  }, [load]);

  useEffect(() => {
    if (!open) return;
    const onDoc = (e: MouseEvent) => {
      if (panelRef.current && !panelRef.current.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', onDoc);
    return () => document.removeEventListener('mousedown', onDoc);
  }, [open]);

  const unread = items.filter((n) => !n.is_read);

  const markRead = async (ids: number[]) => {
    if (!ids.length) return;
    setItems((prev) => prev.map((n) => (ids.includes(n.id) ? { ...n, is_read: true } : n)));
    const { error } = await supabase.from('system_notifications').update({ is_read: true }).in('id', ids);
    if (error) {
      console.warn('Could not mark notifications read:', error.message);
      void load();
    }
  };

  if (!userId) return null;

  return (
    <div className="relative" ref={panelRef}>
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        className="relative p-2 sm:p-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 transition"
        aria-label={`Notifications${unread.length ? ` (${unread.length} unread)` : ''}`}
      >
        <Bell className="w-4 h-4" />
        {unread.length > 0 && (
          <span className="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-black flex items-center justify-center">
            {unread.length > 9 ? '9+' : unread.length}
          </span>
        )}
      </button>

      {open && (
        <div className="absolute right-0 mt-2 w-[min(22rem,calc(100vw-2rem))] bg-white border border-slate-200 rounded-2xl shadow-xl z-50 overflow-hidden">
          <div className="flex items-center justify-between px-4 py-3 border-b border-slate-100">
            <p className="text-sm font-black text-slate-800">Notifications</p>
            <button
              type="button"
              onClick={() => markRead(unread.map((n) => n.id))}
              disabled={unread.length === 0}
              className="text-xs font-bold text-blue-600 disabled:text-slate-300 flex items-center gap-1"
            >
              <CheckCheck className="w-3.5 h-3.5" /> Mark all read
            </button>
          </div>
          <div className="max-h-96 overflow-y-auto divide-y divide-slate-100">
            {items.length === 0 ? (
              <p className="px-4 py-8 text-center text-xs text-slate-500">No notifications yet.</p>
            ) : (
              items.map((n) => (
                <button
                  type="button"
                  key={n.id}
                  onClick={() => !n.is_read && markRead([n.id])}
                  className={`w-full text-left px-4 py-3 hover:bg-slate-50 transition ${n.is_read ? '' : 'bg-blue-50/50'}`}
                >
                  <div className="flex items-start justify-between gap-2">
                    <p className={`text-xs ${n.is_read ? 'font-semibold text-slate-600' : 'font-black text-slate-800'}`}>{n.title}</p>
                    <span className="text-[10px] text-slate-400 shrink-0">{timeAgo(n.created_at)}</span>
                  </div>
                  <p className="text-xs text-slate-500 mt-0.5 leading-snug">{n.message}</p>
                </button>
              ))
            )}
          </div>
        </div>
      )}
    </div>
  );
};
