import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import api from '../api/client';

/**
 * GET /resident/overview: { needsAction: [{ id, reference, service, provider, date, time, action }], next, activeCount }.
 * Loaded again on every page change so the My Bookings badge follows what the resident just did.
 * `overview` is null until the first answer (and stays null if it fails: the badge just doesn't show).
 */
export const useResidentOverview = () => {
  const { pathname } = useLocation();
  const [overview, setOverview] = useState(null);

  useEffect(() => {
    let cancelled = false;
    api.get('/resident/overview')
      .then(({ data }) => { if (!cancelled) setOverview(data); })
      .catch(() => {});
    return () => { cancelled = true; };
  }, [pathname]);

  return overview;
};
