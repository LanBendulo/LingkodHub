import { closedLabel, formatDateTime, isClosedStatus } from '../../utils/bookings';
import './BookingProgress.css';

/** The usual path of a booking. 'scheduled' counts as accepted. */
const STEPS = [
  { key: 'pending', label: 'Requested' },
  { key: 'confirmed', label: 'Accepted' },
  { key: 'in-progress', label: 'Started' },
  { key: 'for-confirmation', label: 'Marked done' },
  { key: 'completed', label: 'Completed' },
];

const stepIndex = (status) => STEPS.findIndex((step) => step.key === (status === 'scheduled' ? 'confirmed' : status));

/**
 * A slim horizontal stepper: steps reached (with their time), the step the booking is waiting on,
 * and the steps still to come. A closed booking ends in a red step; a reported problem takes the
 * place of "Marked done" while LingkodHub reviews it.
 */
const BookingProgress = ({ booking }) => {
  const history = booking.history ?? [];
  const reachedAt = {};
  history.forEach((entry) => {
    const index = stepIndex(entry.status);
    if (index >= 0) reachedAt[index] = entry.at; // the last time each step was reached
  });
  const reached = Math.max(0, stepIndex(booking.status), ...Object.keys(reachedAt).map(Number));
  const closed = isClosedStatus(booking.status);

  let steps = STEPS.map((step, index) => ({
    ...step,
    at: reachedAt[index] ?? null,
    state: index <= reached ? 'done' : index === reached + 1 ? 'current' : 'todo',
  }));

  if (booking.status === 'completed') {
    steps = steps.map((step) => ({ ...step, state: 'done' }));
  } else if (booking.status === 'disputed') {
    const reportedAt = [...history].reverse().find((entry) => entry.status === 'disputed')?.at ?? null;
    steps = steps.map((step) => (step.key === 'for-confirmation'
      ? { ...step, label: 'Problem reported', at: reportedAt, state: 'problem' }
      : step.key === 'completed' ? { ...step, state: 'todo' } : step));
  } else if (closed) {
    const closedAt = [...history].reverse().find((entry) => entry.status === booking.status)?.at ?? null;
    steps = [
      ...steps.slice(0, reached + 1),
      { key: 'closed', label: closedLabel(booking.status), at: closedAt, state: 'closed' },
    ];
  }

  const current = steps.find((step) => step.state === 'current' || step.state === 'problem');

  return (
    <ol className={`bp-steps ${closed ? 'is-closed' : ''}`} aria-label="Booking progress">
      {steps.map((step) => (
        <li key={step.key} className={`bp-step is-${step.state}`} aria-current={step === current ? 'step' : undefined}>
          <span className="bp-dot" aria-hidden="true">
            {step.state === 'done' && <i className="bi bi-check-lg"></i>}
            {step.state === 'closed' && <i className="bi bi-x-lg"></i>}
            {step.state === 'problem' && <i className="bi bi-flag-fill"></i>}
          </span>
          <span className="bp-label">
            {step.label}
            <span className="visually-hidden">
              {{ done: ' (done)', current: ' (next)', todo: '', closed: '', problem: ' (being reviewed)' }[step.state]}
            </span>
          </span>
          {step.at && <span className="bp-time">{formatDateTime(step.at)}</span>}
          {step.state === 'current' && <span className="bp-time bp-now">Next</span>}
        </li>
      ))}
    </ol>
  );
};

export default BookingProgress;
