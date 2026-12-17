import { todayInDavao } from './bookings';

/** Date maths on "YYYY-MM-DD" strings (calendar days in Davao City, no time zone shifts). */
const parts = (date) => date.split('-').map(Number);
const toString = (d) => d.toISOString().slice(0, 10);
export const addDays = (date, days) => {
  const [y, m, d] = parts(date);
  return toString(new Date(Date.UTC(y, m - 1, d + days)));
};
export const daysBetween = (from, to) => {
  const [a, b] = [parts(from), parts(to)];
  return Math.round((Date.UTC(b[0], b[1] - 1, b[2]) - Date.UTC(a[0], a[1] - 1, a[2])) / 86400000) + 1;
};

const isDate = (value) => /^\d{4}-\d{2}-\d{2}$/.test(value ?? '');

/** The periods offered on the Reports page, worked out from today in Davao City. */
export const reportPresets = () => {
  const today = todayInDavao();
  const [y, m] = parts(today);
  const firstOfMonth = `${y}-${String(m).padStart(2, '0')}-01`;
  const lastMonthEnd = addDays(firstOfMonth, -1);
  return [
    { id: 'this-month', label: 'This month', from: firstOfMonth, to: today },
    { id: 'last-month', label: 'Last month', from: `${lastMonthEnd.slice(0, 7)}-01`, to: lastMonthEnd },
    { id: 'last-30', label: 'Last 30 days', from: addDays(today, -29), to: today },
    { id: 'this-year', label: 'This year', from: `${y}-01-01`, to: today },
  ];
};

/** Problem with a chosen period, or '' if it is fine (the server checks the same). */
export const periodProblem = (from, to) => {
  if (!isDate(from) || !isDate(to)) return 'Choose a start and an end date.';
  if (to < from) return 'The end date must be on or after the start date.';
  if (daysBetween(from, to) > 366) return 'Choose a period of one year or less.';
  return '';
};

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** "Dec 1 – 14, 2026", "Nov 3 – Dec 2, 2026" or "Dec 1, 2025 – Jan 5, 2026". */
export const formatPeriod = (from, to) => {
  const [y1, m1, d1] = parts(from);
  const [y2, m2, d2] = parts(to);
  if (from === to) return `${MONTHS[m1 - 1]} ${d1}, ${y1}`;
  if (y1 !== y2) return `${MONTHS[m1 - 1]} ${d1}, ${y1} – ${MONTHS[m2 - 1]} ${d2}, ${y2}`;
  if (m1 === m2) return `${MONTHS[m1 - 1]} ${d1} – ${d2}, ${y1}`;
  return `${MONTHS[m1 - 1]} ${d1} – ${MONTHS[m2 - 1]} ${d2}, ${y1}`;
};

export const REPORT_TYPES = [
  {
    id: 'bookings', title: 'Bookings', icon: 'bi-calendar-check',
    desc: 'Every request made in the period: service, barangay, resident, provider, status, cancellations, amounts and payment.',
  },
  {
    id: 'payments', title: 'Payments', icon: 'bi-wallet2',
    desc: 'Payments made, sent for checking or refunded in the period, with reference numbers and receipt numbers.',
  },
  {
    id: 'providers', title: 'Provider performance', icon: 'bi-briefcase',
    desc: 'Every approved provider: requests received, declines, cancellations, no-shows, completed jobs, earnings and rating.',
  },
  {
    id: 'services', title: 'Service demand', icon: 'bi-tools',
    desc: 'Every active service: requests, completed, unanswered, cancelled, and how many providers offer it.',
  },
  {
    id: 'barangays', title: 'Barangay demand', icon: 'bi-geo-alt',
    desc: 'Every barangay in Davao City: requests, completed, unanswered, and how many providers serve it.',
  },
];
