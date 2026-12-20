import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api, { getErrorMessage } from '../../api/client';
import { useNotifications } from '../../hooks/useNotifications';
import { initials } from '../../utils/providers';
import { timeAgo } from '../../utils/notifications';
import { statusMeta } from '../../utils/bookings';
import './Messages.css';

/**
 * The user's conversations (one per booking with messages), newest first.
 * `side` is the side of the account whose chats to show (resident or provider);
 * `bookingPath(id)` is where a conversation opens: the booking page with the chat.
 */
const ConversationList = ({ side, bookingPath }) => {
  const navigate = useNavigate();
  const { unreadCount } = useNotifications();
  const [page, setPage] = useState(1);
  const [reloadKey, setReloadKey] = useState(0);
  const requestKey = `${page}:${reloadKey}:${side}`;
  const [result, setResult] = useState({ key: null, items: [], meta: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get('/conversations', { params: { page, as: side } })
      .then(({ data }) => { if (!cancelled) setResult({ key: requestKey, items: data.data, meta: data.meta, error: '' }); })
      .catch((err) => {
        if (!cancelled) setResult((current) => ({ ...current, key: requestKey, error: getErrorMessage(err, 'Could not load your messages.') }));
      });
    return () => { cancelled = true; };
  }, [page, side, requestKey]);

  // A new message also makes a notification: reload when the bell's unread count changes.
  const [seenUnread, setSeenUnread] = useState(unreadCount);
  if (seenUnread !== unreadCount) {
    setSeenUnread(unreadCount);
    setReloadKey((key) => key + 1);
  }

  const loading = result.key !== requestKey;
  const { items, meta } = result;
  const lastPage = meta?.lastPage ?? 1;

  return (
    <div className="cl-wrapper" style={{ opacity: loading && items.length ? 0.6 : 1 }}>
      {result.error && !loading ? (
        <p className="cl-empty" style={{ color: '#dc2626' }}>{result.error}</p>
      ) : loading && items.length === 0 ? (
        <p className="cl-empty">Loading messages…</p>
      ) : items.length === 0 ? (
        <div className="cl-empty">
          <i className="bi bi-chat-square-text"></i>
          No conversations yet. You can message about a booking from its details page.
        </div>
      ) : (
        items.map((item) => {
          const status = statusMeta(item.status);
          return (
            <button
              key={item.bookingId}
              type="button"
              className={`cl-item ${item.unreadCount ? 'has-unread' : ''}`}
              onClick={() => navigate(`${bookingPath(item.bookingId)}?chat=1`)}
            >
              <span className="cl-avatar" aria-hidden="true">{initials(item.otherParty.name)}</span>
              <span className="cl-body">
                <span className="cl-top">
                  <span className="cl-name">{item.otherParty.name}</span>
                  <span className="cl-time">{timeAgo(item.lastMessage?.createdAt)}</span>
                </span>
                <span className="cl-meta">
                  {item.service} · {item.reference} · <span style={{ color: status.color }}>{status.label}</span>
                </span>
                <span className="cl-preview">
                  <span className="cl-preview-text">
                    {item.lastMessage?.mine && 'You: '}{item.lastMessage?.photos > 0 && <i className="bi bi-image me-1" aria-hidden="true"></i>}{item.lastMessage?.body}
                  </span>
                  {item.unreadCount > 0 && <span className="cl-unread" aria-label={`${item.unreadCount} unread`}>{item.unreadCount}</span>}
                </span>
              </span>
            </button>
          );
        })
      )}

      {lastPage > 1 && (
        <div className="cl-pager">
          <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)}>
            <i className="bi bi-chevron-left"></i> Newer
          </button>
          <span>Page {page} of {lastPage}</span>
          <button type="button" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
            Older <i className="bi bi-chevron-right"></i>
          </button>
        </div>
      )}
    </div>
  );
};

export default ConversationList;
