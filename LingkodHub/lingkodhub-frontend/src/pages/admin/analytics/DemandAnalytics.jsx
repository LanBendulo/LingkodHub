import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import api, { getErrorMessage } from '../../../api/client';
import ColumnChart from '../../../components/charts/ColumnChart';
import { formatRating, peso } from '../../../utils/providers';
import { formatPeriod } from '../../../utils/reportPeriods';
import '../../../styles/page-base.css'; // page header styles shared by the admin pages
import '../../../styles/data-tables.css';
import '../../../styles/cards-and-charts.css';
// No longer used on this page, but all CSS is bundled globally and the provider directory, provider cards,
// Provider Management and provider sign-up pages pick up .provider-name, .category-header and others from it.
import '../../../styles/legacy-shared.css';

const RANGES = [
  { id: '30d', label: '30 days', days: 30 },
  { id: '90d', label: '90 days', days: 90 },
  { id: '12m', label: '12 months', days: 365 },
];

const requestsText = (n) => `${n} request${n === 1 ? '' : 's'}`;

/** 7 -> "7 min", 125 -> "2 h 5 min", 1500 -> "1 d 1 h". */
const duration = (minutes) => {
  if (minutes === null || minutes === undefined) return '—';
  if (minutes < 1) return 'under 1 min';
  if (minutes < 60) return `${minutes} min`;
  if (minutes < 60 * 24) return `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`;
  const hours = Math.round(minutes / 60);
  return `${Math.floor(hours / 24)} d${hours % 24 ? ` ${hours % 24} h` : ''}`;
};

const NoneBadge = () => (
  <span className="pv-badge" style={{ color: '#991b1b', background: '#fee2e2' }}>
    <i className="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>None
  </span>
);

/** Short findings worked out from the figures (no guesses: each one names the numbers behind it). */
const findings = (data) => {
  const list = [];
  const s = data.summary;
  if (s.requests === 0) return list;

  const top = data.categories[0];
  if (top) list.push({ icon: 'bi-pie-chart', text: `${top.name} makes up ${top.share}% of requests (${requestsText(top.requests)}).` });

  const gaps = data.barangays.filter((b) => b.providers === 0);
  if (gaps.length) {
    const names = gaps.slice(0, 3).map((b) => b.name).join(', ');
    list.push({
      icon: 'bi-geo-alt', warn: true,
      text: `${gaps.length} barangay${gaps.length === 1 ? '' : 's'} had requests but no provider serves ${gaps.length === 1 ? 'it' : 'them'}: ${names}${gaps.length > 3 ? ', …' : ''}.`,
    });
  }
  const unserved = data.services.filter((x) => x.requests > 0 && x.providers === 0);
  if (unserved.length) {
    list.push({
      icon: 'bi-tools', warn: true,
      text: `No listed provider offers ${unserved.slice(0, 3).map((x) => x.name).join(', ')}${unserved.length > 3 ? ', …' : ''} any more, though residents asked for ${unserved.length === 1 ? 'it' : 'them'}.`,
    });
  }
  const struggling = data.services.filter((x) => x.requests >= 3 && x.unansweredRate >= 50);
  if (struggling.length) {
    const x = struggling[0];
    list.push({ icon: 'bi-hourglass-split', warn: true, text: `${x.unansweredRate}% of ${x.name} requests were declined or expired: providers may be too few or too busy.` });
  }

  const busiestDay = [...data.timing.weekdays].sort((a, b) => b.requests - a.requests)[0];
  const busiestHour = [...data.timing.hours].sort((a, b) => b.requests - a.requests)[0];
  if (busiestDay?.requests > 0) {
    list.push({ icon: 'bi-calendar-week', text: `Residents most often want work done on ${busiestDay.name}s (${requestsText(busiestDay.requests)}), most often at ${busiestHour.label}.` });
  }
  list.push({
    icon: 'bi-map',
    text: `${data.coverage.served} of ${data.coverage.barangays} barangays ${data.coverage.served === 1 ? 'has' : 'have'} at least one listed provider; ${data.coverage.unserved} ${data.coverage.unserved === 1 ? 'has' : 'have'} none.`,
    warn: data.coverage.unserved > data.coverage.served,
  });
  return list;
};

