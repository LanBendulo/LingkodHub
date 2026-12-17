import { Link, useNavigate } from 'react-router-dom';
import { useDropdown } from '../../hooks/useDropdown';
import { useNotifications } from '../../hooks/useNotifications';
import NotificationItem from './NotificationItem';
import './Notifications.css';

/** Bell with the unread count; opens the latest notifications. Used in every layout's top bar. */
const NotificationBell = ({ buttonClassName, viewAllPath }) => {
  const navigate = useNavigate();
  const { open, ref, toggle, close } = useDropdown();
  const { recent, unreadCount, loaded, markRead, markAllRead } = useNotifications();

  const openItem = (item) => {
    close();
    if (!item.read) markRead(item.id).catch(() => {});
    navigate(item.link || viewAllPath);
  };

  return (
    <div className="nb-wrapper" ref={ref}>
      <button
        type="button"
        className={buttonClassName}
        onClick={toggle}
        aria-haspopup="true"
        aria-expanded={open}
        aria-label={unreadCount ? `Notifications, ${unreadCount} unread` : 'Notifications'}
        title="Notifications"
      >
        <i className="bi bi-bell"></i>
        {unreadCount > 0 && <span className="nb-badge">{unreadCount > 9 ? '9+' : unreadCount}</span>}
      </button>

      {open && (
        <div className="nb-panel" role="region" aria-label="Latest notifications">
          <div className="nb-panel-header">
            <span>Notifications</span>
            {unreadCount > 0 && (
              <button type="button" className="nb-link-button" onClick={() => markAllRead().catch(() => {})}>
                Mark all as read
              </button>
            )}
          </div>
          <div className="nb-panel-list">
            {!loaded ? (
              <p className="nb-empty">Loading…</p>
            ) : recent.length === 0 ? (
              <p className="nb-empty">
                <i className="bi bi-bell-slash"></i>
                You have no notifications yet.
              </p>
            ) : (
              recent.map((item) => <NotificationItem key={item.id} item={item} compact onOpen={openItem} />)
            )}
          </div>
          <Link to={viewAllPath} className="nb-panel-footer" onClick={close}>
            View all notifications
          </Link>
        </div>
      )}
    </div>
  );
};

export default NotificationBell;
