import { Link, useParams } from 'react-router-dom';
import { useBooking } from '../../hooks/useBooking';
import PaymentStageBadge from '../../components/payments/PaymentStageBadge';
import { formatBookingDate, formatBookingTime, formatDateTime } from '../../utils/bookings';
import { peso } from '../../utils/providers';
import Logo from '../../components/common/Logo';
import '../../components/payments/Payments.css';

/** Printable receipt for a paid booking. `viewer` is 'resident' or 'provider'. */
const PaymentReceipt = ({ viewer }) => {
  const { bookingId } = useParams();
  const isResident = viewer === 'resident';
  const apiPath = isResident ? `/bookings/${bookingId}` : `/provider/bookings/${bookingId}`;
  const backPath = isResident ? `/resident/bookings/${bookingId}` : `/provider/booking/${bookingId}`;
  const { booking, error } = useBooking(apiPath);
  const payment = booking?.payment;
  // Extra charges (the price went up after the e-wallet payment was sent). Unsent ones that were dropped are left out.
  const extras = (booking?.extraPayments ?? []).filter((extra) => extra.stage !== 'failed');
  const settled = (p) => ['paid', 'refund-due', 'refunded'].includes(p.stage);
  const totalPaid = payment ? [payment, ...extras].filter((p, i) => i === 0 || settled(p)).reduce((sum, p) => sum + p.amount, 0) : 0;
  // Part of the payment sent back while the job still counted as done.
  const refunds = booking?.refunds ?? [];
  // The price agreed on site (the last approved price change or quote), split into labour and parts if it has the split.
  const lastAgreed = [...(booking?.priceAdjustments ?? [])].reverse().find((a) => a.status === 'approved');
  const breakdown = lastAgreed && lastAgreed.labor !== null && lastAgreed.labor !== undefined ? lastAgreed : null;
  const refunded = refunds.reduce((sum, r) => sum + r.amount, 0);

  let body;
  if (error) {
    body = <div className="pc-receipt"><p className="pc-empty">{error}</p></div>;
  } else if (!booking) {
    body = <div className="pc-receipt"><p className="pc-empty">Loading receipt…</p></div>;
  } else if (!booking.can?.receipt) {
    body = (
      <div className="pc-receipt">
        <p className="pc-empty">There is no receipt yet. A receipt is available once the payment is confirmed.</p>
      </div>
    );
  } else {
    body = (
      <div className="pc-receipt">
        <div className="pc-receipt-head">
          <div>
            <div className="pc-receipt-brand"><Logo size={34} /></div>
            <div className="pc-receipt-sub">Home services marketplace · Davao City</div>
          </div>
          <div className="pc-receipt-title">
            PAYMENT RECEIPT
            <div className="pc-receipt-sub">{payment.receiptNumber}</div>
          </div>
        </div>

        <div className="pc-receipt-row"><span>Booking</span><span>{booking.reference}</span></div>
        <div className="pc-receipt-row"><span>Date paid</span><span>{payment.paidAt ? formatDateTime(payment.paidAt) : '—'}</span></div>
        <div className="pc-receipt-row"><span>Paid by</span><span>{booking.resident.name}</span></div>
        <div className="pc-receipt-row"><span>Payment method</span><span>{payment.methodLabel}</span></div>
        {payment.referenceNumber && (
          <div className="pc-receipt-row"><span>{payment.methodLabel} reference</span><span>{payment.referenceNumber}</span></div>
        )}

        <div className="pc-receipt-section">
          <div className="pc-receipt-row"><span>Service</span><span>{booking.service.name}</span></div>
          {booking.priceUnit && (
            <div className="pc-receipt-row">
              <span>Quantity</span>
              <span>{booking.quantityLabel}{booking.priceChanged ? ` (booked at ${peso(booking.unitPrice)} each; price changed on site)` : ` × ${peso(booking.unitPrice)}`}</span>
            </div>
          )}
          <div className="pc-receipt-row"><span>Provider</span><span>{booking.provider.businessName}</span></div>
          <div className="pc-receipt-row">
            <span>Schedule</span>
            <span>{formatBookingDate(booking.date)} at {formatBookingTime(booking.time)}</span>
          </div>
        </div>

        <div className="pc-receipt-section">
          {breakdown ? (
            <>
              <div className="pc-receipt-row"><span>Labour</span><span>{peso(breakdown.labor)}</span></div>
              {breakdown.parts.map((part, i) => (
                <div key={i} className="pc-receipt-row">
                  <span>{part.quantity} × {part.name} ({peso(part.price)} each)</span><span>{peso(part.amount)}</span>
                </div>
              ))}
              {Math.abs(breakdown.proposedPrice - booking.servicePrice) > 0.005 && (
                <div className="pc-receipt-row"><span>Amount taken off when a reported problem was settled</span><span>−{peso(breakdown.proposedPrice - booking.servicePrice)}</span></div>
              )}
              <div className="pc-receipt-row"><span>Service price</span><span>{peso(booking.servicePrice)}</span></div>
            </>
          ) : (
            <div className="pc-receipt-row"><span>Service price (labor)</span><span>{peso(booking.servicePrice)}</span></div>
          )}
          <div className="pc-receipt-row"><span>Platform fee</span><span>{peso(booking.platformFee)}</span></div>
          {extras.length > 0 && (
            <div className="pc-receipt-row"><span>First payment</span><span>{peso(payment.amount)}</span></div>
          )}
          {extras.map((extra) => (
            <div key={extra.id} className="pc-receipt-row">
              <span>
                Extra charge{extra.referenceNumber ? ` (${extra.methodLabel} ref. ${extra.referenceNumber})` : ''}
                {!settled(extra) && <> · <PaymentStageBadge stage={extra.stage} /></>}
              </span>
              <span>{peso(extra.amount)}</span>
            </div>
          ))}
          <div className="pc-receipt-total"><span>Total paid</span><span>{peso(totalPaid)}</span></div>
          {refunds.map((r) => (
            <div key={r.id} className="pc-receipt-row">
              <span>
                Refund: {r.sourceLabel.toLowerCase()}
                {r.stage === 'refunded'
                  ? ` (sent ${formatDateTime(r.refundedAt)}${r.refundReference ? `, ref. ${r.refundReference}` : ''})`
                  : <> · <PaymentStageBadge stage={r.stage} /></>}
              </span>
              <span>−{peso(r.amount)}</span>
            </div>
          ))}
          {refunds.length > 0 && (
            <div className="pc-receipt-total"><span>Paid after refunds</span><span>{peso(totalPaid - refunded)}</span></div>
          )}
          {booking.refundOnCompletion > 0 && (
            <div className="pc-receipt-row">
              <span>To be refunded when the job is done (the price went down)</span>
              <span>−{peso(booking.refundOnCompletion)}</span>
            </div>
          )}
        </div>

        {payment.stage !== 'paid' && (
          <div className="pc-receipt-stamp">
            <PaymentStageBadge stage={payment.stage} />
            {payment.refundedAt && (
              <div className="pc-receipt-sub" style={{ marginTop: '0.5rem' }}>
                Refunded on {formatDateTime(payment.refundedAt)}
                {payment.refundReference ? ` · reference ${payment.refundReference}` : ''}
              </div>
            )}
          </div>
        )}

        <p className="pc-receipt-note">
          {payment.method === 'cash'
            ? `Paid in cash to ${booking.provider.businessName}; confirmed by the provider.`
            : 'Paid to LingkodHub and confirmed by a LingkodHub admin.'}
          {' '}This is a system-generated receipt.
        </p>
      </div>
    );
  }

  return (
    <div className="pc-receipt-page">
      <div className="pc-receipt-toolbar">
        <Link to={backPath} className="pc-toolbar-button">
          <i className="bi bi-arrow-left"></i>
          Back to booking
        </Link>
        {booking?.can?.receipt && (
          <button type="button" className="pc-toolbar-button" onClick={() => window.print()}>
            <i className="bi bi-printer"></i>
            Print / Save as PDF
          </button>
        )}
      </div>
      {body}
    </div>
  );
};

export default PaymentReceipt;
