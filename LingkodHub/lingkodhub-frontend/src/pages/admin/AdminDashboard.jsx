import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import AdminLayout from '../../layouts/AdminLayout';
import api, { getErrorMessage } from '../../api/client';
import ColumnChart from '../../components/charts/ColumnChart';
import { formatDateTime, statusMeta } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import '../../styles/page-base.css'; // page header styles shared by the admin pages
import '../../styles/data-tables.css';
import '../../styles/cards-and-charts.css';

const RANGES = [
  { id: '7d', label: '7 days' },
  { id: '30d', label: '30 days' },
  { id: '90d', label: '90 days' },
];

const ATTENTION = [
  { key: 'applications', label: 'Provider applications', note: 'to review', to: '/admin/providers', icon: 'bi-person-badge' },
  { key: 'payments', label: 'E-wallet payments', note: 'to verify', to: '/admin/payments', icon: 'bi-wallet2' },
  { key: 'refunds', label: 'Refunds', note: 'to send back', to: '/admin/payments?tab=refunds', icon: 'bi-arrow-counterclockwise' },
  { key: 'disputes', label: 'Reported problems', note: 'to resolve', to: '/admin/disputes', icon: 'bi-flag' },
  { key: 'requests', label: 'Provider requests', note: 'to answer', to: '/admin/requests', icon: 'bi-inbox' },
];

const BY = { resident: 'resident', provider: 'provider', admin: 'admin', system: 'LingkodHub' };

const timeAgo = (iso) => {
  const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
  if (minutes < 1) return 'just now';
  if (minutes < 60) return `${minutes} min ago`;
  if (minutes < 60 * 24) return `${Math.round(minutes / 60)} h ago`;
  return formatDateTime(iso);
};

