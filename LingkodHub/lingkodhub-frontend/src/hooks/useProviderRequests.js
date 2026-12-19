import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../api/client';

/**
 * GET /provider/requests: { data: [requests, newest first], meta: { approved, name, services, categories, durations } }.
 * `payload` is null until loaded; `setPayload` takes the same shape every request endpoint answers with.
 */
export const useProviderRequests = () => {
  const [payload, setPayload] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;
    api.get('/provider/requests')
      .then(({ data }) => { if (!cancelled) setPayload(data); })
      .catch((err) => { if (!cancelled) setError(getErrorMessage(err, 'Could not load your requests.')); });
    return () => { cancelled = true; };
  }, []);

  return { payload, setPayload, error };
};
