import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { getErrorMessage } from '../../api/client';
import PublicLayout from '../../layouts/PublicLayout';
import './LoginPage.css';
import './PasswordReset.css';

// Step 1 of a password reset: the server emails a one-time link to /reset-password.
// The answer is the same whether or not the email has an account.
const ForgotPassword = () => {
  const [email, setEmail] = useState('');
  const [sentMessage, setSentMessage] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError('');
    try {
      const { data } = await api.post('/forgot-password', { email });
      setSentMessage(data.message);
    } catch (err) {
      setError(
        err.response?.status === 429
          ? 'Too many requests. Please wait a minute and try again.'
          : getErrorMessage(err, 'Could not send the link. Please try again.'),
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <PublicLayout>
      <section className="lgn">
        <div className="pl-container">
          <div className="lgn-card pw-card">
            <div className="lgn-main">
              {sentMessage ? (
                <div className="pw-done">
                  <span className="pw-icon pw-icon-ok"><i className="bi bi-envelope-check"></i></span>
                  <h1>Check your email</h1>
                  <p className="lgn-sub">{sentMessage}</p>
                  <ul className="pw-tips">
                    <li>Check the inbox of <strong>{email.trim()}</strong>.</li>
                    <li>Not in your inbox? Look in the spam or promotions folder.</li>
                    <li>Asked more than once? Use the link in the newest email.</li>
                  </ul>
                  <Link to="/login" className="pl-btn pl-btn-primary pl-btn-lg lgn-submit">
                    Back to log in
                  </Link>
                  <button
                    type="button"
                    className="pw-text-btn"
                    onClick={() => { setSentMessage(''); setError(''); }}
                  >
                    Use a different email
                  </button>
                </div>
              ) : (
                <>
                  <span className="pw-icon"><i className="bi bi-key"></i></span>
                  <h1>Forgot your password?</h1>
                  <p className="lgn-sub">
                    Enter the email you signed up with. We&apos;ll send you a link to choose a new password.
                  </p>

                  {error && (
                    <div className="lgn-error" role="alert">
                      <i className="bi bi-exclamation-circle-fill"></i>
                      <span>{error}</span>
                    </div>
                  )}

                  <form onSubmit={handleSubmit}>
                    <label className="lgn-label" htmlFor="pw-email">Email address</label>
                    <div className="lgn-field">
                      <i className="bi bi-envelope" aria-hidden="true"></i>
                      <input
                        id="pw-email"
                        type="email"
                        name="email"
                        placeholder="you@example.com"
                        autoComplete="email"
                        value={email}
                        onChange={(e) => { setEmail(e.target.value); setError(''); }}
                        required
                      />
                    </div>

                    <button type="submit" className="pl-btn pl-btn-primary pl-btn-lg lgn-submit" disabled={loading}>
                      {loading ? (
                        <><span className="spinner-border spinner-border-sm"></span> Sending...</>
                      ) : (
                        <>Send reset link <i className="bi bi-arrow-right"></i></>
                      )}
                    </button>
                  </form>

                  <p className="lgn-signup">
                    <Link to="/login"><i className="bi bi-arrow-left"></i> Back to log in</Link>
                  </p>
                </>
              )}
            </div>
          </div>
        </div>
      </section>
    </PublicLayout>
  );
};

export default ForgotPassword;
