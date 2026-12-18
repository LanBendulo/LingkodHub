import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { getErrorMessage } from '../../api/client';
import { formatDateTime } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import PaymentStageBadge from './PaymentStageBadge';
import './Payments.css';

/** The e-wallet steps for one payment: where to send it, then the reference number. */
const PayForm = ({ payment, saving, onSubmit }) => {
  const [reference, setReference] = useState('');
  const [error, setError] = useState('');
  const [copied, setCopied] = useState(false);

  if (!payment.payTo) {
    return <p className="pc-message">{payment.methodLabel} payments are not available right now. Please message the provider to pay in cash.</p>;
  }

  const copyNumber = async () => {
    try {
      await navigator.clipboard.writeText(payment.payTo.accountNumber);
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      // Clipboard blocked: the number is still on screen.
    }
  };

  const submit = async (e) => {
    e.preventDefault();
    if (!reference.trim()) {
      setError('Please enter the reference number from your receipt.');
      return;
    }
    setError('');
    const failure = await onSubmit(payment, reference.trim());
    if (failure) setError(failure);
    else setReference('');
  };

  return (
    <form className="pc-pay" onSubmit={submit}>
      <ol className="pc-steps">
        <li>
          Send <strong>{peso(payment.amount)}</strong> by {payment.methodLabel} to:
          <div className="pc-account">
            <div>
              <div className="pc-account-name">{payment.payTo.accountName}</div>
              <div className="pc-account-number">{payment.payTo.accountNumber}</div>
            </div>
            <button type="button" className="pc-copy" onClick={copyNumber}>
              <i className={`bi ${copied ? 'bi-check2' : 'bi-copy'}`}></i>
              {copied ? 'Copied' : 'Copy'}
            </button>
          </div>
        </li>
        <li>
          Enter the reference number from your {payment.methodLabel} receipt:
          <input
            className="pc-input"
            value={reference}
            onChange={(e) => { setReference(e.target.value); setError(''); }}
            placeholder="e.g. 1012345678901"
            maxLength={40}
            aria-label="Reference number"
          />
        </li>
      </ol>
      {error && <div className="pc-alert pc-alert-danger"><span>{error}</span></div>}
      <button type="submit" className="pc-button" disabled={saving}>
        {saving ? 'Sending…' : 'I have paid'}
      </button>
    </form>
  );
};

/**
 * Payment status for a booking, and the next payment step for whoever is looking:
 * residents send their e-wallet reference number; providers confirm cash.
 * When the price went up after the e-wallet payment was sent, the difference is an
 * "extra charge" payment with its own steps.
 * `onUpdated(booking, message)` receives the refreshed booking after an action.
 */