const ChartCard = ({ id, icon, title, sub, columns, rows, chart }) => {
  const [asTable, setAsTable] = useState(false);
  return (
    <section className="pv-card" aria-labelledby={id}>
      <div className="pv-card-head">
        <div>
          <h2 id={id}><i className={`bi ${icon}`}></i> {title}</h2>
          <p className="pv-card-sub">{sub}</p>
        </div>
        <button type="button" className="pv-link" onClick={() => setAsTable(!asTable)}>{asTable ? 'Show chart' : 'Show as table'}</button>
      </div>
      {asTable ? (
        <table className="pv-table">
          <thead><tr>{columns.map((c, i) => <th key={c} className={i ? 'pv-num' : undefined}>{c}</th>)}</tr></thead>
          <tbody>{rows.map((r) => <tr key={r[0]}>{r.map((v, i) => <td key={i} className={i ? 'pv-num' : undefined}>{v}</td>)}</tr>)}</tbody>
        </table>
      ) : chart}
    </section>
  );
};

/** Admin Demand Analytics: what residents ask for, where and when, and where demand outruns supply. */
const DemandAnalytics = () => {
  const [range, setRange] = useState('30d');
  const [allBarangays, setAllBarangays] = useState(false);
  const [result, setResult] = useState({ key: null, data: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get('/admin/demand', { params: { range } })
      .then(({ data }) => { if (!cancelled) setResult({ key: range, data: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setResult({ key: range, data: null, error: getErrorMessage(err, 'Could not load demand analytics.') }); });
    return () => { cancelled = true; };
  }, [range]);

  const data = result.data;
  const s = data?.summary;
  const r = RANGES.find((x) => x.id === range);
  const change = data && data.previous.requests > 0
    ? Math.round(((s.requests - data.previous.requests) / data.previous.requests) * 100)
    : null;
  const barangays = data ? (allBarangays ? data.barangays : data.barangays.slice(0, 10)) : [];
  const maxShare = data ? Math.max(...data.categories.map((c) => c.share ?? 0), 1) : 1;
  const found = data ? findings(data) : [];

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Dashboard</span>
            <i className="bi bi-chevron-right" style={{ fontSize: '0.7rem', margin: '0 0.25rem' }}></i>
            <span>Demand Analytics</span>
          </div>
          <h1 className="page-title">Demand Analytics</h1>
          <p className="page-subtitle">
            What residents ask for, where and when, and where demand outruns the providers available
            {data && ` · ${formatPeriod(data.from, data.to)}`}
          </p>
        </div>
        <div className="header-actions-right">
          <div className="pv-range" role="group" aria-label="Period">
            {RANGES.map((x) => (
              <button key={x.id} type="button" className={range === x.id ? 'active' : ''} onClick={() => setRange(x.id)}>{x.label}</button>
            ))}
          </div>
        </div>
      </div>

      {result.error && <div className="pv-alert pv-alert-danger">{result.error}</div>}
      {!data && !result.error && <div className="pv-loading">Loading…</div>}

      {data && (
        <div style={{ opacity: result.key === range ? 1 : 0.6 }}>
          <div className="pv-stats">
            <div className="pv-stat">
              <div className="pv-stat-label">Requests, last {r.label}</div>
              <div className="pv-stat-value">{s.requests}</div>
              <div className="pv-stat-note">
                {change === null
                  ? `None in the ${r.label} before`
                  : `${change >= 0 ? '▲' : '▼'} ${Math.abs(change)}% vs the ${r.label} before (${data.previous.requests})`}
              </div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Became completed jobs</div>
              <div className="pv-stat-value">{s.completionRate !== null ? `${s.completionRate}%` : '—'}</div>
              <div className="pv-stat-note">{s.completedRequests} of {s.requests} requests so far</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Declined or expired</div>
              <div className="pv-stat-value">{s.unansweredRate !== null ? `${s.unansweredRate}%` : '—'}</div>
              <div className="pv-stat-note">{requestsText(s.unanswered)} nobody took · {s.cancelled} cancelled</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Typical response time</div>
              <div className="pv-stat-value">{duration(s.medianResponseMinutes)}</div>
              <div className="pv-stat-note">Median time to accept or decline</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Resident rating</div>
              <div className="pv-stat-value">{s.averageRating !== null ? `${s.averageRating.toFixed(1)} ★` : '—'}</div>
              <div className="pv-stat-note">{s.reviews} review{s.reviews === 1 ? '' : 's'} in this period</div>
            </div>
          </div>

          {found.length > 0 && (
            <section className="pv-card" aria-labelledby="da-findings">
              <div className="pv-card-head"><div><h2 id="da-findings"><i className="bi bi-lightbulb"></i> Key findings</h2></div></div>
              <ul style={{ listStyle: 'none', margin: 0, padding: 0, display: 'flex', flexDirection: 'column', gap: '0.5rem' }}>
                {found.map((f) => (
                  <li key={f.text} style={{ display: 'flex', gap: '0.625rem', fontSize: '0.875rem', color: '#334155' }}>
                    <i className={`bi ${f.warn ? 'bi-exclamation-triangle-fill' : f.icon}`} style={{ color: f.warn ? '#b45309' : '#2563eb', marginTop: '0.125rem' }} aria-hidden="true"></i>
                    <span>{f.warn && <span className="visually-hidden">Attention: </span>}{f.text}</span>
                  </li>
                ))}
              </ul>
            </section>
          )}

          <div className="pv-grid-2">
            <section className="pv-card" aria-labelledby="da-categories">
              <div className="pv-card-head">
                <div>
                  <h2 id="da-categories"><i className="bi bi-grid"></i> Requests by category</h2>
                  <p className="pv-card-sub">Share of all requests, last {r.label}</p>
                </div>
              </div>
              {data.categories.length === 0 ? <p className="pv-hint">No requests in this period.</p> : (
                <div className="pv-hbars">
                  {data.categories.map((c) => (
                    <div key={c.name} className="pv-hbar" style={{ gridTemplateColumns: 'minmax(6rem, 10rem) 1fr 6.5rem' }}>
                      <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                        <i className={`${c.icon} me-1`} style={{ color: '#2563eb' }} aria-hidden="true"></i>{c.name}
                      </span>
                      <div className="pv-hbar-track" role="img" aria-label={`${c.name}: ${c.share}% of requests`}>
                        <div className="pv-hbar-fill" style={{ width: `${((c.share ?? 0) / maxShare) * 100}%` }}></div>
                      </div>
                      <span className="pv-hbar-value">{c.share}% · {c.requests}</span>
                    </div>
                  ))}
                </div>
              )}
            </section>

            <section className="pv-card" aria-labelledby="da-providers">
              <div className="pv-card-head">
                <div>
                  <h2 id="da-providers"><i className="bi bi-trophy"></i> Busiest providers</h2>
                  <p className="pv-card-sub">By jobs completed, last {r.label}</p>
                </div>
                <Link to="/admin/providers" className="pv-link">Provider Management <i className="bi bi-arrow-right"></i></Link>
              </div>
              {data.providers.length === 0 ? <p className="pv-hint">No provider activity in this period.</p> : (
                <table className="pv-table">
                  <thead><tr><th>Provider</th><th className="pv-num">Requests</th><th className="pv-num">Completed</th><th className="pv-num">Rating</th></tr></thead>
                  <tbody>
                    {data.providers.map((p) => (
                      <tr key={p.id}>
                        <td>{p.businessName}<div className="pv-hint" style={{ marginTop: 0 }}>{p.barangay}</div></td>
                        <td className="pv-num">{p.requests}</td>
                        <td className="pv-num">{p.completed}</td>
                        <td className="pv-num">{p.rating !== null ? `${formatRating(p.rating)} (${p.reviews})` : '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </section>
          </div>

          <div className="pv-grid-2">
            <ChartCard
              id="da-weekdays" icon="bi-calendar-week" title="Which days residents want"
              sub={`Requests by the day of the job, last ${r.label}`}
              columns={['Day', 'Requests']}
              rows={data.timing.weekdays.map((d) => [d.name, d.requests])}
              chart={<ColumnChart points={data.timing.weekdays.map((d) => ({ key: d.day, label: d.name, axis: d.short, value: d.requests }))} format={requestsText} counts />}
            />
            <ChartCard
              id="da-hours" icon="bi-clock" title="Which times residents want"
              sub={`Requests by the start time of the job, last ${r.label}`}
              columns={['Start time', 'Requests']}
              rows={data.timing.hours.map((h) => [h.label, h.requests])}
              chart={<ColumnChart points={data.timing.hours.map((h, i) => ({ key: h.hour, label: h.label, axis: i % 2 === 0 ? h.label : '', value: h.requests }))} format={requestsText} counts />}
            />
          </div>

          <section className="pv-card" aria-labelledby="da-services">
            <div className="pv-card-head">
              <div>
                <h2 id="da-services"><i className="bi bi-tools"></i> Services residents asked for</h2>
                <p className="pv-card-sub">Requests in the last {r.label} and what became of them. Providers = listed providers offering it now.</p>
              </div>
              <Link to="/admin/reports" className="pv-link">Download in Reports <i className="bi bi-arrow-right"></i></Link>
            </div>
            {data.services.length === 0 ? <p className="pv-hint">No requests in this period.</p> : (
              <div style={{ overflowX: 'auto' }}>
                <table className="pv-table">
                  <thead><tr><th>Service</th><th className="pv-num">Requests</th><th className="pv-num">Completed</th><th className="pv-num">Declined or expired</th><th className="pv-num">Cancelled</th><th className="pv-num">Providers</th></tr></thead>
                  <tbody>
                    {data.services.map((x) => (
                      <tr key={x.id}>
                        <td><i className={`${x.icon} me-1`} style={{ color: '#2563eb' }} aria-hidden="true"></i>{x.name}<div className="pv-hint" style={{ marginTop: 0 }}>{x.category}</div></td>
                        <td className="pv-num">{x.requests}</td>
                        <td className="pv-num">{x.completed}</td>
                        <td className="pv-num">{x.unanswered}{x.unanswered > 0 && <span className="pv-hint"> ({x.unansweredRate}%)</span>}</td>
                        <td className="pv-num">{x.cancelled}</td>
                        <td className="pv-num">{x.providers === 0 ? <NoneBadge /> : x.providers}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>

          <section className="pv-card" aria-labelledby="da-barangays">
            <div className="pv-card-head">
              <div>
                <h2 id="da-barangays"><i className="bi bi-geo-alt"></i> Where requests come from</h2>
                <p className="pv-card-sub">
                  Barangays with requests in the last {r.label}. Few providers and many declined or expired requests mean demand is outrunning supply.
                </p>
              </div>
            </div>
            {data.barangays.length === 0 ? <p className="pv-hint">No requests in this period.</p> : (
              <>
                <div style={{ overflowX: 'auto' }}>
                  <table className="pv-table">
                    <thead><tr><th>Barangay</th><th className="pv-num">Requests</th><th className="pv-num">Completed</th><th className="pv-num">Declined or expired</th><th className="pv-num">Providers serving</th></tr></thead>
                    <tbody>
                      {barangays.map((b) => (
                        <tr key={b.id}>
                          <td>{b.name}<div className="pv-hint" style={{ marginTop: 0 }}>{b.district}</div></td>
                          <td className="pv-num">{b.requests}</td>
                          <td className="pv-num">{b.completed}</td>
                          <td className="pv-num">{b.unanswered}{b.unanswered > 0 && <span className="pv-hint"> ({b.unansweredRate}%)</span>}</td>
                          <td className="pv-num">{b.providers === 0 ? <NoneBadge /> : b.providers}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {data.barangays.length > 10 && (
                  <button type="button" className="pv-link" style={{ marginTop: '0.75rem' }} onClick={() => setAllBarangays(!allBarangays)}>
                    {allBarangays ? 'Show the top 10' : `Show all ${data.barangays.length} barangays`}
                  </button>
                )}
              </>
            )}
          </section>

          <ChartCard
            id="da-monthly" icon="bi-bar-chart" title="Last 12 months"
            sub="Requests per month (by the day residents asked). The table adds completed jobs and money by job date."
            columns={['Month', 'Requests', 'Declined or expired', 'Cancelled', 'Completed', 'Paid by residents', 'Platform fees']}
            rows={data.monthly.map((m) => [m.label, m.requests, m.unanswered, m.cancelled, m.completed, peso(m.paidByResidents), peso(m.platformFees)])}
            chart={<ColumnChart points={data.monthly.map((m) => ({ key: m.month, label: m.label, axis: m.short, value: m.requests }))} format={requestsText} counts />}
          />
        </div>
      )}
    </AdminLayout>
  );
};

export default DemandAnalytics;
