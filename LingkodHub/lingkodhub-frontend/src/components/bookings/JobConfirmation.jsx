import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { DISPUTE_REASONS, formatDateTime } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import './JobConfirmation.css';

/** The resident's report and, once resolved, LingkodHub's decision. */
const DisputeSummary = ({ dispute, viewer }) => {
  const resolved = dispute.status === 'resolved';
  const reporter = viewer === 'resident' ? 'You reported' : 'The resident reported';
  return (
    <div className={`jc-dispute ${resolved ? 'jc-dispute-resolved' : ''}`}>
      <div className="jc-dispute-head">
        <i className="bi bi-flag-fill"></i>
        <strong>{reporter} a problem: {dispute.reasonLabel}</strong>
      </div>
      <p className="jc-quote">“{dispute.details}”</p>
      <div className="jc-muted">Reported {formatDateTime(dispute.createdAt)}</div>
      {resolved ? (
        <div className="jc-resolution">
          <strong>
            {dispute.resolution !== 'completed' ? 'LingkodHub cancelled the booking.'
              : dispute.priceReduction ? `LingkodHub counted the job as done, with ${peso(dispute.priceReduction)} taken off the price.`
                : 'LingkodHub counted the job as done.'}
          </strong>
          {dispute.resolutionNotes && <span> {dispute.resolutionNotes}</span>}
          <div className="jc-muted">Resolved {formatDateTime(dispute.resolvedAt)}</div>
        </div>
      ) : (
        <div className="jc-muted jc-review-note">
          <i className="bi bi-hourglass-split"></i>{' '}
          LingkodHub is looking into it and may contact {viewer === 'resident' ? 'you and the provider' : 'you and the resident'}.
          {viewer === 'provider' && ' You will be paid for this job only if it is counted as done.'}
        </div>
      )}
    </div>
  );
};

/**
 * End of the job. Residents confirm the job is done or report a problem; providers see that they're waiting.
 * Shows the report (and its outcome) once there is one. `onUpdated(booking, message, { confirmed })` gets the result.
 */
const JobConfirmation = ({ booking, viewer, onUpdated, cardClassName = 'section-card', titleClassName = 'section-title' }) => {
  const [mode, setMode] = useState('ask'); // ask | report
  const [reason, setReason] = useState('');
  const [details, setDetails] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState({});

  const waiting = booking.status === 'for-confirmation';
  if (!waiting && !booking.dispute) return null;

  const autoConfirm = booking.autoConfirmAt ? formatDateTime(booking.autoConfirmAt) : null;

  const run = async (path, body, confirmed) => {
    setSaving(true);
    setErrors({});
    try {
      const { data } = await api.post(`/bookings/${booking.id}/${path}`, body);
      onUpdated(data.data, data.message, { confirmed });
    } catch (err) {
      const fieldErrors = err.response?.data?.errors ?? {};
      setErrors({ reason: fieldErrors.reason?.[0], details: fieldErrors.details?.[0], general: fieldErrors.reason || fieldErrors.details ? '' : getErrorMessage(err) });
    } finally {
      setSaving(false);
    }
  };

  const submitReport = (e) => {
    e.preventDefault();
    run('report-problem', { reason, details: details.trim() }, false);
  };

  return (
    <div className={`${cardClassName} jc-card`}>
      <h3 className={titleClassName}>
        <i className={`bi ${booking.dispute ? 'bi-flag' : 'bi-clipboard-check'}`}></i>
        {booking.dispute ? 'Reported Problem' : viewer === 'resident' ? 'Is the job done?' : 'Waiting for Confirmation'}
      </h3>

      {booking.dispute && <DisputeSummary dispute={booking.dispute} viewer={viewer} />}

      {waiting && viewer !== 'resident' && (
        <p className="jc-text">
          You marked this job as done. The resident can confirm it or report a problem.
          {autoConfirm && <> If they don&apos;t answer, it is confirmed automatically on <strong>{autoConfirm}</strong>.</>}
          {' '}Your earnings count once it is confirmed.
        </p>
      )}

      {waiting && viewer === 'resident' && booking.can?.confirm && mode === 'ask' && (
        <>
          <p className="jc-text">
            {booking.provider.businessName} marked this job as done. Please check the work, then confirm it or tell us what is wrong.
            {autoConfirm && <> Without an answer it will be confirmed automatically on <strong>{autoConfirm}</strong>.</>}
          </p>
          <div className="jc-actions">
            <button type="button" className="jc-btn jc-btn-primary" disabled={saving} onClick={() => run('confirm', {}, true)}>
              <i className="bi bi-check2-circle"></i>
              {saving ? 'Saving…' : 'Confirm job done'}
            </button>
            <button type="button" className="jc-btn jc-btn-outline" disabled={saving} onClick={() => { setErrors({}); setMode('report'); }}>
              <i className="bi bi-flag"></i>
              Report a problem
            </button>
          </div>
          {errors.general && <p className="jc-error">{errors.general}</p>}
        </>
      )}

      {waiting && viewer === 'resident' && booking.can?.report && mode === 'report' && (
        <form onSubmit={submitReport} noValidate>
          <label htmlFor="jc-reason" className="jc-label">What went wrong?</label>
          <select id="jc-reason" className="jc-input" value={reason} onChange={(e) => setReason(e.target.value)} disabled={saving}>
            <option value="">Choose one…</option>
            {DISPUTE_REASONS.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
          </select>
          {errors.reason && <p className="jc-error">{errors.reason}</p>}

          <label htmlFor="jc-details" className="jc-label">Details</label>
          <textarea
            id="jc-details"
            className="jc-input"
            rows={4}
            maxLength={2000}
            value={details}
            onChange={(e) => setDetails(e.target.value)}
            disabled={saving}
            placeholder="Describe what happened. LingkodHub will read this and the chat with the provider."
          />
          {errors.details && <p className="jc-error">{errors.details}</p>}
          <p className="jc-muted">An admin will review it and decide whether the job counts as done (possibly with part of the price refunded) or the booking is cancelled (with what you paid refunded).</p>
          {errors.general && <p className="jc-error">{errors.general}</p>}

          <div className="jc-actions">
            <button type="button" className="jc-btn jc-btn-outline" disabled={saving} onClick={() => setMode('ask')}>Back</button>
            <button type="submit" className="jc-btn jc-btn-danger" disabled={saving}>
              <i className="bi bi-send"></i>
              {saving ? 'Sending…' : 'Send report'}
            </button>
          </div>
        </form>
      )}
    </div>
  );
};

export default JobConfirmation;
