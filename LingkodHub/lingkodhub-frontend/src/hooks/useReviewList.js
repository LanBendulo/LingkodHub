import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../api/client';

/**
 * Loads a review list: '/reviews' (resident, reviews they wrote) or '/provider/reviews' (reviews received).
 * `params`: rating, sort, page, per_page; empty values are left out.
 * Returns { reviews, meta, summary, loading, error }; previous results stay visible while reloading.
 */
export const useReviewList = (path, params) => {
  const query = JSON.stringify(
    Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined)),
  );
  const requestKey = `${path}?${query}`;
  const [result, setResult] = useState({ key: null, reviews: [], meta: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get(path, { params: JSON.parse(query) })
      .then(({ data }) => {
        if (!cancelled) setResult({ key: requestKey, reviews: data.data, meta: data.meta, error: '' });
      })
      .catch((err) => {
        if (!cancelled) setResult((current) => ({ ...current, key: requestKey, error: getErrorMessage(err, 'Could not load reviews.') }));
      });
    return () => { cancelled = true; };
  }, [path, query, requestKey]);

  return {
    reviews: result.reviews,
    meta: result.meta,
    summary: result.meta?.summary ?? null,
    loading: result.key !== requestKey,
    error: result.key === requestKey ? result.error : '',
  };
};
