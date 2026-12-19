import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { REVIEW_MAX_LENGTH } from '../../utils/reviews';
import ReviewReply from './ReviewReply';
import './Reviews.css';

/**
 * The provider's reply to one review: shows it with Edit / Remove, or a Reply button.
 * `onSaved(review, message)` gets the review back from the server.
 */
const ReplyEditor = ({ review, businessName, onSaved }) => {
  const [mode, setMode] = useState('view'); // view | edit | remove
  const [text, setText] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const reply = review.reply;

  const open = () => { setText(reply?.text ?? ''); setError(''); setMode('edit'); };
  const cancel = () => { setError(''); setMode('view'); };

  const send = async (request) => {
    setSaving(true);
    setError('');
    try {
      const { data } = await request();
      setMode('view');
      onSaved(data.data, data.message);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const save = () => {
    if (!text.trim()) {
      setError('Write your reply first.');
      return;
    }
    send(() => api.put(`/provider/reviews/${review.id}/reply`, { reply: text.trim() }));
  };

  const remove = () => send(() => api.delete(`/provider/reviews/${review.id}/reply`));

  const fieldId = `rv-reply-${review.id}`;

  if (mode === 'edit') {
    return (
      <div className="rv-reply-form">
        <label htmlFor={fieldId} className="rv-label">{reply ? 'Edit your public reply' : 'Your public reply'}</label>
        <textarea
          id={fieldId}
          className="rv-textarea"
          rows={3}
          maxLength={REVIEW_MAX_LENGTH}
          value={text}
          onChange={(e) => { setText(e.target.value); setError(''); }}
          placeholder="Thank the resident or explain what happened. Everyone can see your reply on your profile."
          disabled={saving}
          autoFocus
        />
        <div className="rv-reply-actions">
          <span className="rv-count">{text.length}/{REVIEW_MAX_LENGTH}</span>
          <button type="button" className="rv-btn-sm rv-btn-light" onClick={cancel} disabled={saving}>Cancel</button>
          <button type="button" className="rv-btn-sm rv-btn-primary" onClick={save} disabled={saving}>
            {saving ? 'Saving…' : reply ? 'Save Reply' : 'Post Reply'}
          </button>
        </div>
        {error && <p className="rv-error" role="alert">{error}</p>}
      </div>
    );
  }

  if (!reply) {
    return (
      <button type="button" className="rv-btn-sm rv-btn-outline rv-reply-open" onClick={open}>
        <i className="bi bi-reply"></i> Reply
      </button>
    );
  }

  return (
    <div>
      <ReviewReply reply={reply} businessName={businessName} />
      {mode === 'remove' ? (
        <div className="rv-reply-actions rv-confirm">
          <span>Remove your reply? The review stays.</span>
          <button type="button" className="rv-btn-sm rv-btn-light" onClick={cancel} disabled={saving}>Keep It</button>
          <button type="button" className="rv-btn-sm rv-btn-danger" onClick={remove} disabled={saving}>
            {saving ? 'Removing…' : 'Remove'}
          </button>
        </div>
      ) : (
        <div className="rv-reply-actions">
          <button type="button" className="rv-link" onClick={open}><i className="bi bi-pencil"></i> Edit reply</button>
          <button type="button" className="rv-link rv-link-danger" onClick={() => { setError(''); setMode('remove'); }}>
            <i className="bi bi-trash"></i> Remove
          </button>
        </div>
      )}
      {error && <p className="rv-error" role="alert">{error}</p>}
    </div>
  );
};

export default ReplyEditor;
