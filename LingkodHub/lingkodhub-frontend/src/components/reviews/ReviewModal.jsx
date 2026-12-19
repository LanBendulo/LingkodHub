import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { StarPicker } from './Stars';
import { REVIEW_EDIT_DAYS, REVIEW_MAX_LENGTH, formatReviewDate } from '../../utils/reviews';
import './Reviews.css';

/**
 * Write a review for a completed booking, or edit one already posted.
 * New: pass `bookingId`. Edit: pass `review` (needs id, rating, review, editableUntil, reply).
 * `onSaved(review, message)` gets the saved review from the server.
 */
const ReviewModal = ({ bookingId, review = null, businessName, intro, onClose, onSaved }) => {
  const editing = !!review;
  const [rating, setRating] = useState(review?.rating ?? 0);
  const [text, setText] = useState(review?.review ?? '');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const save = async () => {
    if (!rating) {
      setError('Please choose a star rating.');
      return;
    }
    setSaving(true);
    setError('');
    const payload = { rating, review: text.trim() || null };
    try {
      const { data } = editing
        ? await api.put(`/reviews/${review.id}`, payload)
        : await api.post(`/bookings/${bookingId}/review`, payload);
      onSaved(data.data, data.message);
    } catch (err) {
      setError(getErrorMessage(err));
      setSaving(false);
    }
  };

  const close = () => !saving && onClose();

  return (
    <div className="rv-overlay" onClick={close}>
      <div className="rv-modal" onClick={(e) => e.stopPropagation()} role="dialog" aria-modal="true" aria-labelledby="rv-modal-title">
        <div className="rv-modal-head">
          <h3 id="rv-modal-title">{editing ? 'Edit your review of' : 'Rate'} {businessName}</h3>
          <button type="button" className="rv-close" onClick={close} disabled={saving} aria-label="Close">
            <i className="bi bi-x"></i>
          </button>
        </div>
        <div className="rv-modal-body">
          {intro && <p className="rv-intro">{intro}</p>}
          <StarPicker value={rating} onChange={(value) => { setRating(value); setError(''); }} disabled={saving} />
          <label htmlFor="rv-text" className="rv-label">Your review (optional)</label>
          <textarea
            id="rv-text"
            className="rv-textarea"
            rows={4}
            maxLength={REVIEW_MAX_LENGTH}
            value={text}
            onChange={(e) => setText(e.target.value)}
            placeholder="What went well? Was the provider on time and was the problem fixed?"
            disabled={saving}
          />
          <div className="rv-count">{text.length}/{REVIEW_MAX_LENGTH}</div>
          <div className="lh-review-note">
            <i className="bi bi-info-circle-fill"></i>
            <span>
              {editing
                ? <>You can change it until {formatReviewDate(review.editableUntil)}. It will show as edited, and {businessName} will be told{review.reply ? ' (their reply stays)' : ''}.</>
                : <>Your review is public on the provider&apos;s profile with your first name and last initial. You can edit it for {REVIEW_EDIT_DAYS} days after posting.</>}
            </span>
          </div>
          {error && <p className="rv-error" role="alert">{error}</p>}
        </div>
        <div className="rv-modal-foot">
          <button type="button" className="rv-btn rv-btn-light" onClick={close} disabled={saving}>
            {editing ? 'Cancel' : 'Not Now'}
          </button>
          <button type="button" className="rv-btn rv-btn-star" onClick={save} disabled={saving}>
            <i className={`bi ${editing ? 'bi-check-lg' : 'bi-send'}`}></i>
            {saving ? 'Saving…' : editing ? 'Save Changes' : 'Post Review'}
          </button>
        </div>
      </div>
    </div>
  );
};

export default ReviewModal;
