import { useEffect, useRef, useState } from 'react';
import { useLocation } from 'react-router-dom';
import api, { getErrorMessage } from '../../api/client';
import { useAuth } from '../../hooks/useAuth';
import './Email.css';

/**
 * The email switch: important notifications (bookings, payments, applications...) also go by email.
 * Confirmation and password emails always go out. Shown on every kind of account's profile or settings page,
 * with id="email-settings" so the "Turn them off" link in emails lands on it.
 */
const EmailSettings = ({ className = '' }) => {
  const { user, updateUser } = useAuth();
  const [saving, setSaving] = useState(false);
  const [note, setNote] = useState({ text: '', bad: false });
  const { hash } = useLocation();
  const ref = useRef(null);

  // Opened from an email's "Turn them off" link (#email-settings): the page loads its data first, so scroll here once shown.
  useEffect(() => {
    if (hash === '#email-settings') ref.current?.scrollIntoView({ block: 'center' });
  }, [hash]);

  if (!user) return null;

  const on = user.emailNotifications !== false;

  const toggle = async () => {
    setSaving(true);
    setNote({ text: '', bad: false });
    try {
      const { data } = await api.put('/account/email-notifications', { enabled: !on });
      updateUser(data.user);
      setNote({ text: data.message, bad: false });
    } catch (err) {
      setNote({ text: getErrorMessage(err, "Couldn't save. Please try again."), bad: true });
    } finally {
      setSaving(false);
    }
  };

  return (
    <section id="email-settings" ref={ref} className={`em-settings ${className}`.trim()} aria-labelledby="em-settings-title">
      <div className="em-settings-head">
        <h2 id="em-settings-title"><i className="bi bi-envelope" aria-hidden="true"></i> Email notifications</h2>
        <span className={`em-status ${user.emailVerified ? 'is-ok' : 'is-wait'}`}>
          <i className={`bi ${user.emailVerified ? 'bi-patch-check-fill' : 'bi-hourglass-split'}`} aria-hidden="true"></i>
          {user.emailVerified ? 'Email confirmed' : 'Not confirmed yet'}
        </span>
      </div>
      <div className="em-switch-row">
        <div>
          <label htmlFor="em-switch" className="em-switch-label">Email me about bookings and payments</label>
          <p className="em-switch-hint">
            New requests, accepted or cancelled jobs, reminders, payments and refunds, sent to {user.email}.
            Chat messages and reviews stay here in LingkodHub. Confirmation and password emails always go out.
          </p>
        </div>
        <button
          id="em-switch"
          type="button"
          role="switch"
          aria-checked={on}
          className={`em-switch ${on ? 'is-on' : ''}`}
          onClick={toggle}
          disabled={saving}
        >
          <span className="em-switch-knob" aria-hidden="true"></span>
          <span className="visually-hidden">{on ? 'On' : 'Off'}</span>
        </button>
      </div>
      {!user.emailVerified && (
        <p className="em-switch-hint em-wait">Emails start once you confirm your address (see the yellow bar at the top).</p>
      )}
      {note.text && <p className={`em-note ${note.bad ? 'is-bad' : ''}`} role="status">{note.text}</p>}
    </section>
  );
};

export default EmailSettings;
