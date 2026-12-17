import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { formatBookingDate, formatBookingTime, formatDateTime, todayInDavao } from '../../utils/bookings';
import TimeSlotPicker from './TimeSlotPicker';
import './Reschedule.css';

const STATUS = {
  pending: { label: 'Waiting for an answer', className: 'rs-badge-pending' },
  accepted: { label: 'Accepted', className: 'rs-badge-accepted' },
  changed: { label: 'Changed', className: 'rs-badge-accepted' },
  declined: { label: 'Declined', className: 'rs-badge-declined' },
  withdrawn: { label: 'Withdrawn', className: 'rs-badge-muted' },
  expired: { label: 'Not answered', className: 'rs-badge-muted' },
};

const when = (date, time) => `${formatBookingDate(date)} at ${formatBookingTime(time)}`;

/**
 * Moving a booking to another date/time. Before the provider accepts, the resident changes it
 * directly; after that, either side asks and the other accepts or declines.
 * `onUpdated(booking, message)` gets the refreshed booking after an action.
 */
const Reschedule = ({ booking, viewer, onUpdated, cardClassName = 'section-card', titleClassName = 'section-title' }) => {
  const history = booking.reschedules ?? [];
  const can = booking.can ?? {};
  const isResident = viewer === 'resident';
  const other = isResident ? 'provider' : 'resident';
  const base = isResident ? `/bookings/${booking.id}` : `/provider/bookings/${booking.id}`;
  const direct = isResident && booking.status === 'pending';
  const open = history.find((r) => r.status === 'pending');

  const [showForm, setShowForm] = useState(false);
  const [date, setDate] = useState('');
  const [time, setTime] = useState('');
  const [reason, setReason] = useState('');
  const [note, setNote] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  if (!can.reschedule && !open && history.length === 0) return null;

  const run = async (request) => {
    setSaving(true);
    setError('');
    try {
      const { data } = await request();
      onUpdated(data.data, data.message);
      return true;
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors)[0][0] : getErrorMessage(err));
      return false;
    } finally {
      setSaving(false);
    }
  };

  const submit = async (e) => {
    e.preventDefault();
    if (!date || !time) {
      setError('Choose the new date and time.');
      return;
    }
    const ok = await run(() => api.post(`${base}/reschedule`, { date, time, reason: reason.trim() || null }));
    if (ok) {
      setShowForm(false);
      setDate('');
      setTime('');
      setReason('');
    }
  };

  const respond = async (decision) => {
    const ok = await run(() => api.post(`${base}/reschedule/respond`, { decision, note: note.trim() || null }));
    if (ok) setNote('');
  };

  const withdraw = () => {
    if (!window.confirm('Withdraw your request for a new time?')) return;
    run(() => api.post(`${base}/reschedule/withdraw`));
  };

  const past = history.filter((r) => r.status !== 'pending').reverse();

  return (
    <div className={cardClassName}>
      <h3 className={titleClassName}>
        <i className="bi bi-calendar-event"></i>
        Date &amp; Time
      </h3>

      {open && can.respondToReschedule && (
        <div className="rs-request">
          <div className="rs-request-title">
            <i className="bi bi-exclamation-circle-fill"></i>
            The {other} asked to move this booking
          </div>
          <div className="rs-move">
            <span className="rs-old">{when(open.previousDate, open.previousTime)}</span>
            <i className="bi bi-arrow-right"></i>
            <strong>{when(open.proposedDate, open.proposedTime)}</strong>
          </div>
          {open.reason && <p className="rs-reason">&ldquo;{open.reason}&rdquo;</p>}
          <label htmlFor="rs-note" className="rs-label">Note (optional)</label>
          <textarea id="rs-note" className="rs-input" rows={2} maxLength={500} value={note}
            onChange={(e) => setNote(e.target.value)} disabled={saving} />
          <div className="rs-actions">
            <button type="button" className="rs-button rs-primary" onClick={() => respond('accept')} disabled={saving}>
              <i className="bi bi-check-lg"></i> Accept new time
            </button>
            <button type="button" className="rs-button rs-danger" onClick={() => respond('decline')} disabled={saving}>
              <i className="bi bi-x-lg"></i> Keep the current time
            </button>
          </div>
        </div>
      )}

      {open && can.withdrawReschedule && (
        <div className="rs-waiting">
          <div>
            You asked to move this to <strong>{when(open.proposedDate, open.proposedTime)}</strong>.
            Waiting for the {other} to answer.
          </div>
          <button type="button" className="rs-link" onClick={withdraw} disabled={saving}>Withdraw request</button>
        </div>
      )}

      {can.reschedule && !showForm && (
        <>
          <p className="rs-hint">
            {direct
              ? 'The provider hasn\'t accepted yet, so you can change the date or time directly.'
              : `Need another date or time? Ask the ${other}; the booking only moves if they accept.`}
          </p>
          <button type="button" className="rs-button rs-outline" onClick={() => { setShowForm(true); setError(''); }}>
            <i className="bi bi-calendar-plus"></i> {direct ? 'Change date or time' : 'Ask for a new time'}
          </button>
        </>
      )}

      {can.reschedule && showForm && (
        <form className="rs-form" onSubmit={submit}>
          <label htmlFor="rs-date" className="rs-label">New date</label>
          <input id="rs-date" type="date" className="rs-input" min={todayInDavao()} value={date}
            onChange={(e) => { setDate(e.target.value); setTime(''); setError(''); }} disabled={saving} />
          <span className="rs-label">New time</span>
          <TimeSlotPicker providerId={booking.provider.id} date={date} value={time} bookingId={booking.id}
            onChange={(t) => { setTime(t); setError(''); }} disabled={saving} />
          <label htmlFor="rs-why" className="rs-label rs-gap">Reason (optional)</label>
          <textarea id="rs-why" className="rs-input" rows={2} maxLength={500} value={reason}
            placeholder={isResident ? 'e.g. I will be at work that day' : 'e.g. A part I need arrives on Thursday'}
            onChange={(e) => setReason(e.target.value)} disabled={saving} />
          <div className="rs-actions">
            <button type="submit" className="rs-button rs-primary" disabled={saving}>
              {saving ? 'Sending…' : direct ? 'Save new time' : `Send to ${other}`}
            </button>
            <button type="button" className="rs-button rs-outline" onClick={() => setShowForm(false)} disabled={saving}>Cancel</button>
          </div>
        </form>
      )}

      {error && <p className="rs-error">{error}</p>}

      {past.length > 0 && (
        <ul className="rs-list">
          {past.map((r) => (
            <li key={r.id} className="rs-item">
              <div className="rs-item-head">
                <span>{when(r.previousDate, r.previousTime)} → <strong>{when(r.proposedDate, r.proposedTime)}</strong></span>
                <span className={`rs-badge ${STATUS[r.status]?.className ?? ''}`}>{STATUS[r.status]?.label ?? r.status}</span>
              </div>
              <div className="rs-item-meta">
                {r.status === 'changed' ? 'Changed' : 'Asked'} by {r.requestedBy === viewer ? 'you' : `the ${r.requestedBy}`} · {formatDateTime(r.createdAt)}
                {r.reason && <> · &ldquo;{r.reason}&rdquo;</>}
              </div>
              {r.responseNote && <div className="rs-item-meta">{r.responseNote}</div>}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
};

export default Reschedule;
