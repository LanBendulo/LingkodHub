import { useEffect, useState } from 'react';
import { DATA_CHANGED } from '../api/client';

const EVERY_MS = 60000;

/**
 * A number that goes up every minute (while the tab is visible) and right after anything is saved
 * (any successful POST/PUT/PATCH/DELETE, see api/client.js). Put it in an effect's dependencies to load
 * counts again, e.g. the sidebar badges.
 */
export const useRefreshSignal = () => {
  const [signal, setSignal] = useState(0);

  useEffect(() => {
    const bump = () => setSignal((n) => n + 1);
    const timer = setInterval(() => { if (document.visibilityState === 'visible') bump(); }, EVERY_MS);
    const onVisible = () => { if (document.visibilityState === 'visible') bump(); };
    window.addEventListener(DATA_CHANGED, bump);
    document.addEventListener('visibilitychange', onVisible);
    return () => {
      clearInterval(timer);
      window.removeEventListener(DATA_CHANGED, bump);
      document.removeEventListener('visibilitychange', onVisible);
    };
  }, []);

  return signal;
};
