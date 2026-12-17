import { useEffect, useState } from 'react';
import api from '../api/client';

/**
 * Public platform rules set by admins: { providerSignupsOpen, lateCancelHours, confirmWithinHours }.
 * `platform` is null while loading (or if the request failed: the server still enforces the rules).
 */
export function usePlatform() {
  const [platform, setPlatform] = useState(null);

  useEffect(() => {
    let cancelled = false;
    api.get('/platform')
      .then(({ data }) => { if (!cancelled) setPlatform(data.data); })
      .catch(() => {});
    return () => { cancelled = true; };
  }, []);

  return platform;
}