/** The admin home: what needs an admin now, how demand and bookings are going, and where demand outruns supply. */
const AdminDashboard = () => {
  const [range, setRange] = useState('30d');
  const [asTable, setAsTable] = useState(false);
  const [result, setResult] = useState({ key: null, data: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get('/admin/dashboard', { params: { range } })
      .then(({ data }) => { if (!cancelled) setResult({ key: range, data: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult({ key: range, data: null, error: getErrorMessage(err, 'Could not load the dashboard.') }); });
    return () => { cancelled = true; };
  }, [range]);

  const data = result.data;
  const p = data?.period;
  const rangeLabel = RANGES.find((r) => r.id === range).label;
  const weekly = range === '90d';
  const waiting = data ? ATTENTION.filter((a) => data.attention[a.key] > 0) : [];

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Dashboard</span>
          </div>
          <h1 className="page-title">Dashboard</h1>
          <p className="page-subtitle">Home-service demand and bookings across Davao City</p>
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
        <div style={{ opacity: result.key === range ? 1 : 0.6 }}>
          <section className="pv-card" aria-labelledby="ad-attention">
            <div className="pv-card-head">
              <div>
                <h2 id="ad-attention"><i className="bi bi-bell"></i> Needs attention</h2>
                <p className="pv-card-sub">{waiting.length ? 'Waiting on an admin' : 'Nothing is waiting on an admin right now.'}</p>
              </div>
            </div>
            <div className="pv-stats" style={{ marginBottom: 0 }}>
              {ATTENTION.map((a) => (
                <Link key={a.key} to={a.to} className="pv-stat" style={{ textDecoration: 'none', borderColor: data.attention[a.key] > 0 ? '#fcd34d' : undefined }}>
                  <div className="pv-stat-label"><i className={`bi ${a.icon} me-1`}></i>{a.label}</div>
                  <div className="pv-stat-value" style={{ color: '#0f172a' }}>{data.attention[a.key]}</div>
                  <div className="pv-stat-note">{a.note}</div>
                </Link>
              ))}
            </div>
          </section>

          <div className="pv-stats">
            <div className="pv-stat">
              <div className="pv-stat-label">Requests, last {rangeLabel}</div>
              <div className="pv-stat-value">{p.requests}</div>
              <div className="pv-stat-note">
                {p.unanswered} declined or expired{p.unansweredRate !== null ? ` (${p.unansweredRate}%)` : ''} · {p.cancelled} cancelled
              </div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Completed jobs</div>
              <div className="pv-stat-value">{p.completed}</div>
              <div className="pv-stat-note">{peso(p.paidByResidents)} paid by residents</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Platform fees earned</div>
              <div className="pv-stat-value">{peso(p.platformFees)}</div>
              <div className="pv-stat-note">On completed jobs</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Active bookings</div>
              <div className="pv-stat-value">{data.totals.activeBookings}</div>
              <div className="pv-stat-note">{data.totals.bookingsToday} scheduled today</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Community</div>
              <div className="pv-stat-value">{data.totals.residents + data.totals.providers}</div>
              <div className="pv-stat-note">
                {data.totals.residents} residents · {data.totals.providers} listed providers
                {p.newResidents + p.newProviders > 0 && ` · ${p.newResidents + p.newProviders} new`}
              </div>
            </div>
          </div>

          <section className="pv-card">
            <div className="pv-card-head">
              <div>
                <h2><i className="bi bi-bar-chart"></i> Requests per {weekly ? 'week' : 'day'}</h2>
                <p className="pv-card-sub">Booking requests made by residents, last {rangeLabel}</p>
              </div>
              <button type="button" className="pv-link" onClick={() => setAsTable(!asTable)}>{asTable ? 'Show chart' : 'Show as table'}</button>
            </div>
            {asTable ? (
              <table className="pv-table">
                <thead><tr><th>{weekly ? 'Week' : 'Day'}</th><th className="pv-num">Requests</th></tr></thead>
                <tbody>{data.series.map((s) => <tr key={s.start}><td>{s.label}</td><td className="pv-num">{s.requests}</td></tr>)}</tbody>
              </table>
            ) : (
              <ColumnChart
                points={data.series.map((s, i) => ({
                  key: s.start,
                  label: s.label,
                  // Every bar is labelled for 7 days and weekly views; every 5th day for 30 days.
                  axis: data.series.length > 16 && i % 5 !== 0 ? '' : s.short,
                  value: s.requests,
                }))}
                format={(v) => `${v} request${v === 1 ? '' : 's'}`}
                counts
              />
            )}
          </section>

          <div className="pv-grid-2">
            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-tools"></i> Most requested services</h2>
                  <p className="pv-card-sub">Last {rangeLabel}</p>
                </div>
                <Link to="/admin/analytics" className="pv-link">Demand Analytics <i className="bi bi-arrow-right"></i></Link>
              </div>
              {data.services.length === 0 ? <p className="pv-hint">No requests in this period.</p> : (
                <table className="pv-table">
                  <thead><tr><th>Service</th><th className="pv-num">Requests</th><th className="pv-num">Completed</th></tr></thead>
                  <tbody>
                    {data.services.map((s) => (
                      <tr key={s.id}>
                        <td><i className={`${s.icon} me-1`} style={{ color: '#2563eb' }} aria-hidden="true"></i>{s.name}<div className="pv-hint" style={{ marginTop: 0 }}>{s.category}</div></td>
                        <td className="pv-num">{s.requests}</td>
                        <td className="pv-num">{s.completed}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </section>

            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-geo-alt"></i> Barangays with the most requests</h2>
                  <p className="pv-card-sub">Unanswered = declined or expired. Few providers and many unanswered requests mean demand is outrunning supply.</p>
                </div>
              </div>
              {data.barangays.length === 0 ? <p className="pv-hint">No requests in this period.</p> : (
                <table className="pv-table">
                  <thead><tr><th>Barangay</th><th className="pv-num">Requests</th><th className="pv-num">Unanswered</th><th className="pv-num">Providers</th></tr></thead>
                  <tbody>
                    {data.barangays.map((b) => (
                      <tr key={b.id}>
                        <td>{b.name}<div className="pv-hint" style={{ marginTop: 0 }}>{b.district}</div></td>
                        <td className="pv-num">{b.requests}</td>
                        <td className="pv-num">{b.unanswered}</td>
                        <td className="pv-num">
                          {b.providers === 0
                            ? <span className="pv-badge" style={{ color: '#991b1b', background: '#fee2e2' }}><i className="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>None</span>
                            : b.providers}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </section>
          </div>

          <div className="pv-grid-2">
            <section className="pv-card">
              <div className="pv-card-head">
                <div><h2><i className="bi bi-clock-history"></i> Recent activity</h2></div>
                <Link to="/admin/bookings" className="pv-link">Booking Monitoring <i className="bi bi-arrow-right"></i></Link>
              </div>
              {data.activity.length === 0 ? <p className="pv-hint">Nothing yet.</p> : (
                <ul style={{ listStyle: 'none', margin: 0, padding: 0, display: 'flex', flexDirection: 'column', gap: '0.625rem' }}>
                  {data.activity.map((a, i) => {
                    const badge = a.type === 'booking' ? statusMeta(a.status) : null;
                    return (
                      <li key={`${a.type}-${a.at}-${i}`} style={{ display: 'flex', gap: '0.625rem', alignItems: 'flex-start', fontSize: '0.875rem' }}>
                        <i className={`bi ${a.type === 'booking' ? badge.icon : 'bi-shield-check'}`} style={{ color: '#64748b', marginTop: '0.125rem' }} aria-hidden="true"></i>
                        <div style={{ flex: 1, minWidth: 0 }}>
                          {a.type === 'booking' ? (
                            <>
                              <strong>{a.reference}</strong> {a.title} in {a.detail}: <span style={{ color: badge.color, fontWeight: 600 }}>{badge.label.toLowerCase()}</span>
                              <span className="pv-hint"> by {BY[a.by] ?? a.by}</span>
                            </>
                          ) : (
                            <>{a.title} <span className="pv-hint">({a.by})</span></>
                          )}
                        </div>
                        <span className="pv-hint" style={{ marginTop: 0, whiteSpace: 'nowrap' }}>{timeAgo(a.at)}</span>
                      </li>
                    );
                  })}
                </ul>
              )}
            </section>

            <section className="pv-card">
              <div className="pv-card-head"><div><h2><i className="bi bi-lightning"></i> Quick links</h2></div></div>
              <ul className="pv-jobs">
                {[
                  ['/admin/providers', 'bi-briefcase', 'Provider Management', 'Review applications and listed providers'],
                  ['/admin/users', 'bi-people', 'User Management', 'Suspend, archive or restore accounts'],
                  ['/admin/bookings', 'bi-calendar-check', 'Booking Monitoring', 'Every booking and its history'],
                  ['/admin/payments', 'bi-wallet2', 'Payments', 'Verify e-wallet payments, refunds and payouts'],
                ].map(([to, icon, title, note]) => (
                  <li key={to}>
                    <Link to={to} className="pv-job" style={{ textDecoration: 'none' }}>
                      <i className={`bi ${icon}`} style={{ fontSize: '1.25rem', color: '#2563eb' }} aria-hidden="true"></i>
                      <div className="pv-job-main">
                        <div className="pv-job-title">{title}</div>
                        <div className="pv-job-meta">{note}</div>
                      </div>
                      <i className="bi bi-chevron-right" aria-hidden="true"></i>
                    </Link>
                  </li>
                ))}
              </ul>
            </section>
          </div>
        </div>
      )}
    </AdminLayout>
  );
};

export default AdminDashboard;
