import { useEffect, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import './PublicLayout.css';

const NAV = [
  { to: '/#how', label: 'How it works' },
  { to: '/#services', label: 'Services' },
  { to: '/register/provider', label: 'For providers' },
];

export const Brand = ({ light = false }) => (
  <Link to="/" className={`pl-brand ${light ? 'pl-brand-light' : ''}`} aria-label="LingkodHub home">
    <span className="pl-brand-mark" aria-hidden="true">
      <i className="bi bi-house-gear-fill"></i>
    </span>
    LingkodHub
  </Link>
);

/** Frame for the pages people see before logging in: landing, login, sign-up, forgot password. */
const PublicLayout = ({ children }) => {
  const location = useLocation();
  const [scrolled, setScrolled] = useState(false);
  // The menu stays open only on the page where it was opened (it closes when a link is followed).
  const here = location.pathname + location.hash;
  const [menuOpenAt, setMenuOpenAt] = useState(null);
  const menuOpen = menuOpenAt === here;

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  useEffect(() => {
    if (!menuOpen) return undefined;
    const onKey = (e) => { if (e.key === 'Escape') setMenuOpenAt(null); };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [menuOpen]);

  return (
    <div className="pl-root">
      <header className={`pl-header ${scrolled || menuOpen ? 'pl-header-solid' : ''}`}>
        <div className="pl-container pl-header-row">
          <Brand />

          <nav className="pl-nav" aria-label="Main">
            {NAV.map((item) => (
              <Link key={item.to} to={item.to} className="pl-nav-link">{item.label}</Link>
            ))}
          </nav>

          <div className="pl-actions">
            <Link to="/login" className={`pl-login ${location.pathname === '/login' ? 'is-current' : ''}`}>Log in</Link>
            <Link to="/register/resident" className="pl-btn pl-btn-primary pl-btn-sm">Sign up</Link>
          </div>

          <button
            type="button"
            className="pl-menu-button"
            aria-expanded={menuOpen}
            aria-controls="pl-mobile-menu"
            aria-label={menuOpen ? 'Close menu' : 'Open menu'}
            onClick={() => setMenuOpenAt(menuOpen ? null : here)}
          >
            <i className={`bi ${menuOpen ? 'bi-x-lg' : 'bi-list'}`}></i>
          </button>
        </div>

        {menuOpen && (
          <nav id="pl-mobile-menu" className="pl-mobile-menu" aria-label="Main">
            <div className="pl-container">
              {NAV.map((item) => (
                <Link key={item.to} to={item.to} className="pl-mobile-link">{item.label}</Link>
              ))}
              <div className="pl-mobile-actions">
                <Link to="/login" className="pl-btn pl-btn-ghost">Log in</Link>
                <Link to="/register/resident" className="pl-btn pl-btn-primary">Sign up</Link>
              </div>
            </div>
          </nav>
        )}
      </header>

      <main className="pl-main">{children}</main>

      <footer className="pl-footer">
        <div className="pl-container">
          <div className="pl-footer-grid">
            <div className="pl-footer-about">
              <Brand light />
              <p>
                Home services in Davao City. Residents book local providers whose ID
                has been checked and approved by our admins.
              </p>
            </div>
            <div>
              <h2 className="pl-footer-title">Residents</h2>
              <Link to="/register/resident">Create an account</Link>
              <Link to="/#how">How booking works</Link>
              <Link to="/login">Log in</Link>
            </div>
            <div>
              <h2 className="pl-footer-title">Providers</h2>
              <Link to="/register/provider">Become a provider</Link>
              <Link to="/login">Provider log in</Link>
            </div>
            <div>
              <h2 className="pl-footer-title">LingkodHub</h2>
              <Link to="/#services">Services</Link>
              <span className="pl-footer-text"><i className="bi bi-geo-alt"></i> Davao City, Philippines</span>
            </div>
          </div>
          <div className="pl-footer-bottom">
            © {new Date().getFullYear()} LingkodHub · Home services in Davao City
          </div>
        </div>
      </footer>
    </div>
  );
};

export default PublicLayout;