const PaymentCard = ({ booking, viewer, onUpdated, cardClassName = 'section-card', titleClassName = 'section-title' }) => {
  const payment = booking.payment;
  const extras = booking.extraPayments ?? [];
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  if (!payment) return null;

  const isResident = viewer === 'resident';
  const receiptPath = isResident ? `/resident/bookings/${booking.id}/receipt` : `/provider/booking/${booking.id}/receipt`;
  const canPay = (p) => isResident && booking.can?.pay && p.stage === 'awaiting-payment';

  const sendReference = async (p, reference) => {
    setSaving(true);
    try {
      const { data } = await api.post(`/bookings/${booking.id}/payment`, { reference_number: reference, payment_id: p.id });
      onUpdated(data.data, data.message);
      return null;
    } catch (err) {
      return err.response?.data?.errors?.reference_number?.[0] ?? getErrorMessage(err);
    } finally {
      setSaving(false);
    }
  };

  const confirmCash = async () => {
    setSaving(true);
    setError('');
    try {
      const { data } = await api.post(`/provider/bookings/${booking.id}/payment/confirm-cash`);
      onUpdated(data.data, data.message);
    } catch (err) {
      setError(getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const describe = (p, extra) => {
    const what = extra ? 'extra charge' : 'payment';
    switch (p.stage) {
      case 'awaiting-payment':
        if (!isResident) return extra
          ? `The resident still has to send the extra ${peso(p.amount)} by ${p.methodLabel}.`
          : `The resident pays LingkodHub by ${p.methodLabel}. You'll get your share in your payout.`;
        if (canPay(p)) return extra ? 'The price went up after you paid. Please send the difference.' : null;
        return `You can pay by ${p.methodLabel} once the provider accepts your booking. You don't pay anything yet.`;
      case 'for-verification':
        return isResident
          ? `We're checking your ${p.methodLabel} ${what} (reference ${p.referenceNumber}). We'll let you know once it's confirmed.`
          : `The resident sent their ${p.methodLabel} ${what}. LingkodHub is checking it.`;
      case 'cash-due':
        return isResident
          ? `Pay ${peso(p.amount)} in cash to the provider when the job is done.`
          : `Collect ${peso(p.amount)} in cash from the resident, then confirm it here.`;
      case 'paid':
        return `Paid${p.paidAt ? ` on ${formatDateTime(p.paidAt)}` : ''}.`;
      case 'refund-due':
        return isResident
          ? `This booking was ${booking.status}. LingkodHub will send your ${peso(p.amount)} back to your ${p.methodLabel}.`
          : `This booking was ${booking.status}. LingkodHub will refund the resident.`;
      case 'refunded':
        return `Refunded on ${formatDateTime(p.refundedAt)}${p.refundReference ? ` (reference ${p.refundReference})` : ''}.`;
      default:
        return extra ? 'This extra charge was not taken.' : 'No payment was taken for this booking.';
    }
  };

  const remarks = (p) => p.remarks && isResident && (
    <div className="pc-alert pc-alert-danger">
      <i className="bi bi-exclamation-triangle-fill"></i>
      <span>We couldn&apos;t confirm your last payment. {p.remarks}</span>
    </div>
  );

  const mainMessage = describe(payment, false);
  const refunds = booking.refunds ?? [];
  const cash = payment.method === 'cash';
  const refundNote = (r) => {
    if (r.stage === 'refunded') return `Sent back on ${formatDateTime(r.refundedAt)}${r.refundReference ? ` (reference ${r.refundReference})` : ''}.`;
    if (isResident) return 'LingkodHub will send this back to you.';
    return cash ? 'You kept the cash, so LingkodHub refunds the resident and takes this from your balance.' : 'It comes out of your share for this job.';
  };

  return (
    <div className={cardClassName}>
      <h3 className={titleClassName}>
        <i className="bi bi-wallet2"></i>
        Payment
      </h3>

      <div className="pc-summary">
        <div>
          <div className="pc-method">{payment.methodLabel}</div>
          <div className="pc-amount">{peso(payment.amount)}</div>
        </div>
        <PaymentStageBadge stage={payment.stage} />
      </div>

      {!isResident && (
        <div className="pc-split">
          <span>Your price {peso(booking.servicePrice)}</span>
          <span>Platform fee {peso(booking.platformFee)}</span>
        </div>
      )}

      {remarks(payment)}
      {mainMessage && <p className="pc-message">{mainMessage}</p>}
      {canPay(payment) && <PayForm payment={payment} saving={saving} onSubmit={sendReference} />}

      {extras.map((extra) => (
        <div key={extra.id} className="pc-extra">
          <div className="pc-summary">
            <div>
              <div className="pc-method">Extra charge · {extra.methodLabel}</div>
              <div className="pc-amount">{peso(extra.amount)}</div>
            </div>
            <PaymentStageBadge stage={extra.stage} />
          </div>
          {remarks(extra)}
          <p className="pc-message">{describe(extra, true)}</p>
          {canPay(extra) && <PayForm payment={extra} saving={saving} onSubmit={sendReference} />}
        </div>
      ))}

      {(extras.length > 0 || refunds.length > 0 || booking.refundOnCompletion > 0) && (
        <div className="pc-split">
          <span>Booking total</span>
          <strong>{peso(booking.totalAmount)}</strong>
        </div>
      )}

      {booking.refundOnCompletion > 0 && (
        <div className="pc-alert pc-alert-info">
          <i className="bi bi-arrow-counterclockwise"></i>
          <span>
            {isResident
              ? `The price went down after you paid, so you paid ${peso(booking.refundOnCompletion)} more than the new total. LingkodHub will send it back once the job is done.`
              : `The resident paid ${peso(booking.refundOnCompletion)} more than the new total. LingkodHub refunds it once the job is done, ${cash ? 'charged to your balance (you kept the cash)' : 'from your share'}.`}
          </span>
        </div>
      )}

      {refunds.map((r) => (
        <div key={r.id} className="pc-extra">
          <div className="pc-summary">
            <div>
              <div className="pc-method">Refund · {r.sourceLabel}</div>
              <div className="pc-amount">−{peso(r.amount)}</div>
            </div>
            <PaymentStageBadge stage={r.stage} />
          </div>
          <p className="pc-message">{r.reason}</p>
          <p className="pc-message pc-muted">{refundNote(r)}</p>
        </div>
      ))}

      {!isResident && booking.can?.confirmCash && (
        <button type="button" className="pc-button" onClick={confirmCash} disabled={saving}>
          <i className="bi bi-cash-coin"></i>
          {saving ? 'Saving…' : 'Confirm cash received'}
        </button>
      )}

      {error && <div className="pc-alert pc-alert-danger"><span>{error}</span></div>}

      {booking.can?.receipt && (
        <Link to={receiptPath} className="pc-link">
          <i className="bi bi-receipt"></i>
          View receipt
        </Link>
      )}
    </div>
  );
};

export default PaymentCard;
