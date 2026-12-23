export interface TicketViewerContext {
  role?: string | null;
  userName?: string | null;
  userUsername?: string | null;
  userEmail?: string | null;
}

export interface TicketOwnerFields {
  submitted_by?: string | null;
  requester_name?: string | null;
  requester_email?: string | null;
}

/**
 * Only the IT Support dashboard has clinic-wide visibility across all raised tickets.
 */
export function isItSupportRole(role?: string | null): boolean {
  return String(role || '').trim().toLowerCase() === 'it support';
}

export function isTicketOwnedByViewer(
  ticket: TicketOwnerFields | null | undefined,
  viewer: TicketViewerContext
): boolean {
  if (!ticket) return false;
  const ticketEmail = String(ticket.requester_email || '').trim().toLowerCase();
  const viewerEmail = String(viewer.userEmail || '').trim().toLowerCase();
  if (ticketEmail && viewerEmail && ticketEmail === viewerEmail) {
    return true;
  }

  const submitter = String(ticket.submitted_by ?? ticket.requester_name ?? '').trim().toLowerCase();
  if (!submitter) return false;

  const candidates = [viewer.userName, viewer.userUsername]
    .map((v) => String(v || '').trim().toLowerCase())
    .filter(Boolean);

  return candidates.includes(submitter);
}

/**
 * IT Support sees all tickets raised by anyone across the clinic.
 * Every other role dashboard sees only tickets raised by that user.
 */
export function filterTicketsForViewer<T extends TicketOwnerFields>(
  tickets: T[],
  viewer: TicketViewerContext
): T[] {
  if (!Array.isArray(tickets)) return [];
  if (isItSupportRole(viewer.role)) return tickets;
  return tickets.filter((t) => isTicketOwnedByViewer(t, viewer));
}
