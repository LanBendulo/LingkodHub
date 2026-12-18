import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { getErrorMessage } from '../../../api/client';
import { formatBookingDate, formatBookingTime, todayInDavao } from '../../../utils/bookings';

const dayCount = ({ start, end }) => Math.round((new Date(`${end}T00:00`) - new Date(`${start}T00:00`)) / 86400000) + 1;

/**
 * Whole days the provider doesn't work (holidays, leave, sick days), saved right away.
 * Adding days off declines unanswered requests on them; the server refuses while an accepted job
 * is on those dates and lists the jobs, which are linked here so the provider can move or cancel them.
 * `onSaved(scheduleData)` gets the refreshed schedule.
 */
const DaysOffCard = ({ daysOff, onSaved }) => {
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [reason, setReason] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [blockingJobs, setBlockingJobs] = useState([]);
  const [notice, setNotice] = useState('');

  const reset = () => { setError(''); setBlockingJobs([]); setNotice(''); };

  const add = async (e) => {
    e.preventDefault();
    reset();
    if (!start) {
      setError('Choose the first day off.');
      return;
    }
    if (end && end < start) {
      setError('The last day off must be on or after the first.');
      return;
    }
    setSaving(true);
    try {
      const { data } = await api.post('/provider/days-off', { start_date: start, end_date: end || undefined, reason: reason.trim() || undefined });
      onSaved(data.data);
      setNotice(data.message);
      setStart('');
      setEnd('');
      setReason('');
    } catch (err) {
      const errors = err.response?.data?.errors;
      const jobs = err.response?.data?.jobs ?? [];
      setBlockingJobs(jobs);
      setError(jobs.length === 1
        ? 'You have an accepted job on these dates. Move it to another day (ask the resident) or cancel it first:'
        : jobs.length > 1
          ? 'You have accepted jobs on these dates. Move them to another day (ask the resident) or cancel them first:'
          : errors ? Object.values(errors)[0][0] : getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const remove = async (dayOff) => {
    if (!window.confirm(`Remove your day off on ${dayOff.label}? Residents will be able to book you then again.`)) return;
    reset();
    setSaving(true);
    try {
      const { data } = await api.delete(`/provider/days-off/${dayOff.id}`);
      onSaved(data.data);
      setNotice(data.message);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  return (
    <section className="wh-card">
      <div className="wh-card-head">
        <h2><i className="bi bi-calendar-x"></i> Days off</h2>
        <span className="wh-count">{daysOff.length} coming up</span>
      </div>
      <p className="wh-hint">
        Holidays, leave or sick days. Residents can&apos;t book you on these dates, and requests you haven&apos;t answered
        on them are declined for you (the residents are told). Saved right away.
      </p>

      {daysOff.length === 0 ? (
        <p className="wh-closed wh-off-empty">No days off coming up.</p>
      ) : (
        <ul className="wh-off-list">
          {daysOff.map((dayOff) => (
            <li key={dayOff.id} className="wh-off-item">
              <div>
                <strong>{dayOff.label}</strong>
                <span className="wh-off-meta">
                  {dayCount(dayOff) === 1 ? '1 day' : `${dayCount(dayOff)} days`}{dayOff.reason && ` · ${dayOff.reason}`}
                </span>
              </div>
              <button type="button" className="wh-link wh-link-danger" onClick={() => remove(dayOff)} disabled={saving}>Remove</button>
            </li>
          ))}
        </ul>
      )}

      <form className="wh-off-form" onSubmit={add} noValidate>
        <div className="wh-off-row">
          <label>
            <span>From</span>
            <input type="date" min={todayInDavao()} value={start} disabled={saving}
              onChange={(e) => { setStart(e.target.value); if (end && end < e.target.value) setEnd(''); reset(); }} />
          </label>
          <label>
            <span>To (optional)</span>
            <input type="date" min={start || todayInDavao()} value={end} disabled={saving}
              onChange={(e) => { setEnd(e.target.value); reset(); }} />
          </label>
        </div>
        <label className="wh-off-reason">
          <span>Note for yourself (optional)</span>
          <input type="text" maxLength={100} value={reason} placeholder="e.g. Christmas, family trip" disabled={saving}
            onChange={(e) => setReason(e.target.value)} />
        </label>
        <button type="submit" className="wh-off-add" disabled={saving}>
          <i className="bi bi-plus-lg"></i> {saving ? 'Saving…' : end && end !== start ? 'Add days off' : 'Add day off'}
        </button>
      </form>

      {error && (
        <div className="wh-alert wh-alert-danger wh-off-alert">
          {error}
          {blockingJobs.length > 0 && (
            <ul className="wh-off-jobs">
              {blockingJobs.map((job) => (
                <li key={job.id}>
                  <Link to={`/provider/booking/${job.id}`}>{job.reference}</Link>
                  {' '}· {job.service}, {formatBookingDate(job.date)} at {formatBookingTime(job.time)}
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
      {notice && <div className="wh-alert wh-alert-success wh-off-alert"><i className="bi bi-check-circle"></i> {notice}</div>}
    </section>
  );
};

export default DaysOffCard;
