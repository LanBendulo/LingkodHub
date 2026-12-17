import { Link, useLocation } from 'react-router-dom';
import { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import NotificationBell from '../components/notifications/NotificationBell';
import { dropdownMenuProps, useDropdown } from '../hooks/useDropdown';
import { useSignOut } from '../hooks/useSignOut';

const DashboardLayout = ({ children, role, menuItems }) => {
  const { user } = useAuth();
  const location = useLocation();
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const { open: menuOpen, ref: menuRef, toggle: toggleMenu, close: closeMenu } = useDropdown();
  const [signOut, signingOut] = useSignOut();

  return (
    <div className="min-vh-100 d-flex flex-column">
      {/* Top Navbar */}
      <nav className="navbar navbar-expand-lg navbar-light bg-white border-bottom sticky-top">
        <div className="container-fluid">
          <button
            className="btn btn-link d-lg-none me-2"
            onClick={() => setSidebarOpen(!sidebarOpen)}
          >
            <i className="bi bi-list fs-4"></i>
          </button>
          
          <Link to={`/${role}/dashboard`} className="navbar-brand d-flex align-items-center">
            <i className="bi bi-house-gear-fill me-2 fs-4"></i>
            <span className="fw-bold">LingkodHub</span>
          </Link>
          
          <div className="ms-auto d-flex align-items-center">
            {/* Notifications */}
            <div className="me-3">
              <NotificationBell buttonClassName="btn btn-link text-dark fs-5" viewAllPath={`/${role}/notifications`} />
            </div>

            {/* User Menu */}
            <div className="dropdown" ref={menuRef}>
              <button
                type="button"
                className="btn btn-link text-decoration-none d-flex align-items-center"
                onClick={toggleMenu}
                aria-haspopup="true"
                aria-expanded={menuOpen}
              >
                <img
                  src={user?.avatar}
                  alt={user?.name}
                  className="rounded-circle me-2"
                  width="32"
                  height="32"
                />
                <span className="text-dark d-none d-md-inline">{user?.name}</span>
                <i className="bi bi-chevron-down text-dark ms-2"></i>
              </button>
              <ul {...dropdownMenuProps(menuOpen)} onClick={closeMenu}>
                <li>
                  <Link to={`/${role}/profile`} className="dropdown-item">
                    <i className="bi bi-person me-2"></i>
                    Profile
                  </Link>
                </li>
                {role === 'admin' && (
                  <li>
                    <Link to={`/${role}/settings`} className="dropdown-item">
                      <i className="bi bi-gear me-2"></i>
                      Settings
                    </Link>
                  </li>
                )}
                <li><hr className="dropdown-divider" /></li>
                <li>
                  <button type="button" onClick={signOut} className="dropdown-item text-danger" disabled={signingOut}>
                    <i className="bi bi-box-arrow-right me-2"></i>
                    {signingOut ? 'Signing out…' : 'Sign out'}
                  </button>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </nav>
      
      <div className="flex-grow-1 d-flex">
        {/* Sidebar */}
        <aside 
          className={`sidebar bg-white border-end ${sidebarOpen ? 'show' : ''}`}
          style={{ width: '250px' }}
        >
          <nav className="py-3">
            {menuItems.map((item, index) => (
              <Link
                key={index}
                to={item.path}
                className={`sidebar-link ${
                  location.pathname === item.path ? 'active' : ''
                }`}
                onClick={() => setSidebarOpen(false)}
              >
                <i className={`${item.icon} me-2`}></i>
                {item.label}
                {item.badge && (
                  <span className="badge bg-danger ms-auto">{item.badge}</span>
                )}
              </Link>
            ))}
          </nav>
        </aside>
        
        {/* Mobile Overlay */}
        {sidebarOpen && (
          <div
            className="d-lg-none position-fixed top-0 start-0 w-100 h-100 bg-dark bg-opacity-50"
            style={{ zIndex: 999 }}
            onClick={() => setSidebarOpen(false)}
          />
        )}
        
        {/* Main Content */}
        <main className="flex-grow-1 bg-light">
          <div className="container-fluid p-4">
            {children}
          </div>
        </main>
      </div>
    </div>
  );
};

export default DashboardLayout;
