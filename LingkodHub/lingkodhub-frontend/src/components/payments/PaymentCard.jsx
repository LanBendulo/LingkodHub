import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { getErrorMessage } from '../../api/client';
import { formatDateTime } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import PaymentStageBadge from './PaymentStageBadge';
import './Payments.css';

/**
 * Payment status for a booking, and the next payment step for whoever is looking:
 * residents send their e-wallet reference number; providers confirm cash.
 * `onUpdated(booking, message)` receives the refreshed booking after an action.
 */
const PaymentCard = ({ booking, viewer, onUpdated, cardClassName = 'section-card', titleClassName = 'section-title' }) => {
  const payment = booking.payment;
  const [reference, setReference] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [copied, setCopied] = useState(false);

  if (!payment) return null;

  const isResident = viewer === 'resident';
  const receiptPath = isResident ? `/resident/bookings/${booking.id}/receipt` : `/provider/booking/${booking.id}/receipt`;

  const run = async (request) => {
    setSaving(true);
    setError('');
    try {
      const { data } = await request();
      setReference('');
      onUpdated(data.data, data.message);
    } catch (err) {
      setError(err.response?.data?.errors?.reference_number?.[0] ?? getErrorMessage(err));
    } finally {
      setSaving(false);
    }
  };

  const submitReference = (e) => {
    e.preventDefault();
    if (!reference.trim()) {
      setError('Please enter the reference number from your receipt.');
      return;
    }
    run(() => api.post(`/bookings/${booking.id}/payment`, { reference_number: reference.trim() }));
  };

  const confirmCash = () => run(() => api.post(`/provider/bookings/${booking.id}/payment/confirm-cash`));

  const copyNumber = async () => {
    try {
      await navigator.clipboard.writeText(payment.payTo.accountNumber);
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      // Clipboard blocked: the number is still on screen.
    }
  };

  const message = (() => {
    switch (payment.stage) {
      case 'awaiting-payment':
        if (!isResident) return `The resident pays LingkodHub by ${payment.methodLabel}. You'll get your share in your payout.`;
        return booking.can?.pay ? null : `You can pay by ${payment.methodLabel} once the provider accepts your booking. You don't pay anything yet.`;
      case 'for-verification':
        return isResident
          ? `We're checking your ${payment.methodLabel} payment (reference ${payment.referenceNumber}). We'll let you know once it's confirmed.`
          : `The resident sent their ${payment.methodLabel} payment. LingkodHub is checking it.`;
      case 'cash-due':
        return isResident
          ? `Pay ${peso(payment.amount)} in cash to the provider when the job is done.`
          : `Collect ${peso(payment.amount)} in cash from the resident, then confirm it here.`;
      case 'paid':
        return `Paid${payment.paidAt ? ` on ${formatDateTime(payment.paidAt)}` : ''}.`;
      case 'refund-due':
        return isResident
          ? `This booking was ${booking.status}. LingkodHub will send your ${peso(payment.amount)} back to your ${payment.methodLabel}.`
          : `This booking was ${booking.status}. LingkodHub will refund the resident.`;
      case 'refunded':
        return `Refunded on ${formatDateTime(payment.refundedAt)}${payment.refundReference ? ` (reference ${payment.refundReference})` : ''}.`;
      default:
        return 'No payment was taken for this booking.';
    }
  })();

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

      {payment.remarks && isResident && (
        <div className="pc-alert pc-alert-danger">
          <i className="bi bi-exclamation-triangle-fill"></i>
          <span>We couldn&apos;t confirm your last payment. {payment.remarks}</span>
        </div>
      )}

      {message && <p className="pc-message">{message}</p>}

      {isResident && booking.can?.pay && payment.payTo && (
        <form className="pc-pay" onSubmit={submitReference}>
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
          <button type="submit" className="pc-button" disabled={saving}>
            {saving ? 'Sending…' : 'I have paid'}
          </button>
        </form>
      )}
      {isResident && booking.can?.pay && !payment.payTo && (
        <p className="pc-message">{payment.methodLabel} payments are not available right now. Please message the provider to pay in cash.</p>
      )}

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
