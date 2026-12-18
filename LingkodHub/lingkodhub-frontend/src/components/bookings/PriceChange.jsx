import { useState } from 'react';
import api, { getErrorMessage } from '../../api/client';
import { formatDateTime } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import './PriceChange.css';

const NEW_PART = { name: '', quantity: '1', price: '' };
const money = (value) => Math.round(value * 100) / 100;

/** Labour and parts of a proposal (nothing for proposals made before the breakdown existed). */
export const PriceBreakdown = ({ adjustment }) => {
  if (adjustment.labor === null || adjustment.labor === undefined) return null;
  return (
    <table className="pa-breakdown">
      <tbody>
        <tr><td>Labour</td><td className="pa-num">{peso(adjustment.labor)}</td></tr>
        {adjustment.parts.map((part, i) => (
          <tr key={i}>
            <td>{part.quantity} × {part.name} <span className="pa-each">({peso(part.price)} each)</span></td>
            <td className="pa-num">{peso(part.amount)}</td>
          </tr>
        ))}
        {adjustment.parts.length > 0 && (
          <tr className="pa-breakdown-total"><td>Total</td><td className="pa-num">{peso(adjustment.proposedPrice)}</td></tr>
        )}
      </tbody>
    </table>
  );
};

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
  const [labor, setLabor] = useState('');
  const [parts, setParts] = useState([]);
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

  const laborValue = Number(labor) || 0;
  const partsTotal = money(parts.reduce((sum, part) => sum + (Number(part.quantity) || 0) * (Number(part.price) || 0), 0));
  const total = money(laborValue + partsTotal);
  const updatePart = (index, patch) => { setParts(parts.map((part, i) => (i === index ? { ...part, ...patch } : part))); setError(''); };

  const propose = async (e) => {
    e.preventDefault();
    if (labor === '' || Number.isNaN(Number(labor)) || Number(labor) < 0) {
      setError('Enter the price for your labour (0 if you only charge for parts).');
      return;
    }
    const badPart = parts.findIndex((part) => !part.name.trim() || !Number.isInteger(Number(part.quantity)) || Number(part.quantity) < 1
      || Number(part.quantity) > 100 || part.price === '' || Number(part.price) < 0);
    if (badPart >= 0) {
      setError(`Part ${badPart + 1}: enter its name, how many (1 to 100) and the price of each.`);
      return;
    }
    const value = total;
    if (value < 1) {
      setError(quoting ? 'Enter your quote for the repair.' : 'Enter the price for your labour, parts or both.');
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
    const ok = await run(() => api.post(`/provider/bookings/${booking.id}/price-change`, {
      labor: laborValue,
      parts: parts.map((part) => ({ name: part.name.trim(), quantity: Number(part.quantity), price: Number(part.price) })),
      reason: reason.trim(),
    }));
    if (ok) {
      setShowForm(false);
      setLabor('');
      setParts([]);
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
          <PriceBreakdown adjustment={pending} />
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
          <PriceBreakdown adjustment={pending} />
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
              {!(a.status === 'pending' && !isProvider && booking.can?.respondToPrice) && <PriceBreakdown adjustment={a} />}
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
            Need parts or materials, or found more work than expected? Propose a new price for the whole job, with your labour and
            each part listed (now {peso(booking.servicePrice)}{booking.quantityLabel ? ` for ${booking.quantityLabel}` : ''}). The resident must approve it.
          </p>
          <button type="button" className="pa-button pa-outline" onClick={() => { setShowForm(true); setError(''); }}>
            <i className="bi bi-pencil-square"></i> Propose a new price
          </button>
        </>
      )}

      {canPropose && showForm && (
        <form className="pa-form" onSubmit={propose} noValidate>
          <label htmlFor="pa-labor" className="pa-label">
            {quoting ? 'Labour for the whole repair (₱)' : 'Labour for the whole job (₱)'}
          </label>
          <input id="pa-labor" className="pa-input" type="number" min="0" max="100000" step="0.01" value={labor}
            onChange={(e) => { setLabor(e.target.value); setError(''); }} disabled={saving} />

          <div className="pa-label">Parts and materials</div>
          {parts.length === 0 && <p className="pa-hint">No parts. Add each part you bought, with its price.</p>}
          {parts.map((part, i) => (
            <div key={i} className="pa-part">
              <input className="pa-input pa-part-name" placeholder="e.g. Faucet cartridge" maxLength={100} aria-label={`Part ${i + 1} name`}
                value={part.name} onChange={(e) => updatePart(i, { name: e.target.value })} disabled={saving} />
              <input className="pa-input pa-part-qty" type="number" min="1" max="100" step="1" aria-label={`Part ${i + 1} quantity`}
                value={part.quantity} onChange={(e) => updatePart(i, { quantity: e.target.value })} disabled={saving} />
              <span className="pa-part-x">×</span>
              <input className="pa-input pa-part-price" type="number" min="0" step="0.01" placeholder="₱ each" aria-label={`Part ${i + 1} price each`}
                value={part.price} onChange={(e) => updatePart(i, { price: e.target.value })} disabled={saving} />
              <button type="button" className="pa-part-remove" onClick={() => setParts(parts.filter((_, j) => j !== i))}
                disabled={saving} aria-label={`Remove part ${i + 1}`}>
                <i className="bi bi-x-lg"></i>
              </button>
            </div>
          ))}
          {parts.length < 20 && (
            <button type="button" className="pa-link pa-add-part" onClick={() => { setParts([...parts, { ...NEW_PART }]); setError(''); }} disabled={saving}>
              <i className="bi bi-plus-lg"></i> Add a part
            </button>
          )}

          <div className="pa-total">
            <span>{quoting ? 'Quote' : 'New price'}{partsTotal > 0 ? ` (labour ${peso(laborValue)} + parts ${peso(partsTotal)})` : ''}</span>
            <strong>{peso(total)}</strong>
          </div>

          <label htmlFor="pa-why" className="pa-label">{quoting ? 'What you found and what the repair includes' : 'Reason'}</label>
          <textarea id="pa-why" className="pa-input" rows={3} maxLength={500} value={reason}
            placeholder={quoting
              ? 'e.g. Cracked pipe behind the sink; 1 m of pipe has to be replaced.'
              : 'e.g. The cartridge was cracked and had to be replaced (receipt in the photos).'}
            onChange={(e) => { setReason(e.target.value); setError(''); }} disabled={saving} />
          <p className="pa-hint">
            {quoting
              ? `The quote is for the whole repair. Your ${peso(fee)} inspection fee is part of it, so it must be more than ${peso(fee)}. `
              : 'This replaces the current price for the whole job. '}
            The resident sees each line. The platform fee ({peso(booking.platformFee)}) does not change.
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
