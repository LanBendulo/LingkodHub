import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { DISPUTE_REASONS, formatDateTime } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import { PhotoPicker, PhotoStrip } from './ReportPhotos';
import { reportForm } from '../../utils/reportPhotos';
import './JobConfirmation.css';

/** Field errors from a 422, or a general message. Photo errors (images, images.0, ...) are shown together. */
const readErrors = (err, fields) => {
  const fieldErrors = err.response?.data?.errors ?? {};
  const found = {};
  fields.forEach((field) => { if (fieldErrors[field]) found[field] = fieldErrors[field][0]; });
  const photoKey = Object.keys(fieldErrors).find((key) => key === 'images' || key.startsWith('images.'));
  if (photoKey) found.images = fieldErrors[photoKey][0];
  if (Object.keys(found).length === 0) found.general = getErrorMessage(err);
  return found;
};

/** What LingkodHub decided, in words for this viewer. */
const resolutionText = (dispute, viewer) => {
  if (dispute.afterCompletion) {
    if (!dispute.priceReduction) return 'LingkodHub closed the report. The job stays completed with no change.';
    return viewer === 'resident'
      ? `LingkodHub is sending ${peso(dispute.priceReduction)} back to you.`
      : `LingkodHub sent ${peso(dispute.priceReduction)} back to the resident from this job's earnings.`;
  }
  if (dispute.resolution !== 'completed') return 'LingkodHub cancelled the booking.';
  return dispute.priceReduction
    ? `LingkodHub counted the job as done, with ${peso(dispute.priceReduction)} taken off the price.`
    : 'LingkodHub counted the job as done.';
};

/** The provider's one answer to a report: their side of the story and optional photos. */
const AnswerForm = ({ booking, onUpdated }) => {
  const [text, setText] = useState('');
  const [files, setFiles] = useState([]);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState({});

  const submit = async (e) => {
    e.preventDefault();
    if (text.trim().length < 10) {
      setErrors({ answer: text.trim() ? 'Please explain in a bit more detail (at least 10 characters).' : 'Write your side of the story.' });
      return;
    }
    setSaving(true);
    setErrors({});
    try {
      const { data } = await api.post(`/provider/bookings/${booking.id}/report-answer`, reportForm({ answer: text.trim() }, files));
      onUpdated(data.data, data.message, {});
    } catch (err) {
      setErrors(readErrors(err, ['answer']));
      setSaving(false);
    }
  };

  return (
    <form className="jc-answer-form" onSubmit={submit} noValidate>
      <label htmlFor="jc-answer" className="jc-label">Your side of the story</label>
      <p className="jc-muted jc-help">
        You can answer once. The resident and LingkodHub will see it.
        {booking.dispute.answerBy && <> Please answer by <strong>{formatDateTime(booking.dispute.answerBy)}</strong>.</>}
      </p>
      <textarea
        id="jc-answer"
        className="jc-input"
        rows={4}
        maxLength={2000}
        value={text}
        onChange={(e) => { setText(e.target.value); setErrors({}); }}
        disabled={saving}
        placeholder="What happened on your side? For example, what you fixed and how you left it."
      />
      {errors.answer && <p className="jc-error">{errors.answer}</p>}
      <div className="jc-label">Photos (optional)</div>
      <PhotoPicker id="jc-answer-photos" files={files} onChange={setFiles} onError={(message) => setErrors({ images: message })} disabled={saving} />
      {errors.images && <p className="jc-error">{errors.images}</p>}
      {errors.general && <p className="jc-error">{errors.general}</p>}
      <div className="jc-actions">
        <button type="submit" className="jc-btn jc-btn-dark" disabled={saving}>
          <i className="bi bi-send"></i>
          {saving ? 'Sending…' : 'Send answer'}
        </button>
      </div>
    </form>
  );
};

