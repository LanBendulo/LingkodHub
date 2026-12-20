import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useState } from 'react';
import { useAuth } from '../hooks/useAuth';
import NotificationBell from '../components/notifications/NotificationBell';
import SignOutButton from '../components/common/SignOutButton';
import Logo from '../components/common/Logo';
import { dropdownMenuProps, useDropdown } from '../hooks/useDropdown';
import { useSignOut } from '../hooks/useSignOut';
import { useResidentOverview } from '../hooks/useResidentOverview';
import { useSideSwitch } from '../hooks/useSideSwitch';
import { hasSide } from '../utils/sides';
import './MarketplaceLayout.css';

const MarketplaceLayout = ({ children, showSearch = true, searchPlaceholder = "Search services, providers..." }) => {
  const { user } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const [searchQuery, setSearchQuery] = useState('');
  const { open: menuOpen, ref: menuRef, toggle: toggleMenu, close: closeMenu } = useDropdown();
  const [signOut, signingOut] = useSignOut();
  const overview = useResidentOverview();
  const todo = overview?.needsAction.length ?? 0;
  // A business on the same account: switch to it, or (without one) offer to start one.
  const sideSwitch = useSideSwitch('resident');
  const canStartBusiness = !hasSide(user, 'provider');

  const handleSearch = (e) => {
    e.preventDefault();
    if (searchQuery.trim()) {
      navigate(`/resident/find-services?q=${encodeURIComponent(searchQuery)}`);
    }
  };

  const navItems = [
    { path: '/resident/dashboard', label: 'Home', icon: 'bi-house-door' },
    { path: '/resident/find-services', label: 'Explore Services', icon: 'bi-search' },
    // The badge counts bookings waiting on the resident (confirm, answer a price or a new time, pay).
    { path: '/resident/bookings', label: 'My Bookings', icon: 'bi-calendar-check', badge: todo, badgeLabel: `${todo} need${todo === 1 ? 's' : ''} your action` },
  ];

  // Phones hide the header links, so a bottom tab bar takes their place.
  const tabItems = [
    { path: '/resident/dashboard', label: 'Home', icon: 'bi-house-door' },
    { path: '/resident/find-services', label: 'Explore', icon: 'bi-search', noFill: true, also: ['/resident/providers', '/resident/provider/', '/resident/book-service'] },
    { path: '/resident/bookings', label: 'Bookings', icon: 'bi-calendar-check', badge: todo, badgeLabel: navItems[2].badgeLabel },
    { path: '/resident/messages', label: 'Messages', icon: 'bi-chat-dots' },
    { path: '/resident/profile', label: 'Profile', icon: 'bi-person' },
  ];
  const isTabActive = (item) => location.pathname === item.path
    || (item.path !== '/resident/dashboard' && location.pathname.startsWith(`${item.path}/`))
    || (item.also ?? []).some((p) => location.pathname.startsWith(p));

  return (
    <div className="marketplace-layout">
      {/* Top Navigation */}
      <header className="marketplace-header">
        <div className="marketplace-container">
          <div className="header-left">
            <Logo to="/resident/dashboard" tone="light" size={36} className="marketplace-logo" />

            <nav className="marketplace-nav">
              {navItems.map((item) => (
                <Link
                  key={item.path}
                  to={item.path}
                  className={`nav-link ${location.pathname === item.path ? 'active' : ''}`}
                >
                  <i className={item.icon}></i>
                  <span>{item.label}</span>
                  {item.badge > 0 && <span className="nav-badge" title={item.badgeLabel} aria-label={item.badgeLabel}>{item.badge}</span>}
                </Link>
              ))}
            </nav>
          </div>

          {showSearch && (
            <form onSubmit={handleSearch} className="header-search-form">
              <div className="header-search">
                <i className="bi bi-search"></i>
                <input
                  type="text"
                  placeholder={searchPlaceholder}
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                />
              </div>
            </form>
          )}

          <div className="header-right">
            <NotificationBell buttonClassName="btn-icon" viewAllPath="/resident/notifications" />

            <div className="dropdown" ref={menuRef}>
              <button type="button" className="user-menu-btn" onClick={toggleMenu} aria-haspopup="true" aria-expanded={menuOpen}>
                <span className="mp-avatar-wrap">
                  <img src={user?.avatar} alt={user?.name} />
                  {sideSwitch?.dot && <span className="mp-switch-dot" aria-hidden="true"></span>}
                </span>
                <span className="user-menu-name">{user?.name}</span>
                <i className="bi bi-chevron-down"></i>
              </button>
              <ul {...dropdownMenuProps(menuOpen)} onClick={closeMenu}>
                <li className="dropdown-header">
                  <div className="dropdown-user-info">
                    <div className="dropdown-user-name">{user?.name}</div>
                    <div className="dropdown-user-email">{user?.email}</div>
                  </div>
                </li>
                {sideSwitch && (
                  <li>
                    <Link to={sideSwitch.to} className="dropdown-item mp-switch-item">
                      <i className={`bi ${sideSwitch.icon}`}></i>
                      {sideSwitch.label}
                      {sideSwitch.dot && <span className="mp-switch-dot" aria-label={sideSwitch.dotLabel}></span>}
                    </Link>
                  </li>
                )}
                {canStartBusiness && (
                  <li>
                    <Link to="/resident/become-provider" className="dropdown-item mp-switch-item">
                      <i className="bi bi-shop"></i>
                      Offer your services
                    </Link>
                  </li>
                )}
                <li><hr className="dropdown-divider" /></li>
                <li>
                  <Link to="/resident/profile" className="dropdown-item">
                    <i className="bi bi-person"></i>
                    My Profile
                  </Link>
                </li>
                <li>
                  <Link to="/resident/bookings" className="dropdown-item">
                    <i className="bi bi-calendar-check"></i>
                    My Bookings
                  </Link>
                </li>
                <li>
                  <Link to="/resident/messages" className="dropdown-item">
                    <i className="bi bi-chat-dots"></i>
                    Messages
                  </Link>
                </li>
                <li>
                  <Link to="/resident/reviews" className="dropdown-item">
                    <i className="bi bi-star"></i>
                    My Reviews
                  </Link>
                </li>
                <li>
                  <Link to="/resident/notifications" className="dropdown-item">
                    <i className="bi bi-bell"></i>
                    Notifications
                  </Link>
                </li>
                <li><hr className="dropdown-divider" /></li>
                <li>
                  <button type="button" onClick={signOut} className="dropdown-item text-danger" disabled={signingOut}>
                    <i className="bi bi-box-arrow-right"></i>
                    {signingOut ? 'Signing out…' : 'Sign out'}
                  </button>
                </li>
              </ul>
            </div>

            <SignOutButton variant="header" />
          </div>
        </div>
      </header>

      {/* Main Content */}
      <main className="marketplace-content">
        {children}
      </main>

      {/* Footer */}
      <footer className="marketplace-footer">
        <div className="marketplace-container">
          <div className="footer-content">
            <div className="footer-brand">
              <div className="footer-logo">
                <Logo size={34} />
              </div>
              <p>Home services in Davao City from providers whose ID has been checked and approved by our admins.</p>
            </div>
            <div className="footer-links">
              <div className="footer-column">
                <h4>Find help</h4>
                <Link to="/resident/find-services">Find Services</Link>
                <Link to="/resident/providers">Browse Providers</Link>
              </div>
              <div className="footer-column">
                <h4>Your bookings</h4>
                <Link to="/resident/bookings">My Bookings</Link>
                <Link to="/resident/messages">Messages</Link>
                <Link to="/resident/reviews">My Reviews</Link>
              </div>
              <div className="footer-column">
                <h4>Account</h4>
                <Link to="/resident/profile">My Profile</Link>
                <Link to="/resident/notifications">Notifications</Link>
              </div>
            </div>
          </div>
          <div className="footer-bottom">
            <p>&copy; {new Date().getFullYear()} LingkodHub · Home services in Davao City</p>
          </div>
        </div>
      </footer>

      <nav className="mp-tabbar" aria-label="Main">
        {tabItems.map((item) => {
          const active = isTabActive(item);
          return (
            <Link
              key={item.path}
              to={item.path}
              className={`mp-tab ${active ? 'active' : ''}`}
              aria-current={active ? 'page' : undefined}
            >
              <span className="mp-tab-icon">
                <i className={`bi ${item.icon}${active && !item.noFill ? '-fill' : ''}`}></i>
                {item.badge > 0 && <span className="mp-tab-badge" aria-label={item.badgeLabel}>{item.badge}</span>}
              </span>
              <span className="mp-tab-label">{item.label}</span>
            </Link>
          );
        })}
      </nav>
    </div>
  );
};

export default MarketplaceLayout;
