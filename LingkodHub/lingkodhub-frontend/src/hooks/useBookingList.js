import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../api/client';

/**
 * Loads a booking list: '/bookings' (resident), '/provider/bookings' or '/admin/bookings'.
 * `params`: status (one or comma-separated), q, sort, page, per_page; empty values are left out.
 * Returns { bookings, meta, counts, loading, error }; previous results stay visible while reloading.
 */
export const useBookingList = (path, params, refreshKey = 0) => {
  const query = JSON.stringify(
    Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined)),
  );
  const requestKey = `${path}?${query}#${refreshKey}`;
  const [result, setResult] = useState({ key: null, bookings: [], meta: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get(path, { params: JSON.parse(query) })
      .then(({ data }) => {
        if (!cancelled) setResult({ key: requestKey, bookings: data.data, meta: data.meta, error: '' });
      })
      .catch((err) => {
        if (!cancelled) setResult((current) => ({ ...current, key: requestKey, error: getErrorMessage(err, 'Could not load bookings.') }));
      });
    return () => { cancelled = true; };
  }, [path, query, requestKey]);

  return {
    bookings: result.bookings,
    meta: result.meta,
    counts: result.meta?.counts ?? {},
    loading: result.key !== requestKey,
    error: result.key === requestKey ? result.error : '',
  };
};
