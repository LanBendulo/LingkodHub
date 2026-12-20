import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { useAuth } from '../../hooks/useAuth';
import './Email.css';

/** What waits for the confirmation, per kind of account. */
const BLOCKED = {
  resident: "Until then you can look around, but you can't book services, send messages or apply as a provider.",
  provider: 'An admin can approve your business only after you confirm it.',
  admin: 'Please confirm it, so LingkodHub can reach you.',
};

/**
 * The yellow bar at the top of every signed-in page until the email is confirmed (soft block: the API refuses
 * booking, messaging and provider applications until then). "Resend link" sends a new email; "I've confirmed it"
 * reloads the account after the link was opened somewhere else (another browser or the phone).
 */
const EmailBanner = () => {
  const { user, refreshUser } = useAuth();
  const [busy, setBusy] = useState('');
  const [note, setNote] = useState({ text: '', bad: false });

  if (!user || user.emailVerified !== false) return null;

  const resend = async () => {
    setBusy('resend');
    setNote({ text: '', bad: false });
    try {
      const { data } = await api.post('/email/verification-notification');
      setNote({ text: data.message, bad: false });
      if (data.user) refreshUser();
    } catch (err) {
      setNote({
        text: err.response?.status === 429
          ? 'You asked for a few links already. Please wait 5 minutes and check your spam folder.'
          : getErrorMessage(err, "We couldn't send the email. Please try again later."),
        bad: true,
      });
    } finally {
      setBusy('');
    }
  };

  const recheck = async () => {
    setBusy('check');
    await refreshUser();
    setBusy('');
    setNote({ text: "Not confirmed yet. Open the link in the email from LingkodHub, then try again.", bad: true });
  };

  return (
    <div className="em-banner" role="status">
      <i className="bi bi-envelope-exclamation em-banner-icon" aria-hidden="true"></i>
      <div className="em-banner-text">
        <strong>Please confirm your email.</strong>{' '}
        We sent a link to <span className="em-banner-email">{user.email}</span>.{' '}
        {BLOCKED[user.role] ?? BLOCKED.resident}
        {note.text && <span className={`em-banner-note ${note.bad ? 'is-bad' : ''}`}>{note.text}</span>}
      </div>
      <div className="em-banner-actions">
        <button type="button" className="em-btn em-btn-solid" onClick={resend} disabled={!!busy}>
          {busy === 'resend' ? 'Sending…' : 'Resend link'}
        </button>
        <button type="button" className="em-btn" onClick={recheck} disabled={!!busy}>
          {busy === 'check' ? 'Checking…' : "I've confirmed it"}
        </button>
      </div>
    </div>
  );
};

export default EmailBanner;
