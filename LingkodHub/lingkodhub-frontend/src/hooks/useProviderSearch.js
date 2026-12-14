import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../api/client';

/**
 * Searches the provider directory. `params` are sent as the query string
 * (q, category, service, barangay, min_price, max_price, min_rating, sort, per_page, page);
 * empty values are left out. Returns { providers, meta, summary, loading, error }.
 * While a new search loads, the previous results stay available (with loading = true).
 */
export const useProviderSearch = (params) => {
  const query = JSON.stringify(
    Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined)),
  );
  // `query` records which search these results belong to.
  const [result, setResult] = useState({ query: null, providers: [], meta: null, summary: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get('/providers', { params: JSON.parse(query) })
      .then(({ data }) => {
        if (!cancelled) setResult({ query, providers: data.data, meta: data.meta, summary: data.summary, error: '' });
      })
      .catch((err) => {
        if (!cancelled) setResult((current) => ({ ...current, query, error: getErrorMessage(err, 'Could not load providers.') }));
      });
    return () => { cancelled = true; };
  }, [query]);

  return {
    providers: result.providers,
    meta: result.meta,
    summary: result.summary,
    loading: result.query !== query,
    error: result.query === query ? result.error : '',
  };
};