/** The resident's report, the provider's answer and, once resolved, LingkodHub's decision. */
const DisputeSummary = ({ booking, viewer, onUpdated }) => {
  const dispute = booking.dispute;
  const resolved = dispute.status === 'resolved';
  const reporter = viewer === 'resident' ? 'You reported' : 'The resident reported';
  const business = booking.provider.businessName;
  const answerFrom = viewer === 'provider' ? 'Your answer' : `Answer from ${business}`;

  return (
    <div className={`jc-dispute ${resolved ? 'jc-dispute-resolved' : ''}`}>
      <div className="jc-dispute-head">
        <i className="bi bi-flag-fill"></i>
        <strong>{reporter} a problem: {dispute.reasonLabel}</strong>
        {dispute.afterCompletion && <span className="jc-tag">After the job was completed</span>}
      </div>
      <p className="jc-quote">“{dispute.details}”</p>
      <PhotoStrip photos={dispute.photos} label="Report photo" />
      <div className="jc-muted">Reported {formatDateTime(dispute.createdAt)}</div>

      {dispute.answer ? (
        <div className="jc-answer">
          <div className="jc-answer-head"><i className="bi bi-chat-left-text"></i> {answerFrom}</div>
          <p className="jc-quote">“{dispute.answer.text}”</p>
          <PhotoStrip photos={dispute.answer.photos} label="Answer photo" />
          <div className="jc-muted">Sent {formatDateTime(dispute.answer.at)}</div>
        </div>
      ) : !resolved && viewer === 'provider' && booking.can?.answerReport ? (
        <AnswerForm booking={booking} onUpdated={onUpdated} />
      ) : !resolved && viewer === 'resident' && dispute.answerBy ? (
        <div className="jc-muted jc-review-note">
          <i className="bi bi-chat-left-dots"></i> {business} has been asked for their side of the story, by {formatDateTime(dispute.answerBy)}.
        </div>
      ) : null}

      {resolved ? (
        <div className="jc-resolution">
          <strong>{resolutionText(dispute, viewer)}</strong>
          {dispute.resolutionNotes && <span> {dispute.resolutionNotes}</span>}
          <div className="jc-muted">Resolved {formatDateTime(dispute.resolvedAt)}</div>
        </div>
      ) : (
        <div className="jc-muted jc-review-note">
          <i className="bi bi-hourglass-split"></i>{' '}
          LingkodHub is looking into it and may contact {viewer === 'resident' ? 'you and the provider' : 'you and the resident'}.
          {viewer === 'provider' && (dispute.afterCompletion
            ? ' The job stays completed; LingkodHub may send part of the price back from your earnings.'
            : ' You will be paid for this job only if it is counted as done.')}
        </div>
      )}
    </div>
  );
};

/** The resident's report form: reason, details and optional photos. */
const ReportForm = ({ booking, late, onBack, onUpdated }) => {
  const [reason, setReason] = useState('');
  const [details, setDetails] = useState('');
  const [files, setFiles] = useState([]);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState({});

  const submit = async (e) => {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      const { data } = await api.post(`/bookings/${booking.id}/report-problem`, reportForm({ reason, details: details.trim() }, files));
      onUpdated(data.data, data.message, { confirmed: false });
    } catch (err) {
      setErrors(readErrors(err, ['reason', 'details']));
      setSaving(false);
    }
  };

  return (
    <form onSubmit={submit} noValidate>
      <label htmlFor="jc-reason" className="jc-label">What went wrong?</label>
      <select id="jc-reason" className="jc-input" value={reason} onChange={(e) => { setReason(e.target.value); setErrors((cur) => ({ ...cur, reason: '' })); }} disabled={saving}>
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
        onChange={(e) => { setDetails(e.target.value); setErrors((cur) => ({ ...cur, details: '' })); }}
        disabled={saving}
        placeholder="Describe what happened. LingkodHub will read this, the provider's answer and your chat with them."
      />
      {errors.details && <p className="jc-error">{errors.details}</p>}

      <div className="jc-label">Photos (optional)</div>
      <PhotoPicker id="jc-report-photos" files={files} onChange={setFiles} onError={(message) => setErrors((cur) => ({ ...cur, images: message }))} disabled={saving} />
      {errors.images && <p className="jc-error">{errors.images}</p>}

      <p className="jc-muted">
        {late
          ? 'The job stays completed. The provider can answer, then an admin decides whether part or all of the service price is sent back to you.'
          : 'The provider can answer, then an admin decides whether the job counts as done (possibly with part of the price refunded) or the booking is cancelled (with what you paid refunded).'}
      </p>
      {errors.general && <p className="jc-error">{errors.general}</p>}

      <div className="jc-actions">
        <button type="button" className="jc-btn jc-btn-outline" disabled={saving} onClick={onBack}>Back</button>
        <button type="submit" className="jc-btn jc-btn-danger" disabled={saving}>
          <i className="bi bi-send"></i>
          {saving ? 'Sending…' : 'Send report'}
        </button>
      </div>
    </form>
  );
};

