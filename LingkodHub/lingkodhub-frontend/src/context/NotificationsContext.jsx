import { useCallback, useEffect, useMemo, useState } from 'react';
import api from '../api/client';
import { useAuth } from '../hooks/useAuth';
import { NotificationsContext } from './notificationsContextObject';

const RECENT_COUNT = 6;
const POLL_MS = 30000;
const EMPTY = { recent: [], unreadCount: 0, loaded: false };

/**
 * Keeps the logged-in user's unread count and latest notifications, for the bell in every layout.
 * Checks again every 30 seconds while the tab is visible, and when the window regains focus.
 */
export const NotificationsProvider = ({ children }) => {
  const { user } = useAuth();
  const userId = user?.id ?? null;
  const [state, setState] = useState({ userId: null, ...EMPTY });

  // Bumping the tick reloads; the effect below does the fetching.
  const [tick, setTick] = useState(0);
  const refresh = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (!userId) return undefined;
    let cancelled = false;
    api.get('/notifications', { params: { per_page: RECENT_COUNT } })
      .then(({ data }) => {
        if (!cancelled) setState({ userId, recent: data.data, unreadCount: data.meta.unreadCount, loaded: true });
      })
      .catch(() => {
        // Offline or session ended: keep what we have; the next check will try again.
      });
    return () => { cancelled = true; };
  }, [userId, tick]);

  useEffect(() => {
    if (!userId) return undefined;
    const timer = setInterval(() => {
      if (document.visibilityState === 'visible') refresh();
    }, POLL_MS);
    window.addEventListener('focus', refresh);
    return () => {
      clearInterval(timer);
      window.removeEventListener('focus', refresh);
    };
  }, [userId, refresh]);

  const markRead = useCallback(async (id) => {
    const { data } = await api.post(`/notifications/${id}/read`);
    setState((current) => ({
      ...current,
      unreadCount: data.meta.unreadCount,
      recent: current.recent.map((item) => (item.id === id ? { ...item, read: true } : item)),
    }));
  }, []);

  const markAllRead = useCallback(async () => {
    await api.post('/notifications/read-all');
    setState((current) => ({
      ...current,
      unreadCount: 0,
      recent: current.recent.map((item) => ({ ...item, read: true })),
    }));
  }, []);

  // Never show a previous user's notifications after signing in as someone else.
  const current = state.userId === userId ? state : EMPTY;
  const value = useMemo(() => ({
    recent: current.recent,
    unreadCount: current.unreadCount,
    loaded: current.loaded,
    refresh,
    markRead,
    markAllRead,
  }), [current.recent, current.unreadCount, current.loaded, refresh, markRead, markAllRead]);

  return <NotificationsContext.Provider value={value}>{children}</NotificationsContext.Provider>;
};
