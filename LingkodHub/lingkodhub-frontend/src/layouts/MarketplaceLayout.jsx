import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import NotificationBell from '../components/notifications/NotificationBell';
import SignOutButton from '../components/common/SignOutButton';
import { dropdownMenuProps, useDropdown } from '../hooks/useDropdown';
import { useSignOut } from '../hooks/useSignOut';
import { useResidentOverview } from '../hooks/useResidentOverview';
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

  return (
    <div className="marketplace-layout">
      {/* Top Navigation */}
      <header className="marketplace-header">
        <div className="marketplace-container">
          <div className="header-left">
            <Link to="/resident/dashboard" className="marketplace-logo">
              <i className="bi bi-house-heart-fill"></i>
              <span>LingkodHub</span>
            </Link>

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
                <img src={user?.avatar} alt={user?.name} />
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
                <i className="bi bi-house-heart-fill"></i>
                <span>LingkodHub</span>
              </div>
              <p>Connecting communities with trusted service providers</p>
            </div>
            <div className="footer-links">
              <div className="footer-column">
                <h4>Services</h4>
                <Link to="/resident/find-services">Find Services</Link>
                <Link to="/resident/providers">Browse Providers</Link>
              </div>
              <div className="footer-column">
                <h4>Support</h4>
                <Link to="/help">Help Center</Link>
                <Link to="/contact">Contact Us</Link>
              </div>
              <div className="footer-column">
                <h4>About</h4>
                <Link to="/about">About Us</Link>
                <Link to="/terms">Terms of Service</Link>
              </div>
            </div>
          </div>
          <div className="footer-bottom">
            <p>&copy; 2024 LingkodHub. All rights reserved.</p>
          </div>
        </div>
      </footer>
    </div>
  );
};

export default MarketplaceLayout;
