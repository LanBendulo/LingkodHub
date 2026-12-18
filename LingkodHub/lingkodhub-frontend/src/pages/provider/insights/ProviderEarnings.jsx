import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import ProviderLayout from '../../../layouts/ProviderLayout';
import PaymentStageBadge from '../../../components/payments/PaymentStageBadge';
import api, { getErrorMessage } from '../../../api/client';
import { formatBookingDate, formatDateTime, statusMeta } from '../../../utils/bookings';
import { settlementMethodLabel } from '../../../utils/payments';
import { peso } from '../../../utils/providers';
import '../ProviderPages.css';
import '../../../components/payments/Payments.css';

/** What the provider earned, and what LingkodHub owes them (e-wallet jobs) or they owe LingkodHub (fees on cash jobs). */
const ProviderEarnings = () => {
  const [state, setState] = useState({ data: null, error: '' });

  useEffect(() => {
    let cancelled = false;
    api.get('/provider/earnings')
      .then(({ data }) => { if (!cancelled) setState({ data: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setState({ data: null, error: getErrorMessage(err, 'Could not load your earnings.') }); });
    return () => { cancelled = true; };
  }, []);

  const { data, error } = state;
  const balance = data?.balance;

  let balanceNote = '';
  if (balance) {
    if (balance.balance > 0) balanceNote = 'LingkodHub will send this to you in your next payout.';
    else if (balance.balance < 0) {
      balanceNote = balance.cashRefunds > 0
        ? 'Platform fees from your cash jobs, plus refunds LingkodHub sent for cash you kept. Please remit them to LingkodHub.'
        : 'Platform fees from your cash jobs. Please remit them to LingkodHub.';
    }
    else balanceNote = 'You and LingkodHub are all settled.';
  }

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Performance</span>
            <i className="bi bi-chevron-right"></i>
            <span>Earnings & Payouts</span>
          </div>
          <h1 className="page-title">Earnings & Payouts</h1>
          <p className="page-subtitle">Your earnings from completed jobs and your payouts from LingkodHub</p>
        </div>
      </div>

      {error && <div className="pc-alert pc-alert-danger"><span>{error}</span></div>}
      {!data && !error && <div className="pc-empty">Loading…</div>}

      {balance && (
        <>
          <div className="pc-stats">
            <div className="pc-stat" style={{ borderColor: balance.balance < 0 ? '#fecaca' : '#bfdbfe' }}>
              <div className="pc-stat-label">{balance.balance < 0 ? 'You owe LingkodHub' : 'LingkodHub owes you'}</div>
              <div className="pc-stat-value" style={{ color: balance.balance < 0 ? '#b91c1c' : '#1d4ed8' }}>
                {peso(Math.abs(balance.balance))}
              </div>
              <div className="pc-stat-note">{balanceNote}</div>
            </div>
            <div className="pc-stat">
              <div className="pc-stat-label">Net earnings</div>
              <div className="pc-stat-value">{peso(balance.netEarnings)}</div>
              <div className="pc-stat-note">Completed jobs, after platform fees{balance.ewalletRefunds + balance.cashRefunds > 0 ? ' and refunds' : ''}</div>
            </div>
            <div className="pc-stat">
              <div className="pc-stat-label">Paid through LingkodHub</div>
              <div className="pc-stat-value">{peso(balance.ewalletEarnings)}</div>
              <div className="pc-stat-note">
                {balance.ewalletJobs} GCash/Maya job{balance.ewalletJobs === 1 ? '' : 's'}
                {balance.ewalletRefunds > 0 ? ` · after ${peso(balance.ewalletRefunds)} refunded` : ''} · payouts {peso(balance.payouts)}
              </div>
            </div>
            <div className="pc-stat">
              <div className="pc-stat-label">Cash collected</div>
              <div className="pc-stat-value">{peso(balance.cashCollected)}</div>
              <div className="pc-stat-note">
                {balance.cashJobs} cash job{balance.cashJobs === 1 ? '' : 's'} · fees {peso(balance.cashFees)}
                {balance.cashRefunds > 0 ? ` · refunds charged ${peso(balance.cashRefunds)}` : ''} · remitted {peso(balance.remittances)}
              </div>
            </div>
          </div>

          <div className="pc-panel">
            <h3 className="pc-panel-title"><i className="bi bi-info-circle"></i>How payments work</h3>
            <p className="pc-message" style={{ marginBottom: 0 }}>
              <strong>Cash:</strong> the resident pays you the full amount (your price plus the platform fee). Confirm it on the booking, then remit the fee to LingkodHub.
              {' '}<strong>GCash / Maya:</strong> the resident pays LingkodHub. Once the job is completed, your price is added to what LingkodHub owes you and sent in a payout.
              {' '}<strong>Refunds:</strong> if the price goes down after the resident paid, or LingkodHub settles a reported problem with an amount off, the difference is refunded from your price (the fee stays). On cash jobs LingkodHub sends the refund and adds it to what you owe.
              {data.pendingEwallet > 0 && ` ${data.pendingEwallet} payment${data.pendingEwallet === 1 ? ' is' : 's are'} still being checked.`}
            </p>
          </div>

          <div className="pc-panel">
            <h3 className="pc-panel-title"><i className="bi bi-briefcase"></i>Jobs</h3>
            {data.jobs.length === 0 ? (
              <div className="pc-empty">No started or completed jobs yet.</div>
            ) : (
              <div className="pc-table-wrap">
                <table className="pc-table">
                  <thead>
                    <tr>
                      <th>Booking</th>
                      <th>Service</th>
                      <th>Payment</th>
                      <th className="pc-num">Your price</th>
                      <th className="pc-num">Fee</th>
                      <th className="pc-num">Resident paid</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.jobs.map((job) => (
                      <tr key={job.bookingId}>
                        <td>
                          <Link to={`/provider/booking/${job.bookingId}`}>{job.reference}</Link>
                          <div className="pc-muted">{formatBookingDate(job.date)}</div>
                        </td>
                        <td>
                          {job.service}
                          <div className="pc-muted">{job.resident}{job.status !== 'completed' ? ` · ${statusMeta(job.status).label.toLowerCase()}` : ''}</div>
                        </td>
                        <td>
                          <div>{job.methodLabel}</div>
                          {job.paymentStage && <PaymentStageBadge stage={job.paymentStage} />}
                        </td>
                        <td className="pc-num">{peso(job.servicePrice)}</td>
                        <td className="pc-num">{peso(job.platformFee)}</td>
                        <td className="pc-num">
                          {peso(job.totalAmount + job.refunded)}
                          {job.refunded > 0 && <div className="pc-muted">−{peso(job.refunded)} refunded</div>}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          <div className="pc-panel">
            <h3 className="pc-panel-title"><i className="bi bi-arrow-left-right"></i>Payouts & remittances</h3>
            {data.settlements.length === 0 ? (
              <div className="pc-empty">No payouts or remittances yet.</div>
            ) : (
              <div className="pc-table-wrap">
                <table className="pc-table">
                  <thead>
                    <tr>
                      <th>Date</th>
                      <th>Type</th>
                      <th>Method</th>
                      <th>Reference</th>
                      <th className="pc-num">Amount</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.settlements.map((s) => (
                      <tr key={s.id}>
                        <td>{formatDateTime(s.createdAt)}</td>
                        <td>{s.direction === 'payout' ? 'Payout to you' : 'Fee remittance'}</td>
                        <td>{settlementMethodLabel(s.method)}</td>
                        <td>{s.reference || '—'}{s.notes && <div className="pc-muted">{s.notes}</div>}</td>
                        <td className="pc-num">{peso(s.amount)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </>
      )}
    </ProviderLayout>
  );
};

export default ProviderEarnings;
