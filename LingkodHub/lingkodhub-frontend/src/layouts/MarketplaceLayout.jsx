import { Link, useLocation } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { useNotifications } from '../hooks/useNotifications';
import NotificationBell from '../components/notifications/NotificationBell';
import Logo from '../components/common/Logo';
import EmailBanner from '../components/account/EmailBanner';
import { dropdownMenuProps, useDropdown } from '../hooks/useDropdown';
import { useSignOut } from '../hooks/useSignOut';
import { useResidentOverview } from '../hooks/useResidentOverview';
import { useSideSwitch } from '../hooks/useSideSwitch';
import { hasSide } from '../utils/sides';
import '../styles/resident-ui.css';
import './MarketplaceLayout.css';

const plural = (count, one, many) => `${count} ${count === 1 ? one : many}`;

/**
 * The resident frame: a top bar with every main page one click away (with counts), the account menu,
 * a bottom tab bar on phones and a slim footer.
 * `also`: other paths that belong to a link, so it stays highlighted on the pages under it.
 */
const MarketplaceLayout = ({ children }) => {
  const { user } = useAuth();
  const { pathname } = useLocation();
  const { unreadCount } = useNotifications();
  const { open: menuOpen, ref: menuRef, toggle: toggleMenu, close: closeMenu } = useDropdown();
  const [signOut, signingOut] = useSignOut();
  const overview = useResidentOverview();
  const todo = overview?.needsAction.length ?? 0;
  const unreadMessages = overview?.unreadMessages ?? 0;
  // A business on the same account: switch to it, or (without one) offer to start one.
  const sideSwitch = useSideSwitch('resident');
  const canStartBusiness = !hasSide(user, 'provider');
  const firstName = user?.firstName || user?.name?.split(' ')[0];

  const links = {
    home: { path: '/resident/dashboard', label: 'Home', short: 'Home', icon: 'bi-house-door', exact: true },
    find: { path: '/resident/find-services', label: 'Find Services', short: 'Find', icon: 'bi-search', noFill: true, also: ['/resident/providers', '/resident/provider/', '/resident/book-service'] },
    // The badge counts bookings waiting on the resident (confirm, answer a price or a new time, pay).
    bookings: { path: '/resident/bookings', label: 'My Bookings', short: 'Bookings', icon: 'bi-calendar-check', badge: todo, badgeLabel: `${plural(todo, 'booking needs', 'bookings need')} your action`, tone: 'amber' },
    messages: { path: '/resident/messages', label: 'Messages', short: 'Messages', icon: 'bi-chat-dots', badge: unreadMessages, badgeLabel: plural(unreadMessages, 'unread message', 'unread messages') },
    account: { path: '/resident/profile', label: 'Account', short: 'Account', icon: 'bi-person', also: ['/resident/reviews', '/resident/notifications', '/resident/become-provider'] },
  };
  const topLinks = [links.home, links.find, links.bookings, links.messages];
  const tabLinks = [links.home, links.find, links.bookings, links.messages, links.account];

  const isActive = (item) => (item.exact ? pathname === item.path : pathname === item.path || pathname.startsWith(`${item.path}/`))
    || (item.also ?? []).some((p) => pathname.startsWith(p));

  const badge = (item, className) => item.badge > 0 && (
    <span className={`${className} ${item.tone === 'amber' ? 'is-amber' : ''}`} title={item.badgeLabel} aria-label={item.badgeLabel}>
      {item.badge > 9 ? '9+' : item.badge}
    </span>
  );

  return (
    <div className="marketplace-layout">
      <a href="#main" className="mp-skip">Skip to content</a>

      <header className="marketplace-header">
        <div className="marketplace-container mp-bar">
          <Logo to="/resident/dashboard" tone="light" size={34} className="marketplace-logo" />

          <nav className="mp-nav" aria-label="Main">
            {topLinks.map((item) => {
              const active = isActive(item);
              return (
                <Link key={item.path} to={item.path} className={`mp-nav-link ${active ? 'is-active' : ''}`} aria-current={active ? 'page' : undefined}>
                  <i className={`bi ${item.icon}`} aria-hidden="true"></i>
                  <span>{item.label}</span>
                  {badge(item, 'mp-nav-badge')}
                </Link>
              );
            })}
          </nav>

          <div className="mp-actions">
            <NotificationBell buttonClassName="btn-icon" viewAllPath="/resident/notifications" />

            <div className="dropdown" ref={menuRef}>
              <button type="button" className="mp-account-btn" onClick={toggleMenu} aria-haspopup="true" aria-expanded={menuOpen} aria-label="Account menu">
                <span className="mp-avatar-wrap">
                  <img src={user?.avatar} alt="" />
                  {sideSwitch?.dot && <span className="mp-switch-dot" aria-hidden="true"></span>}
                </span>
                <span className="mp-account-name">{firstName}</span>
                <i className="bi bi-chevron-down" aria-hidden="true"></i>
              </button>
              <ul {...dropdownMenuProps(menuOpen, 'mp-menu')} onClick={closeMenu}>
                <li className="mp-menu-user">
                  <img src={user?.avatar} alt="" />
                  <div>
                    <div className="mp-menu-name">{user?.name}</div>
                    <div className="mp-menu-email">{user?.email}</div>
                  </div>
                </li>
                <li>
                  <Link to="/resident/profile" className="dropdown-item"><i className="bi bi-person"></i>My Profile</Link>
                </li>
                <li>
                  <Link to="/resident/notifications" className="dropdown-item">
                    <i className="bi bi-bell"></i>Notifications
                    {unreadCount > 0 && <span className="rx-count mp-menu-count">{unreadCount > 9 ? '9+' : unreadCount}</span>}
                  </Link>
                </li>
                <li>
                  <Link to="/resident/reviews" className="dropdown-item"><i className="bi bi-star"></i>My Reviews</Link>
                </li>
                {(sideSwitch || canStartBusiness) && <li><hr className="dropdown-divider" /></li>}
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
                      <i className="bi bi-shop"></i>Offer your services
                    </Link>
                  </li>
                )}
                <li><hr className="dropdown-divider" /></li>
                <li>
                  <button type="button" onClick={signOut} className="dropdown-item text-danger" disabled={signingOut}>
                    <i className="bi bi-box-arrow-right"></i>
                    {signingOut ? 'Signing out…' : 'Sign out'}
                  </button>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </header>

      <main id="main" className="marketplace-content" tabIndex={-1}>
        <div className="marketplace-container em-banner-slot"><EmailBanner /></div>
        {children}
      </main>

      <footer className="marketplace-footer">
        <div className="marketplace-container mp-footer">
          <div className="mp-footer-brand">
            <Logo size={28} />
            <p>Home services in Davao City from providers whose ID has been checked and approved by our admins.</p>
          </div>
          <nav className="mp-footer-links" aria-label="Footer">
            <Link to="/resident/find-services">Find Services</Link>
            <Link to="/resident/bookings">My Bookings</Link>
            <Link to="/resident/messages">Messages</Link>
            <Link to="/resident/reviews">My Reviews</Link>
            <Link to="/resident/profile">My Profile</Link>
          </nav>
          <p className="mp-footer-copy">&copy; {new Date().getFullYear()} LingkodHub · Davao City</p>
        </div>
      </footer>

      {/* Phones hide the top-bar links, so a bottom tab bar takes their place. */}
      <nav className="mp-tabbar" aria-label="Main">
        {tabLinks.map((item) => {
          const active = isActive(item);
          return (
            <Link key={item.path} to={item.path} className={`mp-tab ${active ? 'active' : ''}`} aria-current={active ? 'page' : undefined}>
              <span className="mp-tab-icon">
                <i className={`bi ${item.icon}${active && !item.noFill ? '-fill' : ''}`} aria-hidden="true"></i>
                {badge(item, 'mp-tab-badge')}
              </span>
              <span className="mp-tab-label">{item.short}</span>
            </Link>
          );
        })}
      </nav>
    </div>
  );
};

export default MarketplaceLayout;
