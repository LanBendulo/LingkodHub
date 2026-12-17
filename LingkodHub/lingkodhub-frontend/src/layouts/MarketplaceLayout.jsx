import { Link, useLocation, useNavigate } from 'react-router-dom';
import { useState } from 'react';
import { useAuth } from '../context/AuthContext';
import './MarketplaceLayout.css';

const MarketplaceLayout = ({ children, showSearch = true, searchPlaceholder = "Search services, providers..." }) => {
  const { user, logout } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const [searchQuery, setSearchQuery] = useState('');

  const handleLogout = () => {
    logout();
    navigate('/login');
  };

  const handleSearch = (e) => {
    e.preventDefault();
    if (searchQuery.trim()) {
      navigate(`/resident/find-services?q=${encodeURIComponent(searchQuery)}`);
    }
  };

  const navItems = [
    { path: '/resident/dashboard', label: 'Home', icon: 'bi-house-door' },
    { path: '/resident/find-services', label: 'Explore Services', icon: 'bi-search' },
    { path: '/resident/bookings', label: 'My Bookings', icon: 'bi-calendar-check', badge: 3 },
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
                  {item.badge && <span className="nav-badge">{item.badge}</span>}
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
            <button className="btn-icon" title="Notifications">
              <i className="bi bi-bell"></i>
              <span className="notification-dot"></span>
            </button>

            <div className="dropdown">
              <button className="user-menu-btn" data-bs-toggle="dropdown">
                <img src={user?.avatar} alt={user?.name} />
                <span className="user-menu-name">{user?.name}</span>
                <i className="bi bi-chevron-down"></i>
              </button>
              <ul className="dropdown-menu dropdown-menu-end">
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
                  <button onClick={handleLogout} className="dropdown-item text-danger">
                    <i className="bi bi-box-arrow-right"></i>
                    Logout
                  </button>
                </li>
              </ul>
            </div>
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
