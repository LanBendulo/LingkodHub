import { useEffect, useRef, useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { useNotifications } from '../../hooks/useNotifications';
import { formatMessageDay, formatMessageTime } from '../../utils/messages';
import MessagePhotos from './MessagePhotos';
import './Messages.css';

const POLL_MS = 5000;
const MAX_PHOTO_BYTES = 5 * 1024 * 1024;
const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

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
  const [photos, setPhotos] = useState([]); // [{ file, preview }] waiting to be sent
  const listRef = useRef(null);
  const inputRef = useRef(null);
  const fileRef = useRef(null);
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

  // Free the previews' memory when photos are removed, sent, or the chat closes.
  const photosRef = useRef(photos);
  useEffect(() => { photosRef.current = photos; }, [photos]);
  useEffect(() => () => photosRef.current.forEach((p) => URL.revokeObjectURL(p.preview)), []);

  const maxPhotos = meta?.maxPhotos ?? 3;
  const addPhotos = (files) => {
    setSendError('');
    const chosen = [...files];
    const bad = chosen.find((file) => !PHOTO_TYPES.includes(file.type));
    const big = chosen.find((file) => file.size > MAX_PHOTO_BYTES);
    if (bad) { setSendError('Photos must be images (JPG, PNG or WebP).'); return; }
    if (big) { setSendError('Each photo must be 5 MB or smaller.'); return; }
    const room = maxPhotos - photos.length;
    if (chosen.length > room) setSendError(`You can send up to ${maxPhotos} photos in one message.`);
    setPhotos((current) => [...current, ...chosen.slice(0, Math.max(0, room)).map((file) => ({ file, preview: URL.createObjectURL(file) }))]);
  };
  const removePhoto = (index) => {
    URL.revokeObjectURL(photos[index].preview);
    setPhotos((current) => current.filter((_, i) => i !== index));
    setSendError('');
  };

  const send = async () => {
    const body = draft.trim();
    if ((!body && photos.length === 0) || sending) return;
    setSending(true);
    setSendError('');
    try {
      let payload = { body };
      if (photos.length) {
        payload = new FormData();
        payload.append('body', body);
        photos.forEach((p) => payload.append('images[]', p.file));
      }
      const { data } = await api.post(path, payload);
      setThread((value) => ({ ...value, messages: [...value.messages, data.data] }));
      setDraft('');
      photos.forEach((p) => URL.revokeObjectURL(p.preview));
      setPhotos([]);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setSendError(errors ? Object.values(errors)[0][0] : getErrorMessage(err));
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
                  <div className={`bc-bubble ${message.images?.length ? 'has-photos' : ''}`}>
                    <MessagePhotos images={message.images} />
                    {message.body && <span className="bc-text">{message.body}</span>}
                    <span className="bc-time">{formatMessageTime(message.createdAt)}</span>
                  </div>
                </div>
                {message === lastMine && message.read && <div className="bc-seen">Seen</div>}
              </div>
            );
          })
        )}
      </div>

      {loaded && meta.canSend && photos.length > 0 && (
        <div className="bc-pending" aria-label="Photos to send">
          {photos.map((p, index) => (
            <div key={p.preview} className="bc-pending-photo">
              <img src={p.preview} alt={`Photo ${index + 1} to send`} />
              <button type="button" onClick={() => removePhoto(index)} disabled={sending} aria-label={`Remove photo ${index + 1}`}>
                <i className="bi bi-x"></i>
              </button>
            </div>
          ))}
        </div>
      )}
      {loaded && (meta.canSend ? (
        <div className="bc-composer">
          <input
            ref={fileRef}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            multiple
            hidden
            onChange={(e) => { addPhotos(e.target.files); e.target.value = ''; }}
          />
          <button
            type="button"
            className="bc-attach"
            onClick={() => fileRef.current?.click()}
            disabled={sending || photos.length >= maxPhotos}
            aria-label="Add photos"
            title={photos.length >= maxPhotos ? `Up to ${maxPhotos} photos per message` : 'Add photos'}
          >
            <i className="bi bi-image"></i>
          </button>
          <textarea
            ref={inputRef}
            className="bc-input"
            rows={2}
            maxLength={maxLength}
            value={draft}
            onChange={(e) => { setDraft(e.target.value); setSendError(''); }}
            onKeyDown={onKeyDown}
            placeholder={photos.length ? 'Add a caption (optional)…' : `Message ${meta.otherParty.name}…`}
            aria-label="Message"
            disabled={sending}
          />
          <button type="button" className="bc-send" onClick={send} disabled={sending || (!draft.trim() && photos.length === 0)} aria-label="Send message">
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
          <span>{sendError ? <span style={{ color: '#dc2626' }}>{sendError}</span> : `Enter to send · Shift+Enter for a new line · Up to ${maxPhotos} photos`}</span>
          {draft.length > maxLength - 200 && <span>{draft.length}/{maxLength}</span>}
        </div>
      )}
      {loaded && (
        <div className="bc-notice">
          <i className="bi bi-shield-check"></i> LingkodHub may read this chat, including photos, to settle a problem with the booking.
        </div>
      )}
    </div>
  );
};

export default BookingChat;
