import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import api, { getErrorMessage } from '../../../api/client';
import { formatBookingDate, formatBookingTime, formatDateTime, statusMeta } from '../../../utils/bookings';
import { peso } from '../../../utils/providers';
import { stageMeta } from '../../../utils/payments';
import { PhotoStrip } from '../../../components/bookings/ReportPhotos';
import '../../../components/payments/Payments.css';
import './AdminDisputes.css';

const TABS = [
  { id: 'open', label: 'Open', icon: 'bi-flag' },
  { id: 'resolved', label: 'Resolved', icon: 'bi-check2-all' },
];

const OUTCOMES = [
  {
    value: 'completed',
    label: 'Count the job as done',
    hint: 'The booking is completed: the provider is paid as usual and the resident can leave a review.',
  },
  {
    value: 'partial',
    label: 'Count as done, with an amount off',
    hint: 'For work that was only partly done. The amount comes off the provider\'s price; the platform fee stays. Money already paid is refunded (Payments → Refunds due); if nothing was paid yet, the resident pays less.',
  },
  {
    value: 'cancelled',
    label: 'Cancel the booking',
    hint: 'No platform fee is charged. Anything paid is refunded in full (Payments → Refunds due). Cash the provider kept is charged to their balance.',
  },
];

/** For reports made after the job was completed: the booking stays completed. */
const LATE_OUTCOMES = [
  {
    value: 'completed',
    label: 'Close the report, no change',
    hint: 'The job stays completed and nothing is refunded.',
  },
  {
    value: 'partial',
    label: 'Send an amount back',
    hint: 'Up to the whole service price. It comes off the provider\'s earnings for this job (their balance can go below zero); the platform fee stays. Money already paid is refunded (Payments → Refunds due); if nothing was paid yet, the resident pays less.',
  },
];

const isPast = (iso) => new Date(iso).getTime() < Date.now();

/** What a partial outcome would mean in money, for the dialog. Late reports can send back the whole service price. */
const partialPreview = (booking, amount, late) => {
  const off = Number(amount);
  if (!amount || !Number.isFinite(off) || off <= 0) return null;
  if (late && off > booking.servicePrice) return { error: `The amount can be at most the service price (${peso(booking.servicePrice)}).` };
  if (!late && off >= booking.servicePrice) return { error: `The amount must be less than the service price (${peso(booking.servicePrice)}). To give everything back, cancel the booking instead.` };
  const newTotal = booking.totalAmount - off;
  const refunded = (booking.refunds ?? []).reduce((sum, r) => sum + r.amount, 0);
  const refund = Math.max(0, Math.round((booking.paidAmount - refunded - newTotal) * 100) / 100);
  return { newPrice: booking.servicePrice - off, newTotal, refund };
};

/** The booking's chat, loaded when the admin opens it. */
const ChatLog = ({ disputeId }) => {
  const [state, setState] = useState({ messages: null, error: '' });
  useEffect(() => {
    let cancelled = false;
    api.get(`/admin/disputes/${disputeId}/messages`)
      .then(({ data }) => { if (!cancelled) setState({ messages: data.data, error: '' }); })
      .catch((err) => { if (!cancelled) setState({ messages: [], error: getErrorMessage(err) }); });
    return () => { cancelled = true; };
  }, [disputeId]);

  if (state.error) return <div className="pc-alert pc-alert-danger"><span>{state.error}</span></div>;
  if (!state.messages) return <div className="pc-muted">Loading chat…</div>;
  if (state.messages.length === 0) return <div className="pc-muted">The resident and provider did not message each other.</div>;
  return (
    <div className="ad-chat">
      {state.messages.map((m) => (
        <div key={m.id} className={`ad-chat-msg ad-chat-${m.from}`}>
          <div className="ad-chat-meta">{m.from === 'resident' ? 'Resident' : 'Provider'} · {formatDateTime(m.createdAt)}</div>
          <div className="ad-chat-body">{m.body}</div>
        </div>
      ))}
    </div>
  );
};

