import { useEffect, useRef, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { useNotifications } from '../../hooks/useNotifications';
import { formatMessageDay, formatMessageTime } from '../../utils/messages';
import './Messages.css';

const POLL_MS = 5000;

/**
 * Chat with the other person in a booking (resident <-> provider).
 * Checks for new messages every 5 seconds while the tab is visible.
 * `autoFocus` scrolls the chat into view and focuses the message box (used for ?chat=1 links).
 * `cardClassName`/`titleClassName` match the card style of the page it is on.
 */
const BookingChat = ({ bookingId, autoFocus = false, cardClassName = 'section-card', titleClassName = 'section-title' }) => {
  const { refresh: refreshNotifications } = useNotifications();
  const path = `/bookings/${bookingId}/messages`;
  const [thread, setThread] = useState({ path: null, messages: [], meta: null, error: '' });
  const [tick, setTick] = useState(0);
  const [draft, setDraft] = useState('');
  const [sending, setSending] = useState(false);
  const [sendError, setSendError] = useState('');
  const listRef = useRef(null);
  const inputRef = useRef(null);
  const sectionRef = useRef(null);

  // Load the thread (again on every tick). Opening it marks the other person's messages as read.
  useEffect(() => {
    let cancelled = false;
    api.get(path)
      .then(({ data }) => {
        if (cancelled) return;
        setThread({ path, messages: data.data, meta: data.meta, error: '' });
        if (data.meta.markedRead > 0) refreshNotifications();
      })
      .catch((err) => {
        if (!cancelled) setThread((current) => ({ ...current, path, error: getErrorMessage(err, 'Could not load messages.') }));
      });
    return () => { cancelled = true; };
  }, [path, tick, refreshNotifications]);

  useEffect(() => {
    const timer = setInterval(() => {
      if (document.visibilityState === 'visible') setTick((value) => value + 1);
    }, POLL_MS);
    return () => clearInterval(timer);
  }, []);

  const current = thread.path === path ? thread : { messages: [], meta: null, error: '' };
  const { messages, meta } = current;
  const loaded = meta !== null;

  // Keep the newest message in view.
  useEffect(() => {
    if (listRef.current) listRef.current.scrollTop = listRef.current.scrollHeight;
  }, [messages.length]);

  useEffect(() => {
    if (!autoFocus || !loaded) return;
    sectionRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    inputRef.current?.focus({ preventScroll: true });
  }, [autoFocus, loaded]);

  const send = async () => {
    const body = draft.trim();
    if (!body || sending) return;
    setSending(true);
    setSendError('');
    try {
      const { data } = await api.post(path, { body });
      setThread((value) => ({ ...value, messages: [...value.messages, data.data] }));
      setDraft('');
    } catch (err) {
      setSendError(getErrorMessage(err));
      if (err.response?.status === 409) setTick((value) => value + 1); // the conversation closed: reload to show why
    } finally {
      setSending(false);
      inputRef.current?.focus();
    }
  };

  const onKeyDown = (event) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
      event.preventDefault();
      send();
    }
  };

  const maxLength = meta?.maxLength ?? 1000;
  const lastMine = [...messages].reverse().find((message) => message.mine);

  return (
    <div className={`${cardClassName} bc-card`} ref={sectionRef} id="messages">
      <h3 className={titleClassName}>
        <i className="bi bi-chat-dots"></i>
        {meta ? `Messages with ${meta.otherParty.name}` : 'Messages'}
      </h3>

      <div className="bc-list" ref={listRef} aria-live="polite">
        {current.error && !loaded ? (
          <p className="bc-empty" style={{ color: '#dc2626' }}>{current.error}</p>
        ) : !loaded ? (
          <p className="bc-empty">Loading messages…</p>
        ) : messages.length === 0 ? (
          <p className="bc-empty">
            <i className="bi bi-chat-square-text"></i>
            {meta.canSend
              ? `No messages yet. Ask ${meta.otherParty.name} anything about this booking.`
              : 'No messages were sent for this booking.'}
          </p>
        ) : (
          messages.map((message, index) => {
            const day = formatMessageDay(message.createdAt);
            const showDay = index === 0 || formatMessageDay(messages[index - 1].createdAt) !== day;
            return (
              <div key={message.id}>
                {showDay && <div className="bc-day">{day}</div>}
                <div className={`bc-row ${message.mine ? 'is-mine' : ''}`}>
                  <div className="bc-bubble">
                    <span className="bc-text">{message.body}</span>
                    <span className="bc-time">{formatMessageTime(message.createdAt)}</span>
                  </div>
                </div>
                {message === lastMine && message.read && <div className="bc-seen">Seen</div>}
              </div>
            );
          })
        )}
      </div>

      {loaded && (meta.canSend ? (
        <div className="bc-composer">
          <textarea
            ref={inputRef}
            className="bc-input"
            rows={2}
            maxLength={maxLength}
            value={draft}
            onChange={(e) => { setDraft(e.target.value); setSendError(''); }}
            onKeyDown={onKeyDown}
            placeholder={`Message ${meta.otherParty.name}…`}
            aria-label="Message"
            disabled={sending}
          />
          <button type="button" className="bc-send" onClick={send} disabled={sending || !draft.trim()} aria-label="Send message">
            <i className="bi bi-send-fill"></i>
          </button>
        </div>
      ) : (
        <div className="bc-closed">
          <i className="bi bi-lock"></i>
          {meta.closedReason}
        </div>
      ))}
      {loaded && meta.canSend && (
        <div className="bc-hint">
          <span>{sendError ? <span style={{ color: '#dc2626' }}>{sendError}</span> : 'Enter to send · Shift+Enter for a new line'}</span>
          {draft.length > maxLength - 200 && <span>{draft.length}/{maxLength}</span>}
        </div>
      )}
    </div>
  );
};

export default BookingChat;
