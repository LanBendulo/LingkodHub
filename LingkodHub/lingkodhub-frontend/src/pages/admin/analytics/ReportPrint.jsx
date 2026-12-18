import { useSearchParams } from 'react-router-dom';
import { useAdminReport } from '../../../hooks/useAdminReport';
import { formatDateTime, statusMeta } from '../../../utils/bookings';
import { formatRating, peso } from '../../../utils/providers';
import { formatPeriod } from '../../../utils/reportPeriods';
import Logo from '../../../components/common/Logo';
import './ReportPrint.css';

const pct = (part, whole) => (whole > 0 ? `${Math.round((part / whole) * 100)}%` : '—');

/** Printable platform summary for a period (opened from Reports in a new tab; print or save as PDF). */
const ReportPrint = () => {
  const [params] = useSearchParams();
  const from = params.get('from') ?? '';
  const to = params.get('to') ?? '';
  const { data, error } = useAdminReport(from, to);

  if (error) return <div className="rp-page"><div className="rp-sheet"><p>{error}</p></div></div>;
  if (!data) return <div className="rp-page"><div className="rp-sheet"><p>Preparing the report…</p></div></div>;

  const s = data.summary;
  const m = data.money;

  return (
    <div className="rp-page">
      <div className="rp-toolbar">
        <span>Use <strong>Print</strong>, then choose “Save as PDF” to keep a copy.</span>
        <button type="button" className="btn btn-primary btn-sm" onClick={() => window.print()}>
          <i className="bi bi-printer me-2"></i>Print
        </button>
      </div>

      <article className="rp-sheet">
        <header className="rp-head">
          <div>
            <div className="rp-brand"><Logo size={36} /></div>
            <div className="rp-sub">Home services marketplace · Davao City</div>
          </div>
          <div className="rp-title">
            Platform report
            <div className="rp-sub">{formatPeriod(data.from, data.to)} ({data.days} day{data.days === 1 ? '' : 's'})</div>
            <div className="rp-sub">Generated {formatDateTime(data.generatedAt)}</div>
          </div>
        </header>

        <section>
          <h2>Key figures</h2>
          <div className="rp-figures">
            <div><span>Requests</span><strong>{s.requests}</strong></div>
            <div><span>Completed jobs</span><strong>{s.completed}</strong></div>
            <div><span>Paid by residents</span><strong>{peso(s.paidByResidents)}</strong></div>
            <div><span>Platform fees</span><strong>{peso(s.platformFees)}</strong></div>
            <div><span>Declined or expired</span><strong>{s.unanswered}{s.unansweredRate !== null && <small> ({s.unansweredRate}%)</small>}</strong></div>
            <div><span>Cancelled</span><strong>{s.cancelled}{s.lateCancellations > 0 && <small> ({s.lateCancellations} late)</small>}</strong></div>
            <div><span>New residents / providers</span><strong>{s.newResidents} / {s.newProviders}</strong></div>
            <div><span>Reviews</span><strong>{s.reviews}{s.averageRating !== null && <small> (avg {s.averageRating.toFixed(1)}★)</small>}</strong></div>
          </div>
        </section>

        <div className="rp-two">
          <section>
            <h2>Requests by status</h2>
            {Object.keys(data.statuses).length === 0 ? <p className="rp-empty">No requests in this period.</p> : (
              <table>
                <thead><tr><th>Status now</th><th className="rp-num">Requests</th><th className="rp-num">Share</th></tr></thead>
                <tbody>
                  {Object.entries(data.statuses).map(([status, count]) => (
                    <tr key={status}><td>{statusMeta(status).label}</td><td className="rp-num">{count}</td><td className="rp-num">{pct(count, s.requests)}</td></tr>
                  ))}
                </tbody>
              </table>
            )}
          </section>

          <section>
            <h2>Money</h2>
            <table>
              <thead><tr><th></th><th className="rp-num">Count</th><th className="rp-num">Amount</th></tr></thead>
              <tbody>
                {m.received.map((r) => (
                  <tr key={r.method}><td>Received by {r.label}</td><td className="rp-num">{r.count}</td><td className="rp-num">{peso(r.amount)}</td></tr>
                ))}
                <tr className="rp-total"><td>Total received</td><td className="rp-num">{m.received.reduce((n, r) => n + r.count, 0)}</td><td className="rp-num">{peso(m.receivedTotal)}</td></tr>
                <tr><td>Refunds sent</td><td className="rp-num">{m.refunds.count}</td><td className="rp-num">{peso(m.refunds.amount)}</td></tr>
                <tr><td>Payouts to providers</td><td className="rp-num">{m.payouts.count}</td><td className="rp-num">{peso(m.payouts.amount)}</td></tr>
                <tr><td>Fees remitted by providers</td><td className="rp-num">{m.remittances.count}</td><td className="rp-num">{peso(m.remittances.amount)}</td></tr>
              </tbody>
            </table>
          </section>
        </div>

        <section>
          <h2>Most requested services</h2>
          {data.services.length === 0 ? <p className="rp-empty">No requests in this period.</p> : (
            <table>
              <thead><tr><th>Service</th><th>Category</th><th className="rp-num">Requests</th><th className="rp-num">Completed</th><th className="rp-num">Declined or expired</th><th className="rp-num">Providers offering</th></tr></thead>
              <tbody>
                {data.services.map((x) => (
                  <tr key={x.id}><td>{x.name}</td><td>{x.category}</td><td className="rp-num">{x.requests}</td><td className="rp-num">{x.completed}</td><td className="rp-num">{x.unanswered}</td><td className="rp-num">{x.providers}</td></tr>
                ))}
              </tbody>
            </table>
          )}
        </section>

        <section>
          <h2>Barangays with the most requests</h2>
          {data.barangays.length === 0 ? <p className="rp-empty">No requests in this period.</p> : (
            <table>
              <thead><tr><th>Barangay</th><th>District</th><th className="rp-num">Requests</th><th className="rp-num">Completed</th><th className="rp-num">Declined or expired</th><th className="rp-num">Providers serving</th></tr></thead>
              <tbody>
                {data.barangays.map((b) => (
                  <tr key={b.id}><td>{b.name}</td><td>{b.district}</td><td className="rp-num">{b.requests}</td><td className="rp-num">{b.completed}</td><td className="rp-num">{b.unanswered}</td><td className="rp-num">{b.providers === 0 ? 'None' : b.providers}</td></tr>
                ))}
              </tbody>
            </table>
          )}
        </section>

        <section>
          <h2>Providers</h2>
          {data.providers.length === 0 ? <p className="rp-empty">No provider activity in this period.</p> : (
            <table>
              <thead><tr><th>Provider</th><th className="rp-num">Requests</th><th className="rp-num">Declined or expired</th><th className="rp-num">Cancelled</th><th className="rp-num">Completed</th><th className="rp-num">Earnings</th><th className="rp-num">Rating</th></tr></thead>
              <tbody>
                {data.providers.map((p) => (
                  <tr key={p.id}>
                    <td>{p.businessName}<div className="rp-muted">{p.barangay}</div></td>
                    <td className="rp-num">{p.requests}</td>
                    <td className="rp-num">{p.unanswered}</td>
                    <td className="rp-num">{p.cancelledByProvider}</td>
                    <td className="rp-num">{p.completed}</td>
                    <td className="rp-num">{peso(p.earnings)}</td>
                    <td className="rp-num">{p.rating !== null ? `${formatRating(p.rating)} (${p.reviews})` : '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </section>

        <footer className="rp-foot">
          Requests are counted by the day residents asked and shown with their status now. Completed jobs, amounts paid and
          platform fees are counted by the job date; payments by the day they were paid. Earnings are what residents paid
          minus the platform fee. Full details are in the CSV downloads on the Reports page.
        </footer>
      </article>
    </div>
  );
};

export default ReportPrint;
