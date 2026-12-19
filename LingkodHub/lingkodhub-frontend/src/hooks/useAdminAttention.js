import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import api from '../api/client';
import { useRefreshSignal } from './useRefreshSignal';

/**
 * GET /admin/attention: { applications, payments, refunds, disputes, requests } waiting on an admin.
 * Loaded again on every page change, right after anything is saved and every minute, so the sidebar badges
 * follow what was just handled (and what came in meanwhile). Null until loaded.
 */
export const useAdminAttention = () => {
  const { pathname } = useLocation();
  const signal = useRefreshSignal();
  const [counts, setCounts] = useState(null);

  useEffect(() => {
    let cancelled = false;
    api.get('/admin/attention')
      .then(({ data }) => { if (!cancelled) setCounts(data.data); })
      .catch(() => {});
    return () => { cancelled = true; };
  }, [pathname, signal]);

  return counts;
};
