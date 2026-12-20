import { useCallback, useEffect, useMemo, useState } from 'react';
import { useLocation } from 'react-router-dom';
import api from '../api/client';
import { useAuth } from '../hooks/useAuth';
import { hasSide, sideOfPath } from '../utils/sides';
import { NotificationsContext } from './notificationsContextObject';

const RECENT_COUNT = 6;
const POLL_MS = 30000;
const EMPTY = { recent: [], unreadCount: 0, unreadBySide: null, loaded: false };

/**
 * Keeps the logged-in user's unread count and latest notifications, for the bell in every layout.
 * Checks again every 30 seconds while the tab is visible, and when the window regains focus.
 *
 * An account with both a resident and a provider side sees only the notifications of the side it is on
 * (taken from the page's path); unreadBySide counts what is new on each side, for the side switch.
 *
 * While a provider application is waiting for an admin, each check also reloads the user, so the
 * "under review" banner and the business pages update by themselves once it is approved or rejected.
 */
export const NotificationsProvider = ({ children }) => {
  const { user, refreshUser } = useAuth();
  const location = useLocation();
  const userId = user?.id ?? null;
  const pathSide = sideOfPath(location.pathname);
  // Only split when there is something to split: two sides, and a page that belongs to one of them.
  const side = (pathSide === 'resident' || pathSide === 'provider') && hasSide(user, 'resident') && hasSide(user, 'provider')
    ? pathSide : null;
  const stateKey = `${userId}:${side}`;
  const [state, setState] = useState({ key: null, ...EMPTY });

  // Bumping the tick reloads; the effect below does the fetching.
  const [tick, setTick] = useState(0);
  const refresh = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (!userId) return undefined;
    let cancelled = false;
    api.get('/notifications', { params: { per_page: RECENT_COUNT, ...(side ? { side } : {}) } })
      .then(({ data }) => {
        if (!cancelled) {
          setState({
            key: `${userId}:${side}`,
            recent: data.data,
            unreadCount: data.meta.unreadCount,
            unreadBySide: data.meta.unreadBySide ?? null,
            loaded: true,
          });
        }
      })
      .catch(() => {
        // Offline or session ended: keep what we have; the next check will try again.
      });
    return () => { cancelled = true; };
  }, [userId, side, tick]);

  // tick 0 is the first load, right after the user itself was loaded.
  const applicationPending = user?.providerStatus === 'pending';
  useEffect(() => {
    if (applicationPending && tick > 0) refreshUser();
  }, [applicationPending, tick, refreshUser]);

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
    const { data } = await api.post(`/notifications/${id}/read`, null, { params: side ? { side } : {} });
    setState((current) => ({
      ...current,
      unreadCount: data.meta.unreadCount,
      recent: current.recent.map((item) => (item.id === id ? { ...item, read: true } : item)),
    }));
  }, [side]);

  const markAllRead = useCallback(async () => {
    await api.post('/notifications/read-all', null, { params: side ? { side } : {} });
    setState((current) => ({
      ...current,
      unreadCount: 0,
      recent: current.recent.map((item) => ({ ...item, read: true })),
    }));
  }, [side]);

  // Never show a previous user's (or the other side's) notifications.
  const current = state.key === stateKey ? state : EMPTY;
  const value = useMemo(() => ({
    side,
    recent: current.recent,
    unreadCount: current.unreadCount,
    unreadBySide: current.unreadBySide,
    loaded: current.loaded,
    refresh,
    markRead,
    markAllRead,
  }), [side, current.recent, current.unreadCount, current.unreadBySide, current.loaded, refresh, markRead, markAllRead]);

  return <NotificationsContext.Provider value={value}>{children}</NotificationsContext.Provider>;
};
