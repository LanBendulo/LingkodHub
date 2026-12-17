import { Link, useLocation } from 'react-router-dom';
import { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import NotificationBell from '../components/notifications/NotificationBell';
import SignOutButton from '../components/common/SignOutButton';
import { dropdownMenuProps, useDropdown } from '../hooks/useDropdown';
import { useSignOut } from '../hooks/useSignOut';
import { useAdminAttention } from '../hooks/useAdminAttention';
import './AdminLayout.css';

const AdminLayout = ({ children }) => {
  const { user } = useAuth();
  const location = useLocation();
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const { open: menuOpen, ref: menuRef, toggle: toggleMenu, close: closeMenu } = useDropdown();
  const [signOut, signingOut] = useSignOut();
  const attention = useAdminAttention();
  const badge = (count, what) => (count > 0 ? { badge: count, badgeLabel: `${count} ${what}` } : {});
  const money = (attention?.payments ?? 0) + (attention?.refunds ?? 0);

  const menuSections = [
    {
      title: 'OVERVIEW',
      items: [
        { path: '/admin/dashboard', label: 'Dashboard', icon: 'bi-grid-1x2' },
        { path: '/admin/analytics', label: 'Demand Analytics', icon: 'bi-graph-up-arrow' },
      ]
    },
    {
      title: 'OPERATIONS',
      items: [
        { path: '/admin/bookings', label: 'Booking Monitoring', icon: 'bi-calendar-check' },
        { path: '/admin/payments', label: 'Payments', icon: 'bi-wallet2', ...badge(money, 'to verify or refund') },
        { path: '/admin/disputes', label: 'Disputes', icon: 'bi-flag', ...badge(attention?.disputes, 'open') },
        { path: '/admin/providers', label: 'Provider Management', icon: 'bi-briefcase', ...badge(attention?.applications, 'to review') },
        { path: '/admin/users', label: 'User Management', icon: 'bi-people' },
      ]
    },
    {
      title: 'ANALYTICS',
      items: [
        { path: '/admin/reports', label: 'Reports', icon: 'bi-file-earmark-bar-graph' },
      ]
    },
    {
      title: 'SYSTEM',
      items: [
        { path: '/admin/notifications', label: 'Notifications', icon: 'bi-bell' },
        { path: '/admin/settings', label: 'Settings', icon: 'bi-gear' },
      ]
    }
  ];

  return (
    <div className="admin-layout">
      {/* Dark Sidebar */}
      <aside className={`admin-sidebar ${sidebarOpen ? 'show' : ''}`}>
        <div className="sidebar-header">
          <Link to="/admin/dashboard" className="sidebar-brand">
            <i className="bi bi-house-gear-fill"></i>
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
                  {item.badge > 0 && <span className="nav-badge" title={item.badgeLabel} aria-label={item.badgeLabel}>{item.badge}</span>}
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
              <div className="user-role">Administrator</div>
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
            <input type="text" placeholder="Search bookings, providers, users..." />
          </div>

          <div className="header-actions">
            <button className="btn-header-action" title="Quick Actions">
              <i className="bi bi-plus-circle"></i>
            </button>

            <NotificationBell buttonClassName="btn-header-action" viewAllPath="/admin/notifications" />

            <div className="dropdown" ref={menuRef}>
              <button type="button" className="user-menu" onClick={toggleMenu} aria-haspopup="true" aria-expanded={menuOpen}>
                <img src={user?.avatar} alt={user?.name} />
                <span className="d-none d-md-inline">{user?.name}</span>
                <i className="bi bi-chevron-down"></i>
              </button>
              <ul {...dropdownMenuProps(menuOpen)} onClick={closeMenu}>
                <li>
                  <Link to="/admin/settings" className="dropdown-item">
                    <i className="bi bi-gear me-2"></i>Settings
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

export default AdminLayout;
