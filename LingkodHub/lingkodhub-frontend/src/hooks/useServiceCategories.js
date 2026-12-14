import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../api/client';

/**
 * Loads service categories (each with its active services) from the backend.
 * Returns { categories, loading, error }.
 */
export const useServiceCategories = () => {
  const [categories, setCategories] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;
    api
      .get('/service-categories')
      .then(({ data }) => {
        if (!cancelled) setCategories(data.data);
      })
      .catch((err) => {
        if (!cancelled) setError(getErrorMessage(err, 'Could not load services.'));
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, []);

  return { categories, loading, error };
};