const AdminDisputes = () => {
  const [searchParams, setSearchParams] = useSearchParams();
  const tab = searchParams.get('tab') === 'resolved' ? 'resolved' : 'open';
  const [search, setSearch] = useState('');
  const [query, setQuery] = useState('');
  const [tick, setTick] = useState(0);
  const [result, setResult] = useState({ key: null, disputes: [], counts: {}, error: '' });
  const [notice, setNotice] = useState('');
  const [chatOpen, setChatOpen] = useState(null);

  const [dialog, setDialog] = useState(null);
  const [outcome, setOutcome] = useState('');
  const [notes, setNotes] = useState('');
  const [amount, setAmount] = useState('');
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState('');

  useEffect(() => {
    const timer = setTimeout(() => setQuery(search.trim()), 350);
    return () => clearTimeout(timer);
  }, [search]);

  const requestKey = `${tab}|${query}#${tick}`;
  useEffect(() => {
    let cancelled = false;
    api.get('/admin/disputes', { params: { tab, q: query || undefined, per_page: 50 } })
      .then(({ data }) => { if (!cancelled) setResult({ key: requestKey, disputes: data.data, counts: data.meta.counts, error: '' }); })
      .catch((err) => { if (!cancelled) setResult((current) => ({ ...current, key: requestKey, error: getErrorMessage(err, 'Could not load reports.') })); });
    return () => { cancelled = true; };
  }, [tab, query, requestKey]);

  const loading = result.key !== requestKey;
  const switchTab = (id) => { setNotice(''); setChatOpen(null); setSearchParams(id === 'open' ? {} : { tab: id }); };
  const openResolve = (dispute) => { setDialog(dispute); setOutcome(''); setNotes(''); setAmount(''); setFormError(''); };
  const preview = dialog && outcome === 'partial' ? partialPreview(dialog.booking, amount, dialog.afterCompletion) : null;
  const close = () => { if (!saving) setDialog(null); };

  const resolve = async (e) => {
    e.preventDefault();
    if (!outcome) { setFormError('Choose how to resolve this report.'); return; }
    if (outcome === 'partial' && !preview) { setFormError(dialog.afterCompletion ? 'Enter the amount to send back.' : 'Enter the amount to take off the service price.'); return; }
    if (preview?.error) { setFormError(preview.error); return; }
    if (!notes.trim()) { setFormError('Explain the decision. The resident and the provider will both see it.'); return; }
    setSaving(true);
    setFormError('');
    try {
      const { data } = await api.post(`/admin/disputes/${dialog.id}/resolve`, {
        outcome, notes: notes.trim(), amount: outcome === 'partial' ? Number(amount) : undefined,
      });
      setNotice(`${dialog.booking.reference}: ${data.message}`);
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

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right" style={{ fontSize: '0.7rem', margin: '0 0.25rem' }}></i>
            <span>Disputes</span>
          </div>
          <h1 className="page-title">Disputes</h1>
          <p className="page-subtitle">Problems residents reported, before confirming a job or up to 7 days after it was completed. Read the report, the provider&apos;s answer and the chat, then decide.</p>
        </div>
      </div>

      <div className="ad-toolbar">
        <div className="pc-tabs" role="tablist">
          {TABS.map((t) => (
            <button key={t.id} type="button" role="tab" aria-selected={tab === t.id} className={`pc-tab ${tab === t.id ? 'active' : ''}`} onClick={() => switchTab(t.id)}>
              <i className={`bi ${t.icon}`}></i>
              {t.label}
              {result.counts[t.id] > 0 && <span className="pc-count">{result.counts[t.id]}</span>}
            </button>
          ))}
        </div>
        <input
          className="pc-input ad-search"
          type="search"
          placeholder="Booking number, resident or provider…"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          aria-label="Search reports"
        />
      </div>

      {notice && (
        <div className="pc-alert" style={{ background: '#ecfdf5', color: '#047857' }}>
          <i className="bi bi-check-circle-fill"></i>
          <span>{notice}</span>
        </div>
      )}
      {result.error && <div className="pc-alert pc-alert-danger"><span>{result.error}</span></div>}

      {result.disputes.length === 0 && (
        <div className="pc-panel">
          <div className="pc-empty">
            {loading ? 'Loading…' : query ? 'No reports match your search.' : tab === 'open' ? 'No open reports. Nice!' : 'No resolved reports yet.'}
          </div>
        </div>
      )}

      <div className="ad-list" style={{ opacity: loading && result.disputes.length ? 0.6 : 1 }}>
        {result.disputes.map((d) => {
          const badge = statusMeta(d.booking.status);
          const stage = d.booking.payment ? stageMeta(d.booking.payment.stage) : null;
          return (
            <div key={d.id} className="pc-panel ad-card">
              <div className="ad-card-head">
                <div>
                  <strong className="ad-ref">{d.booking.reference}</strong>
                  <span className="ad-sub">{d.booking.service} · {formatBookingDate(d.booking.date)} at {formatBookingTime(d.booking.time)}</span>
                </div>
                <div className="ad-badges">
                  {d.afterCompletion && (
                    <span className="ad-badge ad-badge-late"><i className="bi bi-clock-history"></i> Reported after completion</span>
                  )}
                  <span className="ad-badge" style={{ color: badge.color, background: badge.bg }}>
                    <i className={`bi ${badge.icon}`}></i> {badge.label}
                  </span>
                </div>
              </div>

              <div className="ad-grid">
                <div>
                  <div className="ad-label">Resident</div>
                  {d.resident.name}
                  <div className="pc-muted">{d.resident.phone || '—'} · {d.resident.email}</div>
                </div>
                <div>
                  <div className="ad-label">Provider</div>
                  {d.provider.businessName}
                  <div className="pc-muted">{d.provider.phone || '—'} · {d.provider.email}</div>
                </div>
                <div>
                  <div className="ad-label">Payment</div>
                  <strong>{peso(d.booking.totalAmount)}</strong> by {d.booking.payment?.methodLabel ?? '—'}
                  {stage && <div className="pc-muted">{stage.label}{d.booking.paidAmount > 0 && d.booking.paidAmount !== d.booking.totalAmount ? ` · ${peso(d.booking.paidAmount)} paid` : ''}</div>}
                  {d.booking.refunds?.map((r) => (
                    <div key={r.id} className="pc-muted">
                      {peso(r.amount)} {r.stage === 'refunded' ? 'refunded' : 'to refund'} ({r.sourceLabel.toLowerCase()})
                    </div>
                  ))}
                </div>
              </div>

              <div className="ad-report">
                <div className="ad-label">
                  <i className="bi bi-flag-fill"></i> {d.reasonLabel} · reported {formatDateTime(d.createdAt)}
                  {d.afterCompletion && d.booking.completedAt
                    ? <> (job completed {formatDateTime(d.booking.completedAt)})</>
                    : d.booking.markedDoneAt && <> (job marked done {formatDateTime(d.booking.markedDoneAt)})</>}
                </div>
                <p>{d.details}</p>
                <PhotoStrip photos={d.photos} label="Report photo" />
              </div>

              {d.answer ? (
                <div className="ad-answer">
                  <div className="ad-label"><i className="bi bi-chat-left-text"></i> Provider&apos;s answer · {formatDateTime(d.answer.at)}</div>
                  <p>{d.answer.text}</p>
                  <PhotoStrip photos={d.answer.photos} label="Answer photo" />
                </div>
              ) : d.status === 'open' && (
                <div className="ad-waiting">
                  <i className="bi bi-hourglass-split"></i>{' '}
                  {d.answerBy && !isPast(d.answerBy)
                    ? <>Waiting for the provider&apos;s answer until {formatDateTime(d.answerBy)}. You can still decide now.</>
                    : 'The provider has not answered.'}
                </div>
              )}

              {d.status === 'resolved' && (
                <div className="ad-resolution">
                  <strong>
                    {d.afterCompletion
                      ? (d.priceReduction ? `Closed, ${peso(d.priceReduction)} sent back` : 'Closed, no change')
                      : d.resolution === 'cancelled' ? 'Booking cancelled'
                        : d.priceReduction ? `Counted as done, ${peso(d.priceReduction)} off the price` : 'Counted as done'}
                  </strong>
                  {' '}by {d.resolvedBy ?? 'an admin'} on {formatDateTime(d.resolvedAt)}
                  <p>{d.resolutionNotes}</p>
                </div>
              )}

              <div className="pc-actions ad-actions">
                <button type="button" className="pc-small-button" onClick={() => setChatOpen(chatOpen === d.id ? null : d.id)} aria-expanded={chatOpen === d.id}>
                  <i className="bi bi-chat-dots"></i> {chatOpen === d.id ? 'Hide chat' : 'View chat'}
                </button>
                {d.status === 'open' && (
                  <button type="button" className="pc-small-button pc-primary" onClick={() => openResolve(d)}>
                    <i className="bi bi-shield-check"></i> Resolve
                  </button>
                )}
              </div>
              {chatOpen === d.id && <ChatLog disputeId={d.id} />}
            </div>
          );
        })}
      </div>

      {dialog && (
        <div className="pc-modal-backdrop" onClick={close}>
          <div className="pc-modal" role="dialog" aria-modal="true" aria-label="Resolve report" onClick={(e) => e.stopPropagation()}>
            <h3>Resolve {dialog.booking.reference}</h3>
            <p className="pc-message">
              {dialog.resident.name} reported{dialog.afterCompletion ? ' after the job was completed' : ''}: <strong>{dialog.reasonLabel}</strong>. {dialog.provider.businessName} ·{' '}
              {peso(dialog.booking.totalAmount)} by {dialog.booking.payment?.methodLabel}
              {' '}({peso(dialog.booking.servicePrice)} service + {peso(dialog.booking.platformFee)} fee), {dialog.booking.paidAmount > 0 ? `${peso(dialog.booking.paidAmount)} paid so far` : 'not paid yet'}.
            </p>
            <form onSubmit={resolve} noValidate>
              <fieldset className="ad-outcomes" disabled={saving}>
                <legend className="ad-label">Decision</legend>
                {(dialog.afterCompletion ? LATE_OUTCOMES : OUTCOMES).map((o) => (
                  <label key={o.value} className={`ad-outcome ${outcome === o.value ? 'active' : ''}`}>
                    <input type="radio" name="outcome" value={o.value} checked={outcome === o.value} onChange={() => { setOutcome(o.value); setFormError(''); }} />
                    <span>
                      <strong>{o.label}</strong>
                      <span className="pc-muted">{o.hint}</span>
                    </span>
                  </label>
                ))}
              </fieldset>
              {outcome === 'partial' && (
                <div className="ad-partial">
                  <label htmlFor="ad-amount">{dialog.afterCompletion ? 'Amount to send back' : 'Amount to take off the service price'}</label>
                  <input id="ad-amount" className="pc-input" type="number" min="1" step="0.01"
                    max={dialog.afterCompletion ? dialog.booking.servicePrice : dialog.booking.servicePrice - 0.01}
                    value={amount} onChange={(e) => { setAmount(e.target.value); setFormError(''); }} disabled={saving}
                    placeholder={dialog.afterCompletion ? `Up to ${peso(dialog.booking.servicePrice)}` : `Less than ${peso(dialog.booking.servicePrice)}`} />
                  {preview && !preview.error && (
                    <p className="pc-muted ad-partial-preview">
                      New price {peso(preview.newPrice)} + {peso(dialog.booking.platformFee)} fee = <strong>{peso(preview.newTotal)}</strong>.{' '}
                      {preview.refund > 0
                        ? <>LingkodHub refunds the resident <strong>{peso(preview.refund)}</strong>{dialog.booking.payment?.methodLabel === 'Cash' ? ', charged to the provider\'s balance (they kept the cash)' : ''}.</>
                        : 'Nothing has been paid above that, so there is nothing to refund: the resident just pays less.'}
                    </p>
                  )}
                </div>
              )}
              <label htmlFor="ad-notes">Explanation (shown to both)</label>
              <textarea id="ad-notes" className="pc-input" rows={3} maxLength={1000} value={notes}
                onChange={(e) => setNotes(e.target.value)} disabled={saving}
                placeholder="e.g., The chat shows the extra charge was agreed before the work." />
              {formError && <div className="pc-alert pc-alert-danger" style={{ marginTop: '0.75rem' }}><span>{formError}</span></div>}
              <div className="pc-modal-actions">
                <button type="button" className="pc-small-button" onClick={close} disabled={saving}>Cancel</button>
                <button type="submit" className={`pc-small-button ${outcome === 'cancelled' ? 'pc-danger' : 'pc-primary'}`} disabled={saving}>
                  {saving ? 'Saving…' : 'Resolve'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminLayout>
  );
};

export default AdminDisputes;
