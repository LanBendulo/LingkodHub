import { useContext } from 'react';
import { NotificationsContext } from '../context/notificationsContextObject';

/** { recent, unreadCount, loaded, refresh, markRead(id), markAllRead() } — see NotificationsProvider. */
export const useNotifications = () => {
  const context = useContext(NotificationsContext);
  if (!context) throw new Error('useNotifications must be used inside NotificationsProvider');
  return context;
};
