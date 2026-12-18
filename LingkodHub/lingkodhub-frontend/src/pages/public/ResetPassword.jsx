import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import api, { getErrorMessage } from '../../api/client';
import PublicLayout from '../../layouts/PublicLayout';
import './LoginPage.css';
import './PasswordReset.css';

const MIN_LENGTH = 8;

// Step 2 of a password reset: opened from the emailed link (?token=...&email=...).
const ResetPassword = () => {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const token = params.get('token') || '';
  const email = params.get('email') || '';

  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [linkBroken, setLinkBroken] = useState(false);

  const tooShort = password.length > 0 && password.length < MIN_LENGTH;
  const mismatch = confirm.length > 0 && confirm !== password;

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (password.length < MIN_LENGTH) {
      setError(`Your new password needs at least ${MIN_LENGTH} characters.`);
      return;
    }
    if (password !== confirm) {
      setError('The two passwords do not match.');
      return;
    }

    setLoading(true);
    setError('');
    try {
      const { data } = await api.post('/reset-password', {
        token,
        email,
        password,
        password_confirmation: confirm,
      });
      navigate('/login', { replace: true, state: { notice: data.message, email } });
    } catch (err) {
      setError(
        err.response?.status === 429
          ? 'Too many tries. Please wait a minute and try again.'
          : getErrorMessage(err, 'Could not change the password. Please try again.'),
      );
      setLinkBroken(Boolean(err.response?.data?.errors?.token));
    } finally {
      setLoading(false);
    }
  };

  if (!token || !email) {
    return (
      <PublicLayout>
        <section className="lgn">
          <div className="pl-container">
            <div className="lgn-card pw-card">
              <div className="lgn-main pw-done">
                <span className="pw-icon pw-icon-warn"><i className="bi bi-link-45deg"></i></span>
                <h1>This link is incomplete</h1>
                <p className="lgn-sub">
                  Open the link from your email again. If it still does not work, ask for a new one.
                </p>
                <Link to="/forgot-password" className="pl-btn pl-btn-primary pl-btn-lg lgn-submit">
                  Get a new reset link
                </Link>
              </div>
            </div>
          </div>
        </section>
      </PublicLayout>
    );
  }

  return (
    <PublicLayout>
      <section className="lgn">
        <div className="pl-container">
          <div className="lgn-card pw-card">
            <div className="lgn-main">
              <span className="pw-icon"><i className="bi bi-shield-lock"></i></span>
              <h1>Choose a new password</h1>
              <p className="lgn-sub">
                For <strong className="pw-email">{email}</strong>. You will be logged out on your other devices.
              </p>

              {error && (
                <div className="lgn-error" role="alert">
                  <i className="bi bi-exclamation-circle-fill"></i>
                  <span>
                    {error}
                    {linkBroken && (
                      <> <Link to="/forgot-password" className="pw-error-link">Get a new link</Link></>
                    )}
                  </span>
                </div>
              )}

              <form onSubmit={handleSubmit} noValidate>
                {/* Lets password managers save the new password under the right account. */}
                <input type="email" name="username" value={email} autoComplete="username" readOnly hidden />

                <label className="lgn-label" htmlFor="pw-new">New password</label>
                <div className={`lgn-field ${tooShort ? 'pw-field-bad' : ''}`}>
                  <i className="bi bi-lock" aria-hidden="true"></i>
                  <input
                    id="pw-new"
                    type={showPassword ? 'text' : 'password'}
                    name="password"
                    placeholder={`At least ${MIN_LENGTH} characters`}
                    autoComplete="new-password"
                    value={password}
                    onChange={(e) => { setPassword(e.target.value); setError(''); }}
                    aria-describedby="pw-new-hint"
                    required
                  />
                  <button
                    type="button"
                    className="lgn-eye"
                    onClick={() => setShowPassword((shown) => !shown)}
                    aria-label={showPassword ? 'Hide passwords' : 'Show passwords'}
                    aria-pressed={showPassword}
                  >
                    <i className={`bi ${showPassword ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                  </button>
                </div>
                <p id="pw-new-hint" className={`pw-hint ${tooShort ? 'is-bad' : ''}`}>
                  {tooShort
                    ? `${MIN_LENGTH - password.length} more character${MIN_LENGTH - password.length === 1 ? '' : 's'} needed.`
                    : `Use at least ${MIN_LENGTH} characters.`}
                </p>

                <label className="lgn-label" htmlFor="pw-confirm">Type it again</label>
                <div className={`lgn-field ${mismatch ? 'pw-field-bad' : ''}`}>
                  <i className="bi bi-lock" aria-hidden="true"></i>
                  <input
                    id="pw-confirm"
                    type={showPassword ? 'text' : 'password'}
                    name="password_confirmation"
                    placeholder="Same password"
                    autoComplete="new-password"
                    value={confirm}
                    onChange={(e) => { setConfirm(e.target.value); setError(''); }}
                    aria-describedby="pw-confirm-hint"
                    required
                  />
                </div>
                <p id="pw-confirm-hint" className={`pw-hint ${mismatch ? 'is-bad' : ''}`}>
                  {mismatch ? 'The passwords do not match yet.' : ' '}
                </p>

                <button type="submit" className="pl-btn pl-btn-primary pl-btn-lg lgn-submit" disabled={loading}>
                  {loading ? (
                    <><span className="spinner-border spinner-border-sm"></span> Saving...</>
                  ) : (
                    <>Save new password <i className="bi bi-arrow-right"></i></>
                  )}
                </button>
              </form>

              <p className="lgn-signup">
                <Link to="/login"><i className="bi bi-arrow-left"></i> Back to log in</Link>
              </p>
            </div>
          </div>
        </div>
      </section>
    </PublicLayout>
  );
};

export default ResetPassword;
