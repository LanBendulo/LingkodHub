import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import api, { getErrorMessage } from '../../api/client';
import { useAuth } from '../../hooks/useAuth';
import PublicLayout from '../../layouts/PublicLayout';
import { homeOf, lastSide } from '../../utils/sides';
import './LoginPage.css';
import './PasswordReset.css';

/**
 * Opened from the "confirm your email" link (?id&hash&expires&signature). Works signed in or not: the signed values
 * prove the link came from the email (EmailVerificationController on the API).
 */
const VerifyEmail = () => {
  const [params] = useSearchParams();
  const { user, refreshUser } = useAuth();
  const [state, setState] = useState({ status: 'checking', message: '' });
  const sent = useRef(false); // StrictMode runs effects twice in development: confirm once

  const id = params.get('id');
  const hash = params.get('hash');
  const expires = params.get('expires');
  const signature = params.get('signature');
  const complete = Boolean(id && hash && expires && signature);

  useEffect(() => {
    if (!complete || sent.current) return;
    sent.current = true;
    // The query must stay in this order: the API checks the signature over it.
    const url = `/email/verify/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`
      + `?expires=${encodeURIComponent(expires)}&signature=${encodeURIComponent(signature)}`;
    api.post(url)
      .then(({ data }) => {
        setState({ status: 'done', message: data.message });
        refreshUser();
      })
      .catch((err) => setState({
        status: 'failed',
        message: err.response?.status === 429
          ? 'Too many tries. Please wait a minute and open the link again.'
          : getErrorMessage(err, "We couldn't confirm your email. Please try the link again."),
      }));
  }, [complete, id, hash, expires, signature, refreshUser]);

  const home = user ? homeOf(lastSide(user)) : '/login';
  const homeLabel = user ? 'Continue to LingkodHub' : 'Log in';

  let icon = 'bi-envelope-check';
  let iconClass = 'pw-icon';
  let title = 'Confirming your email…';
  let text = 'This takes a moment.';
  if (!complete) {
    [icon, iconClass, title, text] = ['bi-link-45deg', 'pw-icon pw-icon-warn', 'This link is incomplete',
      'Open the link from your email again. If it still does not work, sign in and press "Resend link" at the top of the page.'];
  } else if (state.status === 'done') {
    [icon, iconClass, title, text] = ['bi-check-lg', 'pw-icon pw-icon-ok', 'Email confirmed',
      `${state.message} You can now book services, send messages and apply as a provider.`];
  } else if (state.status === 'failed') {
    [icon, iconClass, title, text] = ['bi-exclamation-lg', 'pw-icon pw-icon-warn', "This link didn't work", state.message];
  }

  return (
    <PublicLayout>
      <section className="lgn">
        <div className="pl-container">
          <div className="lgn-card pw-card">
            <div className="lgn-main pw-done" aria-live="polite">
              <span className={iconClass}><i className={`bi ${icon}`} aria-hidden="true"></i></span>
              <h1>{title}</h1>
              <p className="lgn-sub">{text}</p>
              {state.status !== 'checking' || !complete ? (
                <Link to={home} className="pl-btn pl-btn-primary pl-btn-lg lgn-submit">{homeLabel}</Link>
              ) : (
                <span className="spinner-border text-primary" role="status" aria-label="Confirming"></span>
              )}
            </div>
          </div>
        </div>
      </section>
    </PublicLayout>
  );
};

export default VerifyEmail;
