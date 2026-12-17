import { useEffect, useState } from 'react';
import api, { getErrorMessage } from '../api/client';
import { periodProblem } from '../utils/reportPeriods';

/** The admin report summary for a period (GET /admin/reports). Nothing is fetched while the period is invalid. */
export function useAdminReport(from, to) {
  const problem = periodProblem(from, to);
  const key = problem ? null : `${from}|${to}`;
  const [result, setResult] = useState({ key: null, data: null, error: '' });

  useEffect(() => {
    if (!key) return undefined;
    let cancelled = false;
    const [start, end] = key.split('|');
    api.get('/admin/reports', { params: { from: start, to: end } })
      .then(({ data }) => { if (!cancelled) setResult({ key, data: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult({ key, data: null, error: getErrorMessage(err, 'Could not load the report.') }); });
    return () => { cancelled = true; };
  }, [key]);

  return {
    data: result.data,
    error: problem || (result.key === key ? result.error : ''),
    loading: !problem && result.key !== key,
  };
}
