import { useEffect, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { useSignOut } from '../hooks/useSignOut';
import { dropdownMenuProps, useDropdown } from '../hooks/useDropdown';
import NotificationBell from '../components/notifications/NotificationBell';
import CommandPalette from '../components/portal/CommandPalette';
import Logo from '../components/common/Logo';
import EmailBanner from '../components/account/EmailBanner';
import { initials } from '../utils/providers';
import './PortalLayout.css';

const COLLAPSED_KEY = 'lingkodhub.sidebarCollapsed';
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

/** True when the current page belongs to this sidebar item (its own page or one of its detail pages). */
const isActive = (item, pathname) =>
  pathname === item.path || [item.path, ...(item.match ?? [])].some((p) => pathname.startsWith(`${p}/`) || pathname === p);

const Avatar = ({ user, className }) => {
  const [failed, setFailed] = useState(false);
  if (!user?.avatar || failed) {
    return <span className={`${className} shl-avatar-initials`} aria-hidden="true">{initials(user?.name ?? '')}</span>;
  }
  return <img src={user.avatar} alt="" className={className} onError={() => setFailed(true)} />;
};

/**
 * The frame shared by the admin and provider portals: a dark sidebar (collapsible on desktop,
 * a drawer on phones and tablets), a top bar with search (Ctrl/⌘ K), notifications and the account menu.
 * sideSwitch ({ to, label, short, icon, dot, dotLabel }): the button to the account's other side, if it has one.
 * banner: an optional notice above every page (e.g. an application still under review).
 */
const PortalLayout = ({
  children,
  homePath,
  tag,
  roleName,
  sections,
  accountLinks = [],
  notificationsPath,
  searches = [],
  actions = [],
  sideSwitch = null,
  banner = null,
}) => {
  const { user } = useAuth();
  const location = useLocation();
  const [signOut, signingOut] = useSignOut();
  const { open: menuOpen, ref: menuRef, toggle: toggleMenu, close: closeMenu } = useDropdown();
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [paletteOpen, setPaletteOpen] = useState(false);
  const [collapsed, setCollapsed] = useState(() => {
    try { return localStorage.getItem(COLLAPSED_KEY) === '1'; } catch { return false; }
  });

  const toggleCollapsed = () => {
    setCollapsed((value) => {
      try { localStorage.setItem(COLLAPSED_KEY, value ? '0' : '1'); } catch { /* private mode */ }
      return !value;
    });
  };

  // Ctrl/⌘ K (or "/" outside a text field) opens search; Escape closes the drawer.
  useEffect(() => {
    const onKey = (event) => {
      const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(event.target.tagName) || event.target.isContentEditable;
      if ((event.key === 'k' || event.key === 'K') && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        setPaletteOpen((value) => !value);
      } else if (event.key === '/' && !typing) {
        event.preventDefault();
        setPaletteOpen(true);
      } else if (event.key === 'Escape') {
        setDrawerOpen(false);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, []);

  const pages = sections.flatMap((s) => s.items.map((item) => ({ ...item, section: s.title })));
  const currentPage = pages.find((item) => isActive(item, location.pathname));
  const shortcut = isMac ? '⌘K' : 'Ctrl K';

  return (
    <div className={`shl ${collapsed ? 'is-collapsed' : ''} ${drawerOpen ? 'is-drawer-open' : ''}`}>
      <aside className="shl-sidebar" aria-label={`${tag} menu`}>
        <div className="shl-sidebar-head">
          <Logo to={homePath} tone="light" size={36} tag={tag} className="shl-brand" />
          <button type="button" className="shl-icon-btn shl-close" onClick={() => setDrawerOpen(false)} aria-label="Close menu">
            <i className="bi bi-x-lg"></i>
          </button>
        </div>

        <nav className="shl-nav">
          {sections.map((section) => (
            <div key={section.title} className="shl-nav-section">
              <div className="shl-nav-title">{section.title}</div>
              {section.items.map((item) => {
                const active = isActive(item, location.pathname);
                return (
                  <Link
                    key={item.path}
                    to={item.path}
                    className={`shl-nav-item ${active ? 'is-active' : ''}`}
                    aria-current={active ? 'page' : undefined}
                    title={collapsed ? item.label : undefined}
                    onClick={() => setDrawerOpen(false)}
                  >
                    <i className={`bi ${active && item.activeIcon ? item.activeIcon : item.icon}`} aria-hidden="true"></i>
                    <span className="shl-nav-label">{item.label}</span>
                    {item.badge > 0 && (
                      <span className="shl-nav-badge" title={item.badgeLabel} aria-label={item.badgeLabel ?? `${item.badge} waiting`}>
                        {item.badge > 99 ? '99+' : item.badge}
                      </span>
                    )}
                  </Link>
                );
              })}
            </div>
          ))}
        </nav>

        <div className="shl-sidebar-foot">
          {sideSwitch && (
            <Link
              to={sideSwitch.to}
              className="shl-switch"
              title={collapsed ? sideSwitch.label : undefined}
              onClick={() => setDrawerOpen(false)}
            >
              <span className="shl-switch-icon">
                <i className={`bi ${sideSwitch.icon}`} aria-hidden="true"></i>
                {sideSwitch.dot && <span className="shl-switch-dot" aria-label={sideSwitch.dotLabel}></span>}
              </span>
              <span className="shl-nav-label shl-switch-text">
                <small>Switch to</small>
                {sideSwitch.short}
              </span>
              <i className="bi bi-arrow-left-right shl-switch-arrow" aria-hidden="true"></i>
            </Link>
          )}
          <div className="shl-account">
            <Avatar user={user} className="shl-account-avatar" />
            <div className="shl-account-text">
              <div className="shl-account-name">{user?.name}</div>
              <div className="shl-account-role">{roleName}</div>
            </div>
            <button
              type="button"
              className="shl-icon-btn shl-signout"
              onClick={signOut}
              disabled={signingOut}
              aria-label="Sign out"
              title="Sign out"
            >
              <i className="bi bi-box-arrow-right"></i>
            </button>
          </div>
          <button type="button" className="shl-collapse" onClick={toggleCollapsed} aria-pressed={collapsed}>
            <i className={`bi ${collapsed ? 'bi-layout-sidebar-inset' : 'bi-layout-sidebar'}`} aria-hidden="true"></i>
            <span>{collapsed ? 'Expand menu' : 'Collapse menu'}</span>
          </button>
        </div>
      </aside>

      {drawerOpen && <div className="shl-overlay" onClick={() => setDrawerOpen(false)} aria-hidden="true" />}

      <div className="shl-main admin-main">
        <header className="shl-topbar">
          <button type="button" className="shl-icon-btn shl-menu-btn" onClick={() => setDrawerOpen(true)} aria-label="Open menu">
            <i className="bi bi-list"></i>
          </button>
          {currentPage && (
            <div className="shl-where" aria-hidden="true">
              <span className="shl-where-section">{currentPage.section}</span>
              <i className="bi bi-chevron-right"></i>
              <span className="shl-where-page">{currentPage.label}</span>
            </div>
          )}

          <button type="button" className="shl-search" onClick={() => setPaletteOpen(true)} aria-label={`Search or jump to (${shortcut})`}>
            <i className="bi bi-search" aria-hidden="true"></i>
            <span className="shl-search-text">Search or jump to…</span>
            <kbd className="shl-kbd">{shortcut}</kbd>
          </button>

          <div className="shl-actions">
            <NotificationBell buttonClassName="shl-icon-btn shl-bell" viewAllPath={notificationsPath} />

            <div className="shl-user dropdown" ref={menuRef}>
              <button type="button" className="shl-user-btn" onClick={toggleMenu} aria-haspopup="true" aria-expanded={menuOpen}>
                <span className="shl-user-avatar-wrap">
                  <Avatar user={user} className="shl-user-avatar" />
                  {sideSwitch?.dot && <span className="shl-switch-dot" aria-hidden="true"></span>}
                </span>
                <span className="shl-user-text">
                  <span className="shl-user-name">{user?.name}</span>
                  <span className="shl-user-role">{roleName}</span>
                </span>
                <i className="bi bi-chevron-down" aria-hidden="true"></i>
              </button>
              <ul {...dropdownMenuProps(menuOpen, 'shl-user-menu')} onClick={closeMenu}>
                <li className="shl-user-menu-head">
                  <Avatar user={user} className="shl-user-avatar is-large" />
                  <div>
                    <div className="shl-user-name">{user?.name}</div>
                    <div className="shl-user-email">{user?.email}</div>
                  </div>
                </li>
                {sideSwitch && (
                  <li>
                    <Link to={sideSwitch.to} className="dropdown-item shl-switch-item">
                      <i className={`bi ${sideSwitch.icon}`} aria-hidden="true"></i>{sideSwitch.label}
                      {sideSwitch.dot && <span className="shl-switch-dot" aria-label={sideSwitch.dotLabel}></span>}
                    </Link>
                  </li>
                )}
                {accountLinks.map((link) => (
                  <li key={link.to}>
                    <Link to={link.to} className="dropdown-item">
                      <i className={`bi ${link.icon}`} aria-hidden="true"></i>{link.label}
                    </Link>
                  </li>
                ))}
                <li><hr className="dropdown-divider" /></li>
                <li>
                  <button type="button" onClick={signOut} className="dropdown-item shl-danger" disabled={signingOut}>
                    <i className="bi bi-box-arrow-right" aria-hidden="true"></i>{signingOut ? 'Signing out…' : 'Sign out'}
                  </button>
                </li>
              </ul>
            </div>
          </div>
        </header>

        <main className="shl-content admin-content">
          <EmailBanner />
          {banner}
          {children}
        </main>
      </div>

      <CommandPalette
        open={paletteOpen}
        onClose={() => setPaletteOpen(false)}
        searches={searches}
        actions={actions}
        pages={pages}
      />
    </div>
  );
};

export default PortalLayout;
