import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { formatDateTime } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import './PriceChange.css';

const STATUS = {
  pending: { label: 'Waiting for resident', className: 'pa-badge-pending' },
  approved: { label: 'Approved', className: 'pa-badge-approved' },
  declined: { label: 'Declined', className: 'pa-badge-declined' },
  withdrawn: { label: 'Withdrawn', className: 'pa-badge-withdrawn' },
};

/**
 * Price changes for extra work found on site: the provider proposes a new service price with a
 * reason, and the resident approves or declines it. Past proposals stay listed.
 *
 * For an inspection (booking.pricing 'quote') the first proposals are quotes for the whole repair: the
 * inspection fee counts toward it. A declined quote leaves the price at the fee; the provider can send a
 * new one or finish the visit as inspection only. Once a quote is accepted, later proposals are ordinary
 * price changes.
 * `onUpdated(booking, message)` gets the refreshed booking after an action.
 */
const PriceChange = ({ booking, viewer, onUpdated, cardClassName = 'section-card', titleClassName = 'section-title' }) => {
  const adjustments = booking.priceAdjustments ?? [];
  const isProvider = viewer === 'provider';
  const quoteBased = booking.pricing === 'quote';
  const fee = booking.quote?.inspectionFee ?? 0;
  const quoting = isProvider && !!booking.can?.sendQuote;
  const canPropose = isProvider && (booking.can?.proposePrice || quoting);
  // The resident is waiting for the provider's quote (or a new one after declining).
  const awaitingQuote = !isProvider && quoteBased && booking.status === 'in-progress'
    && ['waiting', 'declined'].includes(booking.quote?.status);
  const [showForm, setShowForm] = useState(false);
  const [price, setPrice] = useState('');
  const [reason, setReason] = useState('');
  const [note, setNote] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  if (adjustments.length === 0 && !canPropose && !awaitingQuote) return null;

  const pending = adjustments.find((a) => a.status === 'pending');

  const run = async (request) => {
    setSaving(true);
    setError('');
    try {
      const { data } = await request();
      onUpdated(data.data, data.message);
      return true;
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors)[0][0] : getErrorMessage(err));
      return false;
    } finally {
      setSaving(false);
    }
  };

  const propose = async (e) => {
    e.preventDefault();
    const value = Number(price);
    if (!price || Number.isNaN(value) || value < 1) {
      setError(quoting ? 'Enter your quote for the repair.' : 'Enter the new service price.');
      return;
    }
    if (quoting && value <= fee) {
      setError(`The quote is for the whole repair, with the ${peso(fee)} inspection fee already part of it, so it must be more than ${peso(fee)}.`);
      return;
    }
    if (reason.trim().length < 5) {
      setError(quoting
        ? 'Tell the resident what you found and what the repair includes (at least 5 characters).'
        : 'Tell the resident why the price changed (at least 5 characters).');
      return;
    }
    const ok = await run(() => api.post(`/provider/bookings/${booking.id}/price-change`, { price: value, reason: reason.trim() }));
    if (ok) {
      setShowForm(false);
      setPrice('');
      setReason('');
    }
  };

  const withdraw = () => {
    if (!window.confirm(pending?.kind === 'quote' ? 'Withdraw this quote?' : 'Withdraw this price change?')) return;
    run(() => api.post(`/provider/bookings/${booking.id}/price-change/withdraw`));
  };

  const respond = async (decision) => {
    const ok = await run(() => api.post(`/bookings/${booking.id}/price-change/respond`, { decision, note: note.trim() || undefined }));
    if (ok) setNote('');
  };

  return (
    <div className={cardClassName}>
      <h3 className={titleClassName}>
        <i className={quoteBased ? 'bi bi-clipboard2-check' : 'bi bi-cash-stack'}></i>
        {!quoteBased ? 'Price Changes' : adjustments.some((a) => a.kind === 'change') ? 'Quote & Price Changes' : 'Repair Quote'}
      </h3>

      {awaitingQuote && !pending && (
        <p className="pa-hint pa-waiting">
          <i className="bi bi-hourglass-split"></i>{' '}
          {booking.quote?.status === 'declined'
            ? `You declined the quote. The provider can send a new one, or finish the visit as inspection only (you pay the ${peso(fee)} inspection fee).`
            : `The provider is checking the problem and will send a quote for the repair here. Nothing more is charged unless you accept it.`}
        </p>
      )}

      {pending && pending.kind === 'quote' && !isProvider && booking.can?.respondToPrice && (
        <div className="pa-request">
          <div className="pa-request-title">
            <i className="bi bi-clipboard2-check-fill"></i>
            The provider sent a quote for the repair
          </div>
          <div className="pa-prices">
            <strong>{peso(pending.proposedPrice)}</strong>
            <span className="pa-incl">(includes the {peso(pending.previousPrice)} inspection fee)</span>
          </div>
          <p className="pa-reason">&ldquo;{pending.reason}&rdquo;</p>
          <p className="pa-hint">
            If you accept, you pay {peso(pending.difference)} more than now; the platform fee stays the same. If you
            decline, the provider can send a new quote or finish the visit, and you pay the inspection fee only.
          </p>
          <label htmlFor="pa-note" className="pa-label">Note to the provider (optional)</label>
          <textarea id="pa-note" className="pa-input" rows={2} maxLength={500} value={note}
            onChange={(e) => setNote(e.target.value)} disabled={saving} />
          <div className="pa-actions">
            <button type="button" className="pa-button pa-approve" onClick={() => respond('approve')} disabled={saving}>
              <i className="bi bi-check-lg"></i> Accept quote
            </button>
            <button type="button" className="pa-button pa-decline" onClick={() => respond('decline')} disabled={saving}>
              <i className="bi bi-x-lg"></i> Decline
            </button>
          </div>
        </div>
      )}

      {pending && pending.kind !== 'quote' && !isProvider && booking.can?.respondToPrice && (
        <div className="pa-request">
          <div className="pa-request-title">
            <i className="bi bi-exclamation-circle-fill"></i>
            The provider asked to change the service price
          </div>
          <div className="pa-prices">
            <span className="pa-old">{peso(pending.previousPrice)}</span>
            <i className="bi bi-arrow-right"></i>
            <strong>{peso(pending.proposedPrice)}</strong>
            <span className={pending.difference >= 0 ? 'pa-up' : 'pa-down'}>
              ({pending.difference >= 0 ? '+' : '−'}{peso(Math.abs(pending.difference))})
            </span>
          </div>
          <p className="pa-reason">&ldquo;{pending.reason}&rdquo;</p>
          <p className="pa-hint">
            The platform fee stays the same. If you already paid by e-wallet, you&apos;ll be asked to send only the difference.
          </p>
          <label htmlFor="pa-note" className="pa-label">Note to the provider (optional)</label>
          <textarea id="pa-note" className="pa-input" rows={2} maxLength={500} value={note}
            onChange={(e) => setNote(e.target.value)} disabled={saving} />
          <div className="pa-actions">
            <button type="button" className="pa-button pa-approve" onClick={() => respond('approve')} disabled={saving}>
              <i className="bi bi-check-lg"></i> Approve new price
            </button>
            <button type="button" className="pa-button pa-decline" onClick={() => respond('decline')} disabled={saving}>
              <i className="bi bi-x-lg"></i> Decline
            </button>
          </div>
        </div>
      )}

      {adjustments.length > 0 && (
        <ul className="pa-list">
          {[...adjustments].reverse().map((a) => (
            <li key={a.id} className="pa-item">
              <div className="pa-item-head">
                {a.kind === 'quote' ? (
                  <span>Repair quote <strong>{peso(a.proposedPrice)}</strong> <small>(incl. {peso(a.previousPrice)} inspection)</small></span>
                ) : (
                  <span>{peso(a.previousPrice)} → <strong>{peso(a.proposedPrice)}</strong></span>
                )}
                <span className={`pa-badge ${STATUS[a.status]?.className ?? ''}`}>
                  {a.kind === 'quote' && a.status === 'approved' ? 'Accepted' : (STATUS[a.status]?.label ?? a.status)}
                </span>
              </div>
              <div className="pa-item-reason">{a.reason}</div>
              {a.responseNote && <div className="pa-item-note">Resident&apos;s note: {a.responseNote}</div>}
              <div className="pa-item-date">
                {a.kind === 'quote' ? 'Sent' : 'Proposed'} {formatDateTime(a.createdAt)}
                {a.respondedAt && ` · answered ${formatDateTime(a.respondedAt)}`}
              </div>
              {a.status === 'pending' && isProvider && booking.can?.withdrawPrice && (
                <button type="button" className="pa-link" onClick={withdraw} disabled={saving}>Withdraw</button>
              )}
            </li>
          ))}
        </ul>
      )}

      {quoting && !showForm && (
        <>
          <p className="pa-hint">
            Checked the problem? Send the resident a quote for the whole repair. Your {peso(fee)} inspection fee
            counts toward it. If no repair is needed, or the resident declines, finish the visit as inspection only.
          </p>
          <button type="button" className="pa-button pa-outline" onClick={() => { setShowForm(true); setError(''); }}>
            <i className="bi bi-clipboard2-check"></i> {booking.quote?.status === 'declined' ? 'Send a new quote' : 'Send a quote'}
          </button>
        </>
      )}

      {canPropose && !quoting && !showForm && (
        <>
          <p className="pa-hint">
            Need parts or materials, or found more work than expected? Propose a new service price
            (now {peso(booking.servicePrice)}{booking.quantityLabel ? ` for ${booking.quantityLabel}` : ''}). The resident must approve it.
          </p>
          <button type="button" className="pa-button pa-outline" onClick={() => { setShowForm(true); setError(''); }}>
            <i className="bi bi-pencil-square"></i> Propose a new price
          </button>
        </>
      )}

      {canPropose && showForm && (
        <form className="pa-form" onSubmit={propose} noValidate>
          <label htmlFor="pa-price" className="pa-label">{quoting ? 'Quote for the whole repair (₱)' : 'New service price (₱)'}</label>
          <input id="pa-price" className="pa-input" type="number" min={quoting ? fee + 1 : 1} max="100000" step="0.01" value={price}
            onChange={(e) => { setPrice(e.target.value); setError(''); }} disabled={saving} />
          <label htmlFor="pa-why" className="pa-label">{quoting ? 'What you found and what the repair includes' : 'Reason'}</label>
          <textarea id="pa-why" className="pa-input" rows={3} maxLength={500} value={reason}
            placeholder={quoting
              ? 'e.g. Cracked pipe behind the sink. Replace 1 m of pipe: pipe ₱350, fittings ₱120, labor ₱600.'
              : 'e.g. New faucet ₱450 (receipt in the photos), or two more pipes were leaking and had to be replaced'}
            onChange={(e) => { setReason(e.target.value); setError(''); }} disabled={saving} />
          <p className="pa-hint">
            {quoting
              ? `Enter the total for the repair, parts included, and list each part with its cost. The ${peso(fee)} inspection fee is part of this total, so the quote must be more than ${peso(fee)}. `
              : 'Enter the new total for the whole job, parts included, and list each part with its cost in the reason. '}
            The platform fee ({peso(booking.platformFee)}) does not change.
          </p>
          <div className="pa-actions">
            <button type="submit" className="pa-button pa-approve" disabled={saving}>
              {saving ? 'Sending…' : quoting ? 'Send quote' : 'Send to resident'}
            </button>
            <button type="button" className="pa-button pa-outline" onClick={() => setShowForm(false)} disabled={saving}>Cancel</button>
          </div>
        </form>
      )}

      {error && <p className="pa-error">{error}</p>}
    </div>
  );
};

export default PriceChange;
