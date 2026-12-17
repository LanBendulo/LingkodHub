import { useEffect, useState } from 'react';
import ProviderLayout from '../../layouts/ProviderLayout';
import api, { getErrorMessage } from '../../api/client';
import { formatRating, peso } from '../../utils/providers';
import './ProviderPages.css';
import './ProviderTools.css';

const RANGES = [
  { id: '30d', label: '30 days' },
  { id: '90d', label: '90 days' },
  { id: '365d', label: '12 months' },
];

const compact = (n) => (n >= 10000 ? `${Math.round(n / 1000)}K` : n.toLocaleString('en-PH'));

/** A clean axis top above `max`: 1, 2 or 5 times a power of ten. */
const niceMax = (max) => {
  if (max <= 0) return 1;
  const power = 10 ** Math.floor(Math.log10(max));
  return [1, 2, 5, 10].map((m) => m * power).find((v) => v >= max);
};

/** Single-series columns with a hover/focus tooltip and a value on the tallest bar. */
const MonthlyChart = ({ months, measure }) => {
  const values = months.map((m) => m[measure]);
  const top = niceMax(Math.max(...values));
  const format = measure === 'earnings' ? peso : (v) => `${v} job${v === 1 ? '' : 's'}`;
  const peak = values.indexOf(Math.max(...values));
  const ticks = [top, top / 2];

  return (
    <div className="pv-chart">
      <div className="pv-plot">
        {ticks.map((t) => (
          <div key={t} className="pv-gridline" style={{ bottom: `calc((100% - 1.25rem) * ${(t / top) * 0.9})` }}>
            <span>{measure === 'earnings' ? `₱${compact(t)}` : compact(t)}</span>
          </div>
        ))}
        {months.map((m, i) => (
          <div key={m.month} className="pv-col" tabIndex={0} aria-label={`${m.label}: ${format(m[measure])}`}>
            <span className="pv-col-tip">{m.label}: {peso(m.earnings)} · {m.jobs} job{m.jobs === 1 ? '' : 's'}</span>
            {i === peak && values[i] > 0 && <span className="pv-col-value">{measure === 'earnings' ? peso(values[i]) : values[i]}</span>}
            <div className="pv-col-bar" style={{ height: `${(values[i] / top) * 90}%` }}></div>
          </div>
        ))}
      </div>
      <div className="pv-axis">
        {months.map((m) => <span key={m.month}>{m.label.split(' ')[0]}</span>)}
      </div>
    </div>
  );
};

