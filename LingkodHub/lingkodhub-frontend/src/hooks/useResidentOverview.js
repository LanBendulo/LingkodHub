import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import api from '../api/client';
import { useRefreshSignal } from './useRefreshSignal';

/**
 * GET /resident/overview: { needsAction: [{ id, reference, service, provider, date, time, action }], next, activeCount }.
 * Loaded again on every page change, right after anything is saved and every minute, so the My Bookings badge
 * follows what the resident just did (and what the provider did meanwhile).
 * `overview` is null until the first answer (and stays null if it fails: the badge just doesn't show).
 */
export const useResidentOverview = () => {
  const { pathname } = useLocation();
  const signal = useRefreshSignal();
  const [overview, setOverview] = useState(null);

  useEffect(() => {
    let cancelled = false;
    api.get('/resident/overview')
      .then(({ data }) => { if (!cancelled) setOverview(data); })
      .catch(() => {});
    return () => { cancelled = true; };
  }, [pathname, signal]);

  return overview;
};
