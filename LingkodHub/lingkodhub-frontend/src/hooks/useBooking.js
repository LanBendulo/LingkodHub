import { useCallback, useEffect, useState } from 'react';
import api, { getErrorMessage } from '../api/client';

/**
 * Loads one booking from `path` (e.g. /bookings/5 or /provider/bookings/5).
 * Returns { booking, error, notFound, setBooking, reload }.
 */
export const useBooking = (path) => {
  const [reloadKey, setReloadKey] = useState(0);
  const requestKey = `${path}#${reloadKey}`;
  const [result, setResult] = useState({ key: null, path: null, booking: null, error: '', notFound: false });

  useEffect(() => {
    let cancelled = false;
    api.get(path)
      .then(({ data }) => { if (!cancelled) setResult({ key: requestKey, path, booking: data.data, error: '', notFound: false }); })
      .catch((err) => {
        if (cancelled) return;
        setResult({
          key: requestKey,
          path,
          booking: null,
          notFound: err.response?.status === 404,
          error: getErrorMessage(err, 'Could not load this booking.'),
        });
      });
    return () => { cancelled = true; };
  }, [path, requestKey]);

  const reload = useCallback(() => setReloadKey((key) => key + 1), []);
  // Replace the booking with the one an action returned (no extra request needed).
  const setBooking = useCallback((booking) => setResult((current) => ({ ...current, booking })), []);

  // Keep showing the current booking while reloading the same one.
  const current = result.path === path ? result : { booking: null, error: '', notFound: false };
  return { booking: current.booking, error: current.error, notFound: current.notFound, setBooking, reload };
};
