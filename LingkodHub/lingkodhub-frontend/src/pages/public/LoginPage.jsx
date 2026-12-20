import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';
import { getErrorMessage } from '../../api/client';
import { hasSide, homeOf, lastSide, sideOfPath } from '../../utils/sides';
import PublicLayout from '../../layouts/PublicLayout';
import './LoginPage.css';

// Seeded demo accounts (password demo123), for trying each role quickly.
const DEMO_ACCOUNTS = [
  { label: 'Resident', icon: 'bi-person', email: 'resident@demo.com' },
  { label: 'Provider', icon: 'bi-briefcase', email: 'provider@demo.com' },
  { label: 'Admin', icon: 'bi-shield-lock', email: 'admin@demo.com' },
];

const ROLES = [
  { icon: 'bi-house-heart', title: 'Residents', text: 'Track bookings, chat with providers and confirm finished jobs.' },
  { icon: 'bi-tools', title: 'Providers', text: 'Answer requests, run today\'s jobs and follow your earnings.' },
  { icon: 'bi-shield-check', title: 'Admins', text: 'Review new providers, payments, reports and disputes.' },
];

const LoginPage = () => {
  const { login } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  // After a password reset, ResetPassword sends a notice and the email along. An expired login comes back here
  // with ?session=expired&next=<the page it was on>.
  const query = new URLSearchParams(location.search);
  const expired = query.get('session') === 'expired';
  const notice = location.state?.notice ?? (expired ? 'Your session ended. Please sign in again.' : null);
  const [formData, setFormData] = useState({ email: location.state?.email || '', password: '' });
  const [showPassword, setShowPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const handleChange = (e) => {
    setFormData({ ...formData, [e.target.name]: e.target.value });
    setError('');
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError('');

    try {
      const user = await login(formData.email, formData.password);
      // Go back to the page that asked for a login, if it belongs to a side of this account;
      // otherwise to the side used last on this device (or the one they signed up as).
      const from = location.state?.from?.pathname ?? (expired ? query.get('next') : null);
      const fromSide = sideOfPath(from);
      const target = fromSide && hasSide(user, fromSide) ? from : homeOf(lastSide(user));
      navigate(target, { replace: true });
    } catch (err) {
      setError(getErrorMessage(err, 'Invalid credentials. Please try again.'));
    } finally {
      setLoading(false);
    }
  };

  return (
    <PublicLayout>
      <section className="lgn">
        <div className="pl-container">
          <div className="lgn-card">
            <aside className="lgn-side">
              <span className="lgn-kicker">Welcome back</span>
              <h2>Everything about your bookings, in one place.</h2>
              <ul>
                {ROLES.map((role) => (
                  <li key={role.title}>
                    <span className="lgn-side-icon"><i className={`bi ${role.icon}`}></i></span>
                    <span>
                      <strong>{role.title}</strong>
                      {role.text}
                    </span>
                  </li>
                ))}
              </ul>
              <p className="lgn-side-foot">
                <i className="bi bi-geo-alt-fill"></i> Home services in Davao City
              </p>
            </aside>

            <div className="lgn-main">
              <h1>Log in</h1>
              <p className="lgn-sub">Use the email and password you signed up with.</p>

              {notice && !error && (
                <div className="lgn-notice" role="status">
                  <i className="bi bi-check-circle-fill"></i>
                  <span>{notice}</span>
                </div>
              )}

              {error && (
                <div className="lgn-error" role="alert">
                  <i className="bi bi-exclamation-circle-fill"></i>
                  <span>{error}</span>
                </div>
              )}

              <form onSubmit={handleSubmit}>
                <label className="lgn-label" htmlFor="lgn-email">Email address</label>
                <div className="lgn-field">
                  <i className="bi bi-envelope" aria-hidden="true"></i>
                  <input
                    id="lgn-email"
                    type="email"
                    name="email"
                    placeholder="you@example.com"
                    autoComplete="email"
                    value={formData.email}
                    onChange={handleChange}
                    required
                  />
                </div>

                <div className="lgn-label-row">
                  <label className="lgn-label" htmlFor="lgn-password">Password</label>
                  <Link to="/forgot-password" className="lgn-link-small">Forgot password?</Link>
                </div>
                <div className="lgn-field">
                  <i className="bi bi-lock" aria-hidden="true"></i>
                  <input
                    id="lgn-password"
                    type={showPassword ? 'text' : 'password'}
                    name="password"
                    placeholder="Your password"
                    autoComplete="current-password"
                    value={formData.password}
                    onChange={handleChange}
                    required
                  />
                  <button
                    type="button"
                    className="lgn-eye"
                    onClick={() => setShowPassword((shown) => !shown)}
                    aria-label={showPassword ? 'Hide password' : 'Show password'}
                    aria-pressed={showPassword}
                  >
                    <i className={`bi ${showPassword ? 'bi-eye-slash' : 'bi-eye'}`}></i>
                  </button>
                </div>

                <button type="submit" className="pl-btn pl-btn-primary pl-btn-lg lgn-submit" disabled={loading}>
                  {loading ? (
                    <><span className="spinner-border spinner-border-sm"></span> Logging in...</>
                  ) : (
                    <>Log in <i className="bi bi-arrow-right"></i></>
                  )}
                </button>
              </form>

              <p className="lgn-signup">
                New to LingkodHub? <Link to="/register/resident">Create a resident account</Link>
                {' '}or <Link to="/register/provider">apply as a provider</Link>.
              </p>

              <div className="lgn-demo">
                <div className="lgn-demo-head">
                  <span>Demo accounts</span>
                  <small>Fills in the form · password demo123</small>
                </div>
                <div className="lgn-demo-buttons">
                  {DEMO_ACCOUNTS.map((account) => (
                    <button
                      key={account.email}
                      type="button"
                      className={formData.email === account.email ? 'is-active' : ''}
                      onClick={() => { setFormData({ email: account.email, password: 'demo123' }); setError(''); }}
                    >
                      <i className={`bi ${account.icon}`}></i> {account.label}
                    </button>
                  ))}
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </PublicLayout>
  );
};

export default LoginPage;