/**
 * End of the job. Residents confirm the job is done or report a problem (also up to 7 days after it is completed);
 * providers see that they're waiting and can answer a report. Shows the report and its outcome once there is one.
 * `onUpdated(booking, message, { confirmed })` gets the result.
 */
const JobConfirmation = ({ booking, viewer, onUpdated, cardClassName = 'section-card', titleClassName = 'section-title' }) => {
  const [mode, setMode] = useState('ask'); // ask | report
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const waiting = booking.status === 'for-confirmation';
  const late = viewer === 'resident' && booking.status === 'completed' && !booking.dispute && !!booking.can?.report && !!booking.reportUntil;
  if (!waiting && !booking.dispute && !late) return null;

  const autoConfirm = booking.autoConfirmAt ? formatDateTime(booking.autoConfirmAt) : null;

  const confirm = async () => {
    setSaving(true);
    setError('');
    try {
      const { data } = await api.post(`/bookings/${booking.id}/confirm`, {});
      onUpdated(data.data, data.message, { confirmed: true });
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const title = booking.dispute ? 'Reported Problem'
    : late ? 'Problem with the work?'
      : viewer === 'resident' ? 'Is the job done?' : 'Waiting for Confirmation';

  return (
    <div className={`${cardClassName} jc-card ${late ? 'jc-card-quiet' : ''}`}>
      <h3 className={titleClassName}>
        <i className={`bi ${booking.dispute || late ? 'bi-flag' : 'bi-clipboard-check'}`}></i>
        {title}
      </h3>

      {booking.dispute && <DisputeSummary booking={booking} viewer={viewer} onUpdated={onUpdated} />}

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
            <button type="button" className="jc-btn jc-btn-primary" disabled={saving} onClick={confirm}>
              <i className="bi bi-check2-circle"></i>
              {saving ? 'Saving…' : 'Confirm job done'}
            </button>
            <button type="button" className="jc-btn jc-btn-outline" disabled={saving} onClick={() => { setError(''); setMode('report'); }}>
              <i className="bi bi-flag"></i>
              Report a problem
            </button>
          </div>
          {error && <p className="jc-error">{error}</p>}
        </>
      )}

      {late && mode === 'ask' && (
        <>
          <p className="jc-text">
            If something is wrong with the work (for example, the problem came back), you can report it until{' '}
            <strong>{formatDateTime(booking.reportUntil)}</strong>.
          </p>
          <div className="jc-actions">
            <button type="button" className="jc-btn jc-btn-outline" onClick={() => setMode('report')}>
              <i className="bi bi-flag"></i>
              Report a problem
            </button>
          </div>
        </>
      )}

      {(waiting || late) && viewer === 'resident' && booking.can?.report && mode === 'report' && (
        <ReportForm booking={booking} late={late} onBack={() => setMode('ask')} onUpdated={onUpdated} />
      )}
    </div>
  );
};

export default JobConfirmation;
