/** Provider requests: a new business name, or a service that isn't in the catalogue (see ProviderRequest.php). */

export const REQUEST_STATUS = {
  pending: { label: 'Waiting for LingkodHub', color: '#92400e', bg: '#fef3c7', icon: 'bi-hourglass-split' },
  approved: { label: 'Approved', color: '#166534', bg: '#dcfce7', icon: 'bi-check-circle-fill' },
  declined: { label: 'Not approved', color: '#991b1b', bg: '#fee2e2', icon: 'bi-x-circle-fill' },
  withdrawn: { label: 'Withdrawn', color: '#475569', bg: '#f1f5f9', icon: 'bi-arrow-counterclockwise' },
};

export const requestStatus = (status) => REQUEST_STATUS[status] ?? REQUEST_STATUS.pending;

export const PRICING_OPTIONS = [
  { value: 'job', label: 'One price for the job', hint: 'Residents pay one price, e.g. a full house cleaning.' },
  { value: 'unit', label: 'A price per item', hint: 'Residents choose how many, e.g. per window or per seat.' },
  { value: 'quote', label: 'Inspection, then a quote', hint: 'The cause is only known on site: residents book an inspection and you quote the repair.' },
];

export const pricingLabel = (value) => PRICING_OPTIONS.find((o) => o.value === value)?.label ?? value;

/** "30 mins", "1 hour", "1.5 hours". */
export const minutesLabel = (minutes) => {
  if (minutes < 60) return `${minutes} mins`;
  const hours = Math.round((minutes / 60) * 10) / 10;
  return `${hours} ${minutes === 60 ? 'hour' : 'hours'}`;
};

/** First field error from a 422 response, by field: { name: 'message' }. */
export const fieldErrors = (err) => {
  const errors = err.response?.status === 422 ? err.response.data.errors : null;
  return errors ? Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]])) : null;
};
