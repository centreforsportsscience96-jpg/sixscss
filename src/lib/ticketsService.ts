import { apiGetTableResult } from './db';
export {
  filterTicketsForViewer,
  isItSupportRole,
  isTicketOwnedByViewer,
  type TicketOwnerFields,
  type TicketViewerContext,
} from './ticketsVisibility';

export const IT_TICKETS_STORAGE_KEY = 'sixs_it_tickets';
export const IT_TICKETS_UPDATED_EVENT = 'sixs-tickets-updated';

/**
 * Returns true if an IT ticket status represents an active / unresolved ticket.
 */
export function isTicketOpenStatus(status?: string | null): boolean {
  const s = String(status || 'Open').trim().toLowerCase();
  if (!s) return true;
  return s !== 'resolved' && s !== 'closed' && s !== 'completed';
}

export function countOpenTicketsFromList(tickets: Array<{ status?: string | null }>): number {
  if (!Array.isArray(tickets)) return 0;
  return tickets.filter((t) => t && isTicketOpenStatus(t.status)).length;
}

export function readLocalTickets(): any[] {
  try {
    if (typeof localStorage === 'undefined') return [];
    const raw = localStorage.getItem(IT_TICKETS_STORAGE_KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

export function notifyTicketsUpdated(openCount?: number): void {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(
      new CustomEvent(IT_TICKETS_UPDATED_EVENT, { detail: { openCount } })
    );
  }
}

/**
 * Fetches all IT tickets from Supabase / backend API (with localStorage fallback)
 * and returns the count of active unresolved tickets (Open, In Progress, Pending).
 */
export async function fetchOpenTicketsCount(): Promise<number> {
  try {
    const res = await apiGetTableResult<any>('it_tickets', {
      select: 'id,status',
    });
    if (res.success) {
      return countOpenTicketsFromList(res.data);
    }
  } catch {
    // Fall back to local cache
  }
  return countOpenTicketsFromList(readLocalTickets());
}
