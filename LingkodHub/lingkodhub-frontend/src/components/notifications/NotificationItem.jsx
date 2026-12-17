import { timeAgo, toneColors } from '../../utils/notifications';

/** One notification row; unread ones are highlighted. Clicking calls onOpen(item). */
const NotificationItem = ({ item, compact = false, onOpen }) => {
  const tone = toneColors(item.tone);

  return (
    <button
      type="button"
      className={`nb-item ${item.read ? '' : 'is-unread'} ${compact ? 'is-compact' : ''}`}
      onClick={() => onOpen(item)}
    >
      <span className="nb-item-icon" style={{ color: tone.color, background: tone.bg }}>
        <i className={`bi ${item.icon}`}></i>
      </span>
      <span className="nb-item-body">
        <span className="nb-item-title">
          {item.title}
          {!item.read && <span className="nb-unread-dot" aria-label="Unread"></span>}
        </span>
        <span className="nb-item-message">{item.message}</span>
        <span className="nb-item-time" title={new Date(item.createdAt).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}>
          {timeAgo(item.createdAt)}
        </span>
      </span>
    </button>
  );
};

export default NotificationItem;
