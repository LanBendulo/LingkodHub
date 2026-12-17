import { createContext } from 'react';

/** Shared notification state; provided by NotificationsProvider, read with useNotifications(). */
export const NotificationsContext = createContext(null);
