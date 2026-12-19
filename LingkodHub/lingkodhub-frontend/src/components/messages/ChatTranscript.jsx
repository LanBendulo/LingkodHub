import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { formatMessageDay, formatMessageTime } from '../../utils/messages';
import MessagePhotos from './MessagePhotos';
import './Messages.css';

/**
 * A booking's chat for admins: read only, with photos. Loaded once when shown; the server records every
 * opening in the activity log. `path` is /admin/bookings/{id}/messages or /admin/disputes/{id}/messages.
 */
const ChatTranscript = ({ path }) => {
  const [state, setState] = useState({ path: null, messages: null, meta: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get(path)
      .then(({ data }) => { if (!cancelled) setState({ path, messages: data.data, meta: data.meta, error: '' }); })
      .catch((err) => { if (!cancelled) setState({ path, messages: [], meta: null, error: getErrorMessage(err, 'Could not load the chat.') }); });
    return () => { cancelled = true; };
  }, [path]);

  const { messages, meta, error } = state.path === path ? state : { messages: null, meta: null, error: '' };
  if (error) return <div className="pc-alert pc-alert-danger" role="alert"><span>{error}</span></div>;
  if (!messages) return <div className="pc-muted">Loading chat…</div>;
  if (messages.length === 0) return <div className="pc-muted">The resident and provider did not message each other.</div>;

  const name = (from) => (from === 'resident' ? `Resident · ${meta.resident}` : `Provider · ${meta.provider}`);
  return (
    <div className="ct-box" aria-label={`Chat for ${meta.reference}`}>
      <div className="ct-head">
        <span><i className="bi bi-eye me-1"></i>Read only. Your viewing is recorded in the activity log.</span>
        <span>
          {meta.total} message{meta.total === 1 ? '' : 's'}
          {meta.total > messages.length ? ` (first ${messages.length} shown)` : ''}
          {meta.closedReason ? ' · chat closed' : ' · chat open'}
        </span>
      </div>
      {messages.map((m) => (
        <div key={m.id} className={`ct-msg ct-${m.from}`}>
          <div className="ct-meta">{name(m.from)} · {formatMessageDay(m.createdAt)} {formatMessageTime(m.createdAt)}</div>
          <MessagePhotos images={m.images} />
          {m.body && <div className="ct-body">{m.body}</div>}
        </div>
      ))}
    </div>
  );
};

export default ChatTranscript;
