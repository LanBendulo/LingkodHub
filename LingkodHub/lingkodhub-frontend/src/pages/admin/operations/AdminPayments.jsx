import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import PaymentStageBadge from '../../../components/payments/PaymentStageBadge';
import api, { getErrorMessage } from '../../../api/client';
import { formatBookingDate, formatDateTime } from '../../../utils/bookings';
import { SETTLEMENT_METHODS, settlementMethodLabel } from '../../../utils/payments';
import { peso } from '../../../utils/providers';
import '../../../styles/data-tables.css';
import '../../../components/payments/Payments.css';

const TABS = [
  { id: 'verify', label: 'To verify', icon: 'bi-search' },
  { id: 'refunds', label: 'Refunds due', icon: 'bi-arrow-counterclockwise' },
  { id: 'all', label: 'All payments', icon: 'bi-list-ul' },
  { id: 'balances', label: 'Provider balances', icon: 'bi-people' },
];

// The small form shown for each action. `field` is the text box (if any) and whether it is required.
const DIALOGS = {
  verify: { title: 'Confirm payment', button: 'Confirm payment', text: 'Only confirm once you have found this payment in LingkodHub\'s account.' },
  reject: { title: 'Reject payment', button: 'Reject', danger: true, field: { name: 'reason', label: 'Reason (shown to the resident)', required: true } },
  refund: { title: 'Record refund', button: 'Record refund', text: 'Send the money back to the resident first, then record it here.', field: { name: 'reference', label: 'Refund reference number (optional)' } },
};

// Partial refunds: the job still counted as done, part of the payment goes back.
const PART_REFUND_DIALOG = {
  title: 'Record partial refund', button: 'Record refund',
  text: 'Send the money back to the resident first (for example by GCash to their number), then record it here.',
  field: { name: 'reference', label: 'Refund reference number (optional)' },
};

const Dialog = ({ title, children, onClose }) => (
  <div className="pc-modal-backdrop" onClick={onClose}>
    <div className="pc-modal" role="dialog" aria-modal="true" aria-label={title} onClick={(e) => e.stopPropagation()}>
      <h3>{title}</h3>
      {children}
    </div>
  </div>
);

