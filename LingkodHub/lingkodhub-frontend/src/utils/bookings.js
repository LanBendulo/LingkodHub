// Helpers for showing bookings from the /api/bookings endpoints.
import { formatTime } from './providers';

export const STATUS_META = {
  pending: { label: 'Pending', longLabel: 'Waiting for provider', color: '#d97706', bg: '#fef3c7', icon: 'bi-clock-history' },
  confirmed: { label: 'Confirmed', longLabel: 'Confirmed', color: '#2563eb', bg: '#dbeafe', icon: 'bi-check-circle-fill' },
  scheduled: { label: 'Scheduled', longLabel: 'Scheduled', color: '#7c3aed', bg: '#ede9fe', icon: 'bi-calendar-check' },
  'in-progress': { label: 'In Progress', longLabel: 'Service in progress', color: '#ea580c', bg: '#ffedd5', icon: 'bi-arrow-repeat' },
  completed: { label: 'Completed', longLabel: 'Completed', color: '#059669', bg: '#d1fae5', icon: 'bi-check-all' },
  cancelled: { label: 'Cancelled', longLabel: 'Cancelled', color: '#dc2626', bg: '#fee2e2', icon: 'bi-x-circle-fill' },
  declined: { label: 'Declined', longLabel: 'Declined by provider', color: '#dc2626', bg: '#fee2e2', icon: 'bi-x-circle-fill' },
  expired: { label: 'Expired', longLabel: 'Request expired', color: '#64748b', bg: '#f1f5f9', icon: 'bi-hourglass-bottom' },
  'no-show': { label: 'No-show', longLabel: 'Never started', color: '#b91c1c', bg: '#fee2e2', icon: 'bi-calendar-x' },
  'for-confirmation': { label: 'To Confirm', longLabel: 'Waiting for confirmation', color: '#0d9488', bg: '#ccfbf1', icon: 'bi-clipboard-check' },
  disputed: { label: 'Disputed', longLabel: 'Problem reported', color: '#c2410c', bg: '#ffedd5', icon: 'bi-flag-fill' },
};

/** What a resident can report instead of confirming a job (matches BookingDispute::REASONS). */
export const DISPUTE_REASONS = [
  { value: 'not-done', label: 'The job was not done' },
  { value: 'unfinished', label: 'The job is unfinished' },
  { value: 'poor-quality', label: 'Poor quality of work' },
  { value: 'damage', label: 'Something was damaged' },
  { value: 'overcharged', label: 'Asked to pay more than agreed' },
  { value: 'returned', label: 'The problem came back' },
  { value: 'other', label: 'Something else' },
];

/** The job will not happen (matches Booking::CLOSED_STATUSES on the server). */
export const CLOSED_STATUSES = ['cancelled', 'declined', 'expired', 'no-show'];

export const isClosedStatus = (status) => CLOSED_STATUSES.includes(status);

/** Things a resident has to do on a booking, from GET /resident/overview (`action`) or a booking's `can` flags. */
export const RESIDENT_TODO = {
  confirm: { label: 'Confirm the finished job', icon: 'bi-check2-circle' },
  price: { label: 'Answer the price change', icon: 'bi-cash-coin' },
  reschedule: { label: 'Answer the new time', icon: 'bi-calendar-event' },
  pay: { label: 'Send your payment', icon: 'bi-wallet2' },
};

/** The first thing the resident has to do on this booking (same order as the server), or null. */
export const residentTodo = (booking) => {
  const can = booking?.can ?? {};
  const key = can.confirm ? 'confirm' : can.respondToPrice ? 'price' : can.respondToReschedule ? 'reschedule' : can.pay ? 'pay' : null;
  return key ? { key, ...RESIDENT_TODO[key] } : null;
};

/** "Declined: reason" style prefix for the reason a booking was closed. */
export const closedLabel = (status) => STATUS_META[status]?.label ?? 'Cancelled';

export const statusMeta = (status) => STATUS_META[status] ?? STATUS_META.pending;

export const PAYMENT_METHODS = [
  { id: 'cash', label: 'Cash', icon: 'bi-cash-coin', hint: 'Pay the provider when the job is done' },
  { id: 'gcash', label: 'GCash', icon: 'bi-phone', hint: "Send the payment to LingkodHub's GCash once the provider accepts" },
  { id: 'maya', label: 'Maya', icon: 'bi-wallet2', hint: "Send the payment to LingkodHub's Maya once the provider accepts" },
];

export const paymentLabel = (method) => PAYMENT_METHODS.find((m) => m.id === method)?.label ?? method;

/** "2026-12-16" -> "Wed, Dec 16, 2026" (read as a calendar date, not shifted by time zone). */
export const formatBookingDate = (date, options = { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }) => {
  const [year, month, day] = date.split('-').map(Number);
  return new Date(year, month - 1, day).toLocaleDateString('en-PH', options);
};

export const formatBookingTime = (time) => formatTime(time);

/** 45 -> "45 min", 120 -> "2 hours", 135 -> "2 h 15 min" */
export const formatMinutes = (minutes) => {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  if (!hours) return `${rest} min`;
  if (!rest) return `${hours} hour${hours === 1 ? '' : 's'}`;
  return `${hours} h ${rest} min`;
};

/**
 * "10:00 AM – 12:00 PM": from the start to the latest the job is expected to end (it keeps the provider
 * busy that long). Just the start time for bookings without an end.
 */
export const formatTimeRange = (booking) =>
  (booking.endTime ? `${formatTime(booking.time)} – ${formatTime(booking.endTime)}` : formatTime(booking.time));

export const formatDateTime = (iso) =>
  new Date(iso).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });

/** Today's date in Davao City as "YYYY-MM-DD" (the server checks dates in this time zone too). */
export const todayInDavao = () =>
  new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());

const HISTORY_LABELS = {
  pending: 'Booking requested',
  confirmed: 'Provider accepted',
  scheduled: 'Scheduled',
  'in-progress': 'Service started',
  'for-confirmation': 'Provider marked the job done',
  disputed: 'Problem reported',
  completed: 'Job completed',
  cancelled: 'Booking cancelled',
  declined: 'Provider declined',
  expired: 'Request expired',
  'no-show': 'Closed as no-show',
};

const NORMAL_STEPS = ['pending', 'confirmed', 'in-progress', 'for-confirmation', 'completed'];

/**
 * Timeline for the details pages: what has happened (with times), then the steps still to come.
 * Returns [{ key, label, at, remarks, by, done }].
 */
export const buildTimeline = (booking) => {
  const happened = (booking.history ?? []).map((entry, index) => ({
    key: `h${index}`,
    label: HISTORY_LABELS[entry.status] ?? entry.status,
    at: entry.at,
    remarks: entry.remarks,
    by: entry.by === 'system' ? 'LingkodHub' : entry.by,
    done: true,
  }));
  if (isClosedStatus(booking.status) || booking.status === 'completed') return happened;

  const reached = (booking.history ?? []).map((entry) => entry.status);
  const upcoming = NORMAL_STEPS.filter((step) => !reached.includes(step)).map((step) => ({
    key: `u-${step}`,
    label: HISTORY_LABELS[step],
    at: null,
    done: false,
  }));
  return [...happened, ...upcoming];
};
