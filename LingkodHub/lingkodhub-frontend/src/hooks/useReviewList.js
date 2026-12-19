import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../api/client';

/**
 * Loads a review list: '/reviews' (resident, reviews they wrote) or '/provider/reviews' (reviews received).
 * `params`: rating, replied, sort, page, per_page; empty values are left out.
 * Returns { reviews, meta, summary, loading, error, reload, replace }; previous results stay visible while reloading.
 * `replace(review)` swaps in a review the server just returned, so the change shows before a reload finishes.
 */
export const useReviewList = (path, params) => {
  const query = JSON.stringify(
    Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined)),
  );
  const [nonce, setNonce] = useState(0);
  const requestKey = `${path}?${query}#${nonce}`;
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
    reload: () => setNonce((n) => n + 1),
    replace: (review) => setResult((current) => ({
      ...current,
      reviews: current.reviews.map((item) => (item.id === review.id ? review : item)),
    })),
  };
};