const AdminPayments = () => {
  const [searchParams, setSearchParams] = useSearchParams();
  const tab = TABS.some((t) => t.id === searchParams.get('tab')) ? searchParams.get('tab') : 'verify';
  const [tick, setTick] = useState(0);
  const [result, setResult] = useState({ key: null, tab: null, payments: [], counts: {}, balances: null, partRefunds: null, error: '' });
  const [notice, setNotice] = useState('');

  const [dialog, setDialog] = useState(null); // { type, payment } or { type: 'settle', provider, direction }
  const [form, setForm] = useState({});
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState('');

  const requestKey = `${tab}#${tick}`;
  useEffect(() => {
    let cancelled = false;
    const done = (patch) => { if (!cancelled) setResult((current) => ({ ...current, key: requestKey, error: '', ...patch })); };
    const fail = (err) => { if (!cancelled) setResult((current) => ({ ...current, key: requestKey, error: getErrorMessage(err, 'Could not load payments.') })); };

    // The counts on the tabs come from the payments list, so load it on every tab.
    api.get('/admin/payments', { params: { tab: tab === 'balances' ? 'verify' : tab, per_page: 50 } })
      .then(({ data }) => done(tab === 'balances' ? { counts: data.meta.counts } : { tab, payments: data.data, counts: data.meta.counts }))
      .catch(fail);
    if (tab === 'balances') {
      api.get('/admin/settlements').then(({ data }) => done({ balances: data.data })).catch(fail);
    }
    if (tab === 'refunds') {
      api.get('/admin/refunds').then(({ data }) => done({ partRefunds: data.data })).catch(fail);
    }
    return () => { cancelled = true; };
  }, [tab, requestKey]);

  const switchTab = (id) => { setNotice(''); setSearchParams(id === 'verify' ? {} : { tab: id }); };

  const open = (next) => { setDialog(next); setForm({}); setFormError(''); };
  const close = () => { if (!saving) setDialog(null); };

  const submit = async (e) => {
    e.preventDefault();
    setSaving(true);
    setFormError('');
    try {
      let response;
      if (dialog.type === 'partRefund') {
        response = await api.post(`/admin/refunds/${dialog.refund.id}/send`, { reference: form.reference?.trim() || null });
      } else if (dialog.type === 'settle') {
        response = await api.post(`/admin/providers/${dialog.provider.id}/settlements`, {
          direction: dialog.direction,
          amount: form.amount,
          method: form.method || 'gcash',
          reference: form.reference?.trim() || null,
          notes: form.notes?.trim() || null,
        });
      } else {
        const field = DIALOGS[dialog.type].field;
        if (field?.required && !form[field.name]?.trim()) {
          setFormError('Please fill this in.');
          setSaving(false);
          return;
        }
        response = await api.post(`/admin/payments/${dialog.payment.id}/${dialog.type}`, field ? { [field.name]: form[field.name]?.trim() || null } : {});
      }
      setNotice(response.data.message);
      setDialog(null);
      setTick((t) => t + 1);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setFormError(errors ? Object.values(errors)[0][0] : getErrorMessage(err));
      if (err.response?.status === 409) setTick((t) => t + 1);
    } finally {
      setSaving(false);
    }
  };

  const renderPayments = () => {
    if (result.payments.length === 0) {
      const empty = { verify: 'No payments waiting to be checked.', refunds: 'No cancelled bookings waiting for a refund.', all: 'No payments yet.' };
      return <div className="pc-empty">{empty[tab]}</div>;
    }
    return (
      <div className="pc-table-wrap">
        <table className="pc-table">
          <thead>
            <tr>
              <th>Booking</th>
              <th>Resident</th>
              <th>Method / reference</th>
              <th className="pc-num">Amount</th>
              <th>Status</th>
              {tab !== 'all' && <th>Actions</th>}
            </tr>
          </thead>
          <tbody>
            {result.payments.map((p) => (
              <tr key={p.id}>
                <td>
                  <strong>{p.booking.reference}</strong>
                  <div className="pc-muted">{p.booking.service} · {p.booking.provider}</div>
                  <div className="pc-muted">{formatBookingDate(p.booking.date)} · booking {p.booking.status}</div>
                </td>
                <td>
                  {p.resident.name}
                  <div className="pc-muted">{p.resident.phone}</div>
                </td>
                <td>
                  {p.methodLabel}
                  {p.referenceNumber && <div><code>{p.referenceNumber}</code></div>}
                  {p.submittedAt && <div className="pc-muted">Sent {formatDateTime(p.submittedAt)}</div>}
                  {p.remarks && <div className="pc-muted">{p.remarks}</div>}
                </td>
                <td className="pc-num">
                  <strong>{peso(p.amount)}</strong>
                  <div className="pc-muted">{p.kind === 'extra' ? 'extra charge (price went up)' : `fee ${peso(p.booking.platformFee)}`}</div>
                </td>
                <td>
                  <PaymentStageBadge stage={p.stage} />
                  {p.paidAt && <div className="pc-muted">Paid {formatDateTime(p.paidAt)}{p.confirmedBy ? ` · by ${p.confirmedBy.role}` : ''}</div>}
                  {p.refundedAt && <div className="pc-muted">Refunded {formatDateTime(p.refundedAt)}{p.refundReference ? ` · ${p.refundReference}` : ''}</div>}
                </td>
                {tab === 'verify' && (
                  <td>
                    <div className="pc-actions">
                      <button type="button" className="pc-small-button pc-primary" onClick={() => open({ type: 'verify', payment: p })}>Confirm</button>
                      <button type="button" className="pc-small-button pc-danger" onClick={() => open({ type: 'reject', payment: p })}>Reject</button>
                    </div>
                  </td>
                )}
                {tab === 'refunds' && (
                  <td>
                    <button type="button" className="pc-small-button pc-primary" onClick={() => open({ type: 'refund', payment: p })}>Record refund</button>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    );
  };

  const renderPartRefunds = () => {
    const parts = result.partRefunds;
    if (!parts) return <div className="pc-empty">Loading…</div>;
    const row = (r, due) => (
      <tr key={r.id}>
        <td>
          <strong>{r.booking.reference}</strong>
          <div className="pc-muted">{r.booking.service} · {r.booking.provider}</div>
          <div className="pc-muted">{formatBookingDate(r.booking.date)} · booking {r.booking.status}</div>
        </td>
        <td>
          {r.resident.name}
          <div className="pc-muted">{r.resident.phone}</div>
        </td>
        <td>
          <strong>{r.sourceLabel}</strong>
          <div className="pc-muted">{r.reason}</div>
          <div className="pc-muted">
            Paid by {r.methodLabel}{r.method === 'cash' ? ': the provider kept the cash, so this is charged to their balance' : ''}
          </div>
        </td>
        <td className="pc-num"><strong>{peso(r.amount)}</strong></td>
        <td>
          <PaymentStageBadge stage={r.stage} />
          {r.refundedAt && <div className="pc-muted">Sent {formatDateTime(r.refundedAt)}{r.refundReference ? ` · ${r.refundReference}` : ''}{r.refundedBy ? ` · by ${r.refundedBy}` : ''}</div>}
          {due && <div className="pc-muted">Due since {formatDateTime(r.createdAt)}</div>}
        </td>
        {due && (
          <td>
            <button type="button" className="pc-small-button pc-primary" onClick={() => open({ type: 'partRefund', refund: r })}>Record refund</button>
          </td>
        )}
      </tr>
    );
    const table = (list, due) => (
      <div className="pc-table-wrap">
        <table className="pc-table">
          <thead>
            <tr>
              <th>Booking</th>
              <th>Resident</th>
              <th>Why</th>
              <th className="pc-num">Amount</th>
              <th>Status</th>
              {due && <th>Actions</th>}
            </tr>
          </thead>
          <tbody>{list.map((r) => row(r, due))}</tbody>
        </table>
      </div>
    );
    return (
      <>
        {parts.due.length === 0 ? <div className="pc-empty">No partial refunds due.</div> : table(parts.due, true)}
        {parts.sent.length > 0 && (
          <>
            <h4 className="pc-subheading">Recently sent</h4>
            {table(parts.sent, false)}
          </>
        )}
      </>
    );
  };

  const renderBalances = () => {
    const balances = result.balances;
    if (!balances) return <div className="pc-empty">Loading…</div>;
    return (
      <>
        <div className="pc-stats">
          <div className="pc-stat">
            <div className="pc-stat-label">LingkodHub owes providers</div>
            <div className="pc-stat-value">{peso(balances.totals.owedToProviders)}</div>
            <div className="pc-stat-note">E-wallet payments for completed jobs, not yet paid out</div>
          </div>
          <div className="pc-stat">
            <div className="pc-stat-label">Providers owe LingkodHub</div>
            <div className="pc-stat-value">{peso(balances.totals.owedByProviders)}</div>
            <div className="pc-stat-note">Platform fees on cash jobs (and refunds sent for cash they kept), not yet remitted</div>
          </div>
        </div>

        <div className="pc-panel">
          <h3 className="pc-panel-title"><i className="bi bi-people"></i>Providers</h3>
          {balances.providers.length === 0 ? <div className="pc-empty">No approved providers yet.</div> : (
            <div className="pc-table-wrap">
              <table className="pc-table">
                <thead>
                  <tr>
                    <th>Provider</th>
                    <th className="pc-num">E-wallet earnings</th>
                    <th className="pc-num">Cash fees</th>
                    <th className="pc-num">Cash refunds</th>
                    <th className="pc-num">Paid out</th>
                    <th className="pc-num">Remitted</th>
                    <th className="pc-num">Balance</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {balances.providers.map((p) => (
                    <tr key={p.id}>
                      <td>{p.businessName}<div className="pc-muted">{p.ownerName}</div></td>
                      <td className="pc-num">{peso(p.ewalletEarnings)}</td>
                      <td className="pc-num">{peso(p.cashFees)}</td>
                      <td className="pc-num">{peso(p.cashRefunds)}</td>
                      <td className="pc-num">{peso(p.payouts)}</td>
                      <td className="pc-num">{peso(p.remittances)}</td>
                      <td className="pc-num">
                        <strong style={{ color: p.balance > 0 ? '#1d4ed8' : p.balance < 0 ? '#b91c1c' : '#0f172a' }}>{peso(Math.abs(p.balance))}</strong>
                        <div className="pc-muted">{p.balance > 0 ? 'to pay out' : p.balance < 0 ? 'to collect' : 'settled'}</div>
                      </td>
                      <td>
                        {p.balance > 0 && (
                          <button type="button" className="pc-small-button pc-primary" onClick={() => open({ type: 'settle', provider: p, direction: 'payout' })}>Record payout</button>
                        )}
                        {p.balance < 0 && (
                          <button type="button" className="pc-small-button" onClick={() => open({ type: 'settle', provider: p, direction: 'remittance' })}>Record remittance</button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        <div className="pc-panel">
          <h3 className="pc-panel-title"><i className="bi bi-clock-history"></i>Recent payouts & remittances</h3>
          {balances.recent.length === 0 ? <div className="pc-empty">None recorded yet.</div> : (
            <div className="pc-table-wrap">
              <table className="pc-table">
                <thead>
                  <tr><th>Date</th><th>Provider</th><th>Type</th><th>Method / reference</th><th className="pc-num">Amount</th></tr>
                </thead>
                <tbody>
                  {balances.recent.map((s) => (
                    <tr key={s.id}>
                      <td>{formatDateTime(s.createdAt)}<div className="pc-muted">by {s.recordedBy ?? '—'}</div></td>
                      <td>{s.provider?.businessName}</td>
                      <td>{s.direction === 'payout' ? 'Payout' : 'Remittance'}</td>
                      <td>{settlementMethodLabel(s.method)}{s.reference && <div className="pc-muted">{s.reference}</div>}</td>
                      <td className="pc-num">{peso(s.amount)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </>
    );
  };

  const renderDialog = () => {
    if (!dialog) return null;
    const p = dialog.payment;

    if (dialog.type === 'settle') {
      const payout = dialog.direction === 'payout';
      const owed = Math.abs(dialog.provider.balance);
      return (
        <Dialog title={payout ? `Payout to ${dialog.provider.businessName}` : `Remittance from ${dialog.provider.businessName}`} onClose={close}>
          <p className="pc-message">
            {payout ? `LingkodHub owes ${peso(owed)}. Send the money first, then record it here.` : `The provider owes ${peso(owed)} in fees and cash refunds.`}
          </p>
          <form onSubmit={submit}>
            <label htmlFor="settle-amount">Amount</label>
            <input id="settle-amount" className="pc-input" type="number" min="1" step="0.01" max={owed}
              value={form.amount ?? ''} onChange={(e) => setForm({ ...form, amount: e.target.value })} placeholder={String(owed)} required />
            <label htmlFor="settle-method">Method</label>
            <select id="settle-method" className="pc-input" value={form.method ?? 'gcash'} onChange={(e) => setForm({ ...form, method: e.target.value })}>
              {SETTLEMENT_METHODS.map((m) => <option key={m.id} value={m.id}>{m.label}</option>)}
            </select>
            <label htmlFor="settle-reference">Reference number (optional)</label>
            <input id="settle-reference" className="pc-input" maxLength={100} value={form.reference ?? ''} onChange={(e) => setForm({ ...form, reference: e.target.value })} />
            <label htmlFor="settle-notes">Notes (optional)</label>
            <input id="settle-notes" className="pc-input" maxLength={500} value={form.notes ?? ''} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
            {formError && <div className="pc-alert pc-alert-danger" style={{ marginTop: '0.75rem' }}><span>{formError}</span></div>}
            <div className="pc-modal-actions">
              <button type="button" className="pc-small-button" onClick={close} disabled={saving}>Cancel</button>
              <button type="submit" className="pc-small-button pc-primary" disabled={saving}>{saving ? 'Saving…' : 'Record'}</button>
            </div>
          </form>
        </Dialog>
      );
    }

    const config = dialog.type === 'partRefund' ? PART_REFUND_DIALOG : DIALOGS[dialog.type];
    const r = dialog.refund;
    return (
      <Dialog title={config.title} onClose={close}>
        {r ? (
          <p className="pc-message">
            {r.booking.reference} · {r.resident.name}{r.resident.phone ? ` (${r.resident.phone})` : ''} · <strong>{peso(r.amount)}</strong> · {r.sourceLabel.toLowerCase()}
          </p>
        ) : (
        <p className="pc-message">
          {p.booking.reference} · {p.resident.name} · <strong>{peso(p.amount)}</strong>{p.kind === 'extra' && ' extra charge'} by {p.methodLabel}
          {p.referenceNumber && <> · reference <code>{p.referenceNumber}</code></>}
        </p>
        )}
        {config.text && <p className="pc-message">{config.text}</p>}
        <form onSubmit={submit}>
          {config.field && (
            <>
              <label htmlFor="dialog-field">{config.field.label}</label>
              <input id="dialog-field" className="pc-input" maxLength={config.field.name === 'reason' ? 300 : 100} autoFocus
                value={form[config.field.name] ?? ''} onChange={(e) => setForm({ [config.field.name]: e.target.value })} />
            </>
          )}
          {formError && <div className="pc-alert pc-alert-danger" style={{ marginTop: '0.75rem' }}><span>{formError}</span></div>}
          <div className="pc-modal-actions">
            <button type="button" className="pc-small-button" onClick={close} disabled={saving}>Cancel</button>
            <button type="submit" className={`pc-small-button ${config.danger ? 'pc-danger' : 'pc-primary'}`} disabled={saving}>
              {saving ? 'Saving…' : config.button}
            </button>
          </div>
        </form>
      </Dialog>
    );
  };

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right" style={{ fontSize: '0.7rem', margin: '0 0.25rem' }}></i>
            <span>Payments</span>
          </div>
          <h1 className="page-title">Payments</h1>
          <p className="page-subtitle">Check GCash and Maya payments, send refunds, and settle with providers</p>
        </div>
      </div>

      <div className="pc-tabs" role="tablist">
        {TABS.map((t) => (
          <button key={t.id} type="button" role="tab" aria-selected={tab === t.id} className={`pc-tab ${tab === t.id ? 'active' : ''}`} onClick={() => switchTab(t.id)}>
            <i className={`bi ${t.icon}`}></i>
            {t.label}
            {result.counts[t.id] > 0 && <span className="pc-count">{result.counts[t.id]}</span>}
          </button>
        ))}
      </div>

      {notice && (
        <div className="pc-alert" style={{ background: '#ecfdf5', color: '#047857' }}>
          <i className="bi bi-check-circle-fill"></i>
          <span>{notice}</span>
        </div>
      )}
      {result.error && <div className="pc-alert pc-alert-danger"><span>{result.error}</span></div>}

      {tab === 'balances' ? renderBalances() : (
        <div className="pc-panel">
          {tab === 'refunds' && <h3 className="pc-panel-title"><i className="bi bi-x-circle"></i>Whole payments (booking cancelled)</h3>}
          {result.tab === tab ? renderPayments() : <div className="pc-empty">Loading…</div>}
        </div>
      )}
      {tab === 'refunds' && (
        <div className="pc-panel">
          <h3 className="pc-panel-title"><i className="bi bi-arrow-counterclockwise"></i>Part of a payment (job still counted as done)</h3>
          {renderPartRefunds()}
        </div>
      )}

      {renderDialog()}
    </AdminLayout>
  );
};

export default AdminPayments;
