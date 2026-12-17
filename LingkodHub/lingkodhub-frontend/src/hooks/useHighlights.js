import { useEffect, useState } from 'react';
import api from '../api/client';

/**
 * Real figures for the landing page: { providers, completedJobs, barangaysServed,
 * rating: { average, count }, reviews: [...] }. null while loading or if the request failed,
 * in which case the page simply leaves the figures out.
 */
export function useHighlights() {
  const [highlights, setHighlights] = useState(null);

  useEffect(() => {
    let cancelled = false;
    api.get('/highlights')
      .then(({ data }) => { if (!cancelled) setHighlights(data.data); })
      .catch(() => {});
    return () => { cancelled = true; };
  }, []);

  return highlights;
}
