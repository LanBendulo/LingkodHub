import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import ProviderLayout from '../../layouts/ProviderLayout';
import JobList from '../../components/provider/JobList';
import api, { getErrorMessage } from '../../api/client';
import { formatRating, peso } from '../../utils/providers';
import './ProviderPages.css';
import '../../styles/cards-and-charts.css';

const RANGES = [
  { id: '7d', label: '7 days' },
  { id: '30d', label: '30 days' },
  { id: '90d', label: '90 days' },
];

/** The provider's day at a glance: requests to answer, today's jobs, what's next, and how the period went. */
const ProviderDashboard = () => {
  const [range, setRange] = useState('30d');
  const [result, setResult] = useState({ key: null, data: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get('/provider/dashboard', { params: { range } })
      .then(({ data }) => { if (!cancelled) setResult({ key: range, data: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult({ key: range, data: null, error: getErrorMessage(err, 'Could not load your dashboard.') }); });
    return () => { cancelled = true; };
  }, [range]);

  const data = result.data;
  const loading = result.key !== range;
  const rangeLabel = RANGES.find((r) => r.id === range).label;

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Dashboard</span>
          </div>
          <h1 className="page-title">Provider Overview</h1>
          <p className="page-subtitle">Your requests, today&apos;s jobs and how business is going</p>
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
        <div style={{ opacity: loading ? 0.6 : 1 }}>
          <div className="pv-stats">
            <Link to="/provider/requests" className="pv-stat">
              <div className="pv-stat-label"><i className="bi bi-inbox"></i> Requests to answer</div>
              <div className="pv-stat-value">{data.counts.pending}</div>
              <div className="pv-stat-note">{data.counts.pending ? 'Accept or decline before they expire' : 'All answered'}</div>
            </Link>
            <Link to="/provider/todays-schedule" className="pv-stat">
              <div className="pv-stat-label"><i className="bi bi-calendar-day"></i> Jobs today</div>
              <div className="pv-stat-value">{data.counts.today}</div>
              <div className="pv-stat-note">{data.counts.upcoming} accepted job{data.counts.upcoming === 1 ? '' : 's'} coming up</div>
            </Link>
            <Link to="/provider/earnings" className="pv-stat">
              <div className="pv-stat-label"><i className="bi bi-cash-stack"></i> Earned, last {rangeLabel}</div>
              <div className="pv-stat-value">{peso(data.period.earnings)}</div>
              <div className="pv-stat-note">{data.period.completedJobs} completed job{data.period.completedJobs === 1 ? '' : 's'}</div>
            </Link>
            <Link to="/provider/reviews" className="pv-stat">
              <div className="pv-stat-label"><i className="bi bi-star"></i> Rating</div>
              <div className="pv-stat-value">{formatRating(data.rating.average)}</div>
              <div className="pv-stat-note">{data.rating.total} review{data.rating.total === 1 ? '' : 's'}</div>
            </Link>
          </div>

          {(data.counts.inProgress > 0 || data.counts.awaitingConfirmation > 0 || data.balance < 0) && (
            <div className="pv-alert pv-alert-info">
              {data.counts.inProgress > 0 && <div><i className="bi bi-arrow-repeat me-1"></i> {data.counts.inProgress} job{data.counts.inProgress === 1 ? ' is' : 's are'} in progress. Add a finished-work photo, then mark it done.</div>}
              {data.counts.awaitingConfirmation > 0 && <div><i className="bi bi-clipboard-check me-1"></i> {data.counts.awaitingConfirmation} job{data.counts.awaitingConfirmation === 1 ? ' is' : 's are'} waiting for the resident to confirm.</div>}
              {data.balance < 0 && <div><i className="bi bi-wallet2 me-1"></i> You owe LingkodHub {peso(-data.balance)} in platform fees from cash jobs. <Link to="/provider/earnings">See earnings</Link></div>}
            </div>
          )}

          <div className="pv-grid-2">
            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-calendar-day"></i> Today</h2>
                  <p className="pv-card-sub">Your jobs for today, in order</p>
                </div>
                <Link to="/provider/todays-schedule" className="pv-link">Full schedule <i className="bi bi-arrow-right"></i></Link>
              </div>
              <JobList bookings={data.today} empty="No jobs today." />
            </section>

            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-inbox"></i> Requests to answer</h2>
                  <p className="pv-card-sub">Soonest first</p>
                </div>
                <Link to="/provider/requests" className="pv-link">All requests <i className="bi bi-arrow-right"></i></Link>
              </div>
              <JobList bookings={data.pendingRequests} showDate empty="No requests waiting for you." />
            </section>
          </div>

          <div className="pv-grid-2">
            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-calendar-week"></i> Coming up</h2>
                  <p className="pv-card-sub">Accepted jobs after today</p>
                </div>
                <Link to="/provider/requests" className="pv-link">All bookings <i className="bi bi-arrow-right"></i></Link>
              </div>
              <JobList bookings={data.upcoming} showDate empty="No accepted jobs coming up." />
            </section>

            <section className="pv-card">
              <div className="pv-card-head">
                <h2><i className="bi bi-lightning"></i> Quick links</h2>
              </div>
              <div className="pv-jobs">
                {[
                  ['/provider/schedule', 'bi-clock', 'Working hours & areas', 'When and where residents can book you'],
                  ['/provider/services', 'bi-tools', 'Services & prices', 'What you offer and what you charge'],
                  ['/provider/analytics', 'bi-graph-up', 'Analytics', `${data.period.requests} new request${data.period.requests === 1 ? '' : 's'} in the last ${rangeLabel}`],
                  ['/provider/profile', 'bi-person-badge', 'Business profile', 'What residents see about you'],
                ].map(([to, icon, title, note]) => (
                  <Link key={to} to={to} className="pv-job" style={{ textDecoration: 'none' }}>
                    <i className={`bi ${icon}`} style={{ fontSize: '1.25rem', color: '#2563eb' }}></i>
                    <div className="pv-job-main">
                      <div className="pv-job-title">{title}</div>
                      <div className="pv-job-meta">{note}</div>
                    </div>
                    <i className="bi bi-chevron-right" style={{ color: '#94a3b8' }}></i>
                  </Link>
                ))}
              </div>
            </section>
          </div>
        </div>
      )}
    </ProviderLayout>
  );
};

export default ProviderDashboard;
