import { useState } from 'react';
import AdminLayout from '../../../layouts/AdminLayout';
import api, { getErrorMessage } from '../../../api/client';
import { useAdminReport } from '../../../hooks/useAdminReport';
import JobTimesCard from './JobTimesCard';
import { statusMeta } from '../../../utils/bookings';
import { peso } from '../../../utils/providers';
import { REPORT_TYPES, daysBetween, formatPeriod, periodProblem, reportPresets } from '../../../utils/reportPeriods';
import '../../../styles/page-base.css'; // page header styles shared by the admin pages
import '../../../styles/data-tables.css';
import '../../../styles/cards-and-charts.css';

const pct = (part, whole) => (whole > 0 ? `${Math.round((part / whole) * 100)}%` : '—');

/** A failed blob download carries its JSON error message inside the blob. */
const blobError = async (err) => {
  const body = err.response?.data;
  if (body instanceof Blob) {
    try {
      return JSON.parse(await body.text()).message ?? getErrorMessage(err);
    } catch {
      return getErrorMessage(err);
    }
  }
  return getErrorMessage(err, 'Could not download the report.');
};

/** Admin Reports: pick a period, see its summary, download CSV files or open a printable summary. */
const Reports = () => {
  const presets = reportPresets();
  const [period, setPeriod] = useState({ preset: 'this-month', from: presets[0].from, to: presets[0].to });
  const [busy, setBusy] = useState(null);
  const [downloadError, setDownloadError] = useState('');
  const { data, error, loading } = useAdminReport(period.from, period.to);
  const valid = !periodProblem(period.from, period.to);
  const s = data?.summary;

  const choose = (preset) => {
    setPeriod({ preset: preset.id, from: preset.from, to: preset.to });
    setDownloadError('');
  };
  const setDate = (field, value) => {
    setPeriod((current) => ({ ...current, preset: 'custom', [field]: value }));
    setDownloadError('');
  };

  const download = async (type) => {
    setBusy(type);
    setDownloadError('');
    try {
      const response = await api.get(`/admin/reports/${type}.csv`, { params: { from: period.from, to: period.to }, responseType: 'blob' });
      const url = URL.createObjectURL(response.data);
      const link = document.createElement('a');
      link.href = url;
      link.download = `lingkodhub-${type}-${period.from}-to-${period.to}.csv`;
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (err) {
      setDownloadError(await blobError(err));
    } finally {
      setBusy(null);
    }
  };

  const statuses = data ? Object.entries(data.statuses) : [];
  const money = data?.money;

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Analytics</span>
            <i className="bi bi-chevron-right" style={{ fontSize: '0.7rem', margin: '0 0.25rem' }}></i>
            <span>Reports</span>
          </div>
          <h1 className="page-title">Reports</h1>
          <p className="page-subtitle">Download platform data as CSV files for Excel or Google Sheets, or print a summary</p>
        </div>
        <div className="header-actions-right">
          <a
            className={`btn btn-primary ${valid ? '' : 'disabled'}`}
            href={valid ? `/admin/reports/print?from=${period.from}&to=${period.to}` : undefined}
            target="_blank"
            rel="noreferrer"
            aria-disabled={!valid}
          >
            <i className="bi bi-printer me-2"></i>Printable summary
          </a>
        </div>
      </div>

      <section className="pv-card" aria-labelledby="rp-period">
        <div className="pv-card-head">
          <div>
            <h2 id="rp-period"><i className="bi bi-calendar-range"></i> Period</h2>
            <p className="pv-card-sub">
              {valid ? `${formatPeriod(period.from, period.to)} · ${daysBetween(period.from, period.to)} day${daysBetween(period.from, period.to) === 1 ? '' : 's'}` : 'Choose a period'}
            </p>
          </div>
        </div>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: '1rem', alignItems: 'flex-end' }}>
          <div className="pv-range" role="group" aria-label="Quick periods">
            {presets.map((preset) => (
              <button key={preset.id} type="button" className={period.preset === preset.id ? 'active' : ''} onClick={() => choose(preset)}>
                {preset.label}
              </button>
            ))}
          </div>
          <label style={{ fontSize: '0.8125rem', fontWeight: 600, color: '#475569' }}>
            From
            <input type="date" className="form-control" value={period.from} max={period.to || undefined} onChange={(e) => setDate('from', e.target.value)} />
          </label>
          <label style={{ fontSize: '0.8125rem', fontWeight: 600, color: '#475569' }}>
            To
            <input type="date" className="form-control" value={period.to} min={period.from || undefined} onChange={(e) => setDate('to', e.target.value)} />
          </label>
        </div>
        <p className="pv-hint" style={{ marginBottom: 0 }}>
          Requests count by the day residents asked; completed jobs and fees by the job date; payments by the day they were paid or refunded.
        </p>
      </section>

      {error && <div className="pv-alert pv-alert-danger" role="alert">{error}</div>}
      {loading && !data && <div className="pv-loading">Loading…</div>}

      {data && (
        <div style={{ opacity: loading ? 0.6 : 1 }}>
          <div className="pv-stats">
            <div className="pv-stat">
              <div className="pv-stat-label">Requests</div>
              <div className="pv-stat-value">{s.requests}</div>
              <div className="pv-stat-note">
                {s.unanswered} declined or expired{s.unansweredRate !== null ? ` (${s.unansweredRate}%)` : ''} · {s.cancelled} cancelled
              </div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Completed jobs</div>
              <div className="pv-stat-value">{s.completed}</div>
              <div className="pv-stat-note">{peso(s.paidByResidents)} paid by residents</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Platform fees earned</div>
              <div className="pv-stat-value">{peso(s.platformFees)}</div>
              <div className="pv-stat-note">On completed jobs</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">Payments received</div>
              <div className="pv-stat-value">{peso(money.receivedTotal)}</div>
              <div className="pv-stat-note">{money.refunds.count} refund{money.refunds.count === 1 ? '' : 's'} sent ({peso(money.refunds.amount)})</div>
            </div>
            <div className="pv-stat">
              <div className="pv-stat-label">New accounts</div>
              <div className="pv-stat-value">{s.newResidents + s.newProviders}</div>
              <div className="pv-stat-note">
                {s.newResidents} resident{s.newResidents === 1 ? '' : 's'} · {s.newProviders} provider{s.newProviders === 1 ? '' : 's'}
              </div>
            </div>
          </div>

          <section className="pv-card" aria-labelledby="rp-downloads">
            <div className="pv-card-head">
              <div>
                <h2 id="rp-downloads"><i className="bi bi-filetype-csv"></i> Download data</h2>
                <p className="pv-card-sub">CSV files for {formatPeriod(data.from, data.to)}. They open in Excel or Google Sheets.</p>
              </div>
            </div>
            {downloadError && <div className="pv-alert pv-alert-danger" role="alert">{downloadError}</div>}
            <ul className="pv-jobs">
              {REPORT_TYPES.map((report) => (
                <li key={report.id}>
                  <div className="pv-job">
                    <i className={`bi ${report.icon}`} style={{ fontSize: '1.25rem', color: '#2563eb' }} aria-hidden="true"></i>
                    <div className="pv-job-main">
                      <div className="pv-job-title">{report.title}</div>
                      <div className="pv-job-meta">{report.desc}</div>
                    </div>
                    <span className="pv-hint" style={{ marginTop: 0, whiteSpace: 'nowrap' }}>
                      {data.rows[report.id]} row{data.rows[report.id] === 1 ? '' : 's'}
                    </span>
                    <button
                      type="button"
                      className="btn btn-outline-primary btn-sm"
                      onClick={() => download(report.id)}
                      disabled={busy !== null || loading}
                      aria-label={`Download ${report.title} CSV`}
                    >
                      <i className="bi bi-download me-1"></i>{busy === report.id ? 'Preparing…' : 'CSV'}
                    </button>
                  </div>
                </li>
              ))}
            </ul>
          </section>

          <div className="pv-grid-2">
            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-signpost-split"></i> What became of the requests</h2>
                  <p className="pv-card-sub">Requests made in the period, by their status now</p>
                </div>
              </div>
              {statuses.length === 0 ? <p className="pv-hint">No requests in this period.</p> : (
                <table className="pv-table">
                  <thead><tr><th>Status</th><th className="pv-num">Requests</th><th className="pv-num">Share</th></tr></thead>
                  <tbody>
                    {statuses.map(([status, count]) => (
                      <tr key={status}>
                        <td><i className={`bi ${statusMeta(status).icon} me-2`} style={{ color: statusMeta(status).color }} aria-hidden="true"></i>{statusMeta(status).label}</td>
                        <td className="pv-num">{count}</td>
                        <td className="pv-num">{pct(count, s.requests)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </section>

            <section className="pv-card">
              <div className="pv-card-head">
                <div>
                  <h2><i className="bi bi-cash-coin"></i> Money</h2>
                  <p className="pv-card-sub">Payments by the day they were paid; refunds, payouts and remittances by the day recorded</p>
                </div>
              </div>
              <table className="pv-table">
                <tbody>
                  {money.received.map((m) => (
                    <tr key={m.method}><td>Received by {m.label}</td><td className="pv-num">{m.count}</td><td className="pv-num">{peso(m.amount)}</td></tr>
                  ))}
                  <tr><td>Refunds sent</td><td className="pv-num">{money.refunds.count}</td><td className="pv-num">{peso(money.refunds.amount)}</td></tr>
                  <tr><td>Payouts to providers</td><td className="pv-num">{money.payouts.count}</td><td className="pv-num">{peso(money.payouts.amount)}</td></tr>
                  <tr><td>Fees remitted by providers</td><td className="pv-num">{money.remittances.count}</td><td className="pv-num">{peso(money.remittances.amount)}</td></tr>
                </tbody>
              </table>
              <p className="pv-hint" style={{ marginBottom: 0 }}>
                Right now: {money.now.toVerify.count} e-wallet payment{money.now.toVerify.count === 1 ? '' : 's'} to verify ({peso(money.now.toVerify.amount)}),
                {' '}{money.now.refundDue.count} refund{money.now.refundDue.count === 1 ? '' : 's'} due ({peso(money.now.refundDue.amount)}).
              </p>
            </section>
          </div>
        </div>
      )}

      <JobTimesCard />
    </AdminLayout>
  );
};

export default Reports;
