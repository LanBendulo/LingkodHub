import { Link, useLocation } from 'react-router-dom';
import { useEffect, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import api from '../api/client';
import NotificationBell from '../components/notifications/NotificationBell';
import SignOutButton from '../components/common/SignOutButton';
import { dropdownMenuProps, useDropdown } from '../hooks/useDropdown';
import { useSignOut } from '../hooks/useSignOut';
import './ProviderLayout.css';

const ProviderLayout = ({ children }) => {
  const { user } = useAuth();
  const location = useLocation();
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const { open: menuOpen, ref: menuRef, toggle: toggleMenu, close: closeMenu } = useDropdown();
  const [signOut, signingOut] = useSignOut();
  const [pendingRequests, setPendingRequests] = useState(0);

  // Requests waiting for an answer; checked again on every page change so the badge follows accepts and declines.
  useEffect(() => {
    let cancelled = false;
    api.get('/provider/bookings', { params: { status: 'pending', per_page: 1 } })
      .then(({ data }) => { if (!cancelled) setPendingRequests(data.meta?.total ?? 0); })
      .catch(() => {});
    return () => { cancelled = true; };
  }, [location.pathname]);

  const menuSections = [
    {
      title: 'OVERVIEW',
      items: [
        { path: '/provider/dashboard', label: 'Dashboard', icon: 'bi-grid-1x2' },
        { path: '/provider/analytics', label: 'Analytics', icon: 'bi-graph-up-arrow' },
      ]
    },
    {
      title: 'OPERATIONS',
      items: [
        { path: '/provider/requests', label: 'Booking Requests', icon: 'bi-inbox', badge: pendingRequests },
        { path: '/provider/schedule', label: 'Working Hours & Areas', icon: 'bi-calendar-week' },
        { path: '/provider/services', label: 'Services Management', icon: 'bi-tools' },
        { path: '/provider/messages', label: 'Messages', icon: 'bi-chat-dots' },
      ]
    },
    {
      title: 'PERFORMANCE',
      items: [
        { path: '/provider/earnings', label: 'Earnings & Payouts', icon: 'bi-cash-coin' },
        { path: '/provider/reviews', label: 'Reviews & Ratings', icon: 'bi-star' },
      ]
    },
    {
      title: 'ACCOUNT',
      items: [
        { path: '/provider/profile', label: 'Profile', icon: 'bi-person' },
        { path: '/provider/notifications', label: 'Notifications', icon: 'bi-bell' },
      ]
    }
  ];

  return (
    <div className="admin-layout">
      {/* Dark Sidebar */}
      <aside className={`admin-sidebar ${sidebarOpen ? 'show' : ''}`}>
        <div className="sidebar-header">
          <Link to="/provider/dashboard" className="sidebar-brand">
            <i className="bi bi-briefcase-fill"></i>
            <span>LingkodHub</span>
          </Link>
        </div>

        <nav className="sidebar-nav">
          {menuSections.map((section, idx) => (
            <div key={idx} className="nav-section">
              <div className="nav-section-title">{section.title}</div>
              {section.items.map((item, itemIdx) => (
                <Link
                  key={itemIdx}
                  to={item.path}
                  className={`nav-item ${location.pathname === item.path ? 'active' : ''}`}
                  onClick={() => setSidebarOpen(false)}
                >
                  <i className={`${item.icon}`}></i>
                  <span>{item.label}</span>
                  {item.badge > 0 && <span className="nav-badge" aria-label={`${item.badge} waiting`}>{item.badge}</span>}
                </Link>
              ))}
            </div>
          ))}
        </nav>

        <div className="sidebar-footer">
          <div className="user-profile">
            <img src={user?.avatar} alt={user?.name} className="user-avatar" />
            <div className="user-info">
              <div className="user-name">{user?.name}</div>
              <div className="user-role">Service Provider</div>
            </div>
          </div>
          <SignOutButton variant="sidebar" />
        </div>
      </aside>

      {/* Mobile Overlay */}
      {sidebarOpen && (
        <div className="sidebar-overlay" onClick={() => setSidebarOpen(false)} />
      )}

      {/* Main Content */}
      <div className="admin-main">
        {/* Top Bar */}
        <header className="admin-header">
          <button className="btn-mobile-menu" onClick={() => setSidebarOpen(!sidebarOpen)}>
            <i className="bi bi-list"></i>
          </button>

          <div className="header-search">
            <i className="bi bi-search"></i>
            <input type="text" placeholder="Search bookings, services..." />
          </div>

          <div className="header-actions">
            <button className="btn-header-action" title="Quick Actions">
              <i className="bi bi-plus-circle"></i>
            </button>

            <NotificationBell buttonClassName="btn-header-action" viewAllPath="/provider/notifications" />

            <div className="dropdown" ref={menuRef}>
              <button type="button" className="user-menu" onClick={toggleMenu} aria-haspopup="true" aria-expanded={menuOpen}>
                <img src={user?.avatar} alt={user?.name} />
                <span className="d-none d-md-inline">{user?.name}</span>
                <i className="bi bi-chevron-down"></i>
              </button>
              <ul {...dropdownMenuProps(menuOpen)} onClick={closeMenu}>
                <li>
                  <Link to="/provider/profile" className="dropdown-item">
                    <i className="bi bi-person me-2"></i>Profile
                  </Link>
                </li>
                <li><hr className="dropdown-divider" /></li>
                <li>
                  <button type="button" onClick={signOut} className="dropdown-item text-danger" disabled={signingOut}>
                    <i className="bi bi-box-arrow-right me-2"></i>{signingOut ? 'Signing out…' : 'Sign out'}
                  </button>
                </li>
              </ul>
            </div>
          </div>
        </header>

        {/* Content Area */}
        <main className="admin-content">
          {children}
        </main>
      </div>
    </div>
  );
};

export default ProviderLayout;