/** How the provider's business is doing: requests and outcomes, earnings by month, services and ratings. */
const ProviderAnalytics = () => {
  const [range, setRange] = useState('30d');
  const [measure, setMeasure] = useState('earnings');
  const [asTable, setAsTable] = useState(false);
  const [result, setResult] = useState({ key: null, data: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get('/provider/analytics', { params: { range } })
      .then(({ data }) => { if (!cancelled) setResult({ key: range, data: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult({ key: range, data: null, error: getErrorMessage(err, 'Could not load analytics.') }); });
    return () => { cancelled = true; };
  }, [range]);

  const data = result.data;
  const t = data?.totals;
  const rangeLabel = RANGES.find((r) => r.id === range).label;
  const ratingMax = data ? Math.max(1, ...Object.values(data.ratings.breakdown)) : 1;
  const percent = (v) => (v === null || v === undefined ? '—' : `${v}%`);

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Performance</span>
            <i className="bi bi-chevron-right"></i>
            <span>Analytics</span>
          </div>
          <h1 className="page-title">Business Analytics</h1>
          <p className="page-subtitle">Earnings are your price on completed jobs (without LingkodHub&apos;s fee), by job date</p>
        </div>
        <div className="header-actions-right">
          <div className="pv-range" role="group" aria-label="Period">
            {RANGES.map((r) => (
              <button key={r.id} type="button" className={range === r.id ? 'active' : ''} onClick={() => setRange(r.id)}>{r.label}</button>
            ))}
          </div>
        </div>
      </div>

      {result.error && <div className="pv-alert pv-alert-danger">{result.error}</div>}
      {!data && !result.error && <div className="pv-loading">Loading…</div>}

      {data && (
        <div style={{ opacity: result.key !== range ? 0.6 : 1 }}>
          <div className="pv-stats">
            <div className="pv-stat">
              <div className="pv-stat-label">Earnings, last {rangeLabel}</div>
              <div className="pv-stat-value">{peso(t.earnings)}</div>
              <div className="pv-stat-note">{t.completedJobs} completed · {peso(t.averageJobValue)} per job</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Requests received</div>
              <div className="pv-stat-value">{t.requests}</div>
              <div className="pv-stat-note">{t.accepted} accepted · {t.declined} declined · {t.expired} unanswered</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Acceptance rate</div>
              <div className="pv-stat-value">{percent(t.acceptRate)}</div>
              <div className="pv-stat-note">Of the requests you answered or let expire</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Completion rate</div>
              <div className="pv-stat-value">{percent(t.completionRate)}</div>
              <div className="pv-stat-note">Of accepted jobs that are over</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Customers</div>
              <div className="pv-stat-value">{t.customers}</div>
              <div className="pv-stat-note">{t.repeatCustomers} came back for another job</div>
            </div>
          </div>

          <section className="pv-card">
            <div className="pv-card-head">
              <div>
                <h2><i className="bi bi-bar-chart"></i> Last six months</h2>
                <p className="pv-card-sub">{measure === 'earnings' ? 'Earnings' : 'Completed jobs'} per month</p>
              </div>
              <div style={{ display: 'flex', gap: '0.75rem', alignItems: 'center' }}>
                <div className="pv-range" role="group" aria-label="Measure">
                  <button type="button" className={measure === 'earnings' ? 'active' : ''} onClick={() => setMeasure('earnings')}>Earnings</button>
                  <button type="button" className={measure === 'jobs' ? 'active' : ''} onClick={() => setMeasure('jobs')}>Jobs</button>
                </div>
                <button type="button" className="pv-link" onClick={() => setAsTable(!asTable)}>{asTable ? 'Show chart' : 'Show as table'}</button>
              </div>
            </div>
            {asTable ? (
              <table className="pv-table">
                <thead><tr><th>Month</th><th className="pv-num">Completed jobs</th><th className="pv-num">Earnings</th></tr></thead>
                <tbody>
                  {data.monthly.map((m) => (
                    <tr key={m.month}><td>{m.label}</td><td className="pv-num">{m.jobs}</td><td className="pv-num">{peso(m.earnings)}</td></tr>
                  ))}
                </tbody>
              </table>
            ) : data.monthly.every((m) => m.jobs === 0) ? (
              <p className="pv-empty">No completed jobs in the last six months yet.</p>
            ) : (
              <MonthlyChart months={data.monthly} measure={measure} />
            )}
          </section>

          <div className="pv-grid-2">
            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-tools"></i> Services</h2>
                  <p className="pv-card-sub">Completed jobs in the last {rangeLabel}, most earned first</p>
                </div>
              </div>
              {data.services.length === 0 ? <p className="pv-empty">No completed jobs in this period.</p> : (
                <table className="pv-table">
                  <thead><tr><th>Service</th><th className="pv-num">Jobs</th><th className="pv-num">Earnings</th><th className="pv-num">Rating</th></tr></thead>
                  <tbody>
                    {data.services.map((s) => (
                      <tr key={s.name}>
                        <td><i className={`bi ${s.icon || 'bi-tools'} me-1`} style={{ color: '#2563eb' }}></i>{s.name}</td>
                        <td className="pv-num">{s.jobs}</td>
                        <td className="pv-num">{peso(s.earnings)}</td>
                        <td className="pv-num">{s.averageRating ? `${s.averageRating} ★` : '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </section>

            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-star"></i> Ratings</h2>
                  <p className="pv-card-sub">
                    {data.ratings.total > 0
                      ? `${formatRating(data.ratings.average)} average from ${data.ratings.total} review${data.ratings.total === 1 ? '' : 's'} (all time)`
                      : 'No reviews yet'}
                  </p>
                </div>
              </div>
              <div className="pv-hbars">
                {[5, 4, 3, 2, 1].map((stars) => {
                  const count = data.ratings.breakdown[stars] ?? 0;
                  return (
                    <div key={stars} className="pv-hbar" title={`${stars} stars: ${count}`}>
                      <span>{stars} ★</span>
                      <div className="pv-hbar-track"><div className="pv-hbar-fill" style={{ width: `${(count / ratingMax) * 100}%` }}></div></div>
                      <span className="pv-hbar-value">{count}</span>
                    </div>
                  );
                })}
              </div>
              <div className="pv-hint" style={{ marginTop: '1rem' }}>
                Cancelled by residents: {t.cancelledByResident} · by you: {t.cancelledByYou}
                {t.lateCancellationsByYou > 0 && ` (${t.lateCancellationsByYou} late)`} · no-shows: {t.noShows}
              </div>
            </section>
          </div>
        </div>
      )}
    </ProviderLayout>
  );
};

export default ProviderAnalytics;
