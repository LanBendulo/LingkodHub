import { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderAvatar from '../../../components/marketplace/ProviderAvatar';
import { Stars } from '../../../components/reviews/Stars';
import ReviewModal from '../../../components/reviews/ReviewModal';
import ReviewReply, { EditedTag } from '../../../components/reviews/ReviewReply';
import { formatReviewDate } from '../../../utils/reviews';
import BookingChat from '../../../components/messages/BookingChat';
import PaymentCard from '../../../components/payments/PaymentCard';
import JobConfirmation from '../../../components/bookings/JobConfirmation';
import WorkPhotos from '../../../components/bookings/WorkPhotos';
import PriceChange from '../../../components/bookings/PriceChange';
import Reschedule from '../../../components/bookings/Reschedule';
import BookingProgress from '../../../components/bookings/BookingProgress';
import PaymentStageBadge from '../../../components/payments/PaymentStageBadge';
import api, { getErrorMessage } from '../../../api/client';
import { useBooking } from '../../../hooks/useBooking';
import { QUOTE_NOTE, formatRating, perUnit, peso } from '../../../utils/providers';
import {
  buildTimeline, formatBookingDate, formatBookingTime, formatDateTime, formatTimeRange, isClosedStatus, paymentLabel, residentTodo, statusMeta,
} from '../../../utils/bookings';
import { residentNextStep } from './nextStep';
import './BookingDetails.css';

// Cards from the shared booking components use the resident card style.
const CARD = { cardClassName: 'rx-card bd-card', titleClassName: 'bd-card-title' };

const scrollTo = (id) => {
  const target = document.getElementById(id);
  if (!target) return;
  target.scrollIntoView({ behavior: 'smooth', block: 'start' });
  // Move keyboard focus there too, without a second jump.
  target.querySelector('button, textarea, input, a[href]')?.focus({ preventScroll: true });
};

const PageFrame = ({ children }) => (
  <MarketplaceLayout>
    <div className="rx-page bd-page">
      <div className="marketplace-container">{children}</div>
    </div>
  </MarketplaceLayout>
);

const BookingDetails = () => {
  const navigate = useNavigate();
  const { bookingId } = useParams();
  const [searchParams, setSearchParams] = useSearchParams();
  const { booking, error, notFound, setBooking, reload } = useBooking(`/bookings/${bookingId}`);

  const showCancelModal = searchParams.get('cancel') === '1' && !!booking?.can?.cancel;
  const [cancelReason, setCancelReason] = useState('');
  const [cancelling, setCancelling] = useState(false);
  const [actionError, setActionError] = useState('');
  const [notice, setNotice] = useState('');

  // ?review=1 writes a new review; ?review=edit changes the one already posted.
  const reviewParam = searchParams.get('review');
  const reviewMode = reviewParam === '1' && booking?.can?.review ? 'new'
    : reviewParam === 'edit' && booking?.review?.canEdit ? 'edit' : null;

  const openCancel = () => { setActionError(''); setSearchParams({ cancel: '1' }, { replace: true }); };
  const closeCancel = () => setSearchParams({}, { replace: true });
  const openReview = () => { setActionError(''); setSearchParams({ review: '1' }, { replace: true }); };
  const openEditReview = () => setSearchParams({ review: 'edit' }, { replace: true });
  const closeReview = closeCancel;
  const updated = (next, message) => { setBooking(next); setNotice(message); };

  const reviewSaved = (_review, message) => {
    setNotice(message);
    closeReview();
    reload(); // picks up the review and the provider's new rating
  };

  const confirmCancelBooking = async () => {
    if (booking.isLateToCancel && cancelReason.trim().length < 5) {
      setActionError('Please tell the provider why you are cancelling (at least 5 characters).');
      return;
    }
    setCancelling(true);
    setActionError('');
    try {
      const { data } = await api.post(`/bookings/${bookingId}/cancel`, { reason: cancelReason.trim() || null });
      updated(data.data, data.message);
      closeCancel();
    } catch (err) {
      setActionError(getErrorMessage(err));
    } finally {
      setCancelling(false);
    }
  };

  if (!booking) {
    return (
      <PageFrame>
        <div className="rx-card rx-empty">
          {notFound ? (
            <>
              <h3>Booking not found</h3>
              <p><Link to="/resident/bookings" className="rx-link">Back to My Bookings</Link></p>
            </>
          ) : (
            <p className={error ? 'bd-error' : undefined}>{error || 'Loading booking…'}</p>
          )}
        </div>
      </PageFrame>
    );
  }

  const badge = statusMeta(booking.status);
  const history = buildTimeline(booking).filter((item) => item.done);
  const isClosed = isClosedStatus(booking.status);
  const todo = residentTodo(booking);
  const step = residentNextStep(booking);
  const rescheduleOpen = (booking.reschedules ?? []).some((r) => r.status === 'pending');
  const provider = booking.provider;
  const rebook = () => navigate('/resident/book-service', {
    state: { provider: { id: provider.id }, service: { id: booking.service.id } },
  });

  const runStepAction = (action) => {
    if (action.target) scrollTo(action.target);
    else if (action.kind === 'review') openReview();
    else if (action.kind === 'rebook') rebook();
    else navigate('/resident/find-services');
  };

  const priceLabel = !booking.quote ? 'Service price' : booking.quote.status === 'approved' ? 'Repair (accepted quote)' : 'Inspection fee';
  const priceNote = !booking.quote
    ? 'The price was set when you booked and covers the work only. If parts, materials or extra work are needed, the provider must ask you to approve a new price here first.'
    : booking.quote.status === 'approved'
      ? 'You accepted the provider\'s quote, and the inspection fee is part of it. If more work is needed, the provider must ask you to approve a new price here first.'
      : ['for-confirmation', 'completed', 'disputed'].includes(booking.status)
        ? 'The visit ended as inspection only: no repair was done, so you pay the inspection fee only.'
        : QUOTE_NOTE;

  const reschedule = (
    <div id="bd-reschedule" className="bd-anchor">
      <Reschedule booking={booking} viewer="resident" onUpdated={updated} {...CARD} />
    </div>
  );
  const priceChange = (
    <div id="bd-price" className="bd-anchor">
      <PriceChange booking={booking} viewer="resident" onUpdated={updated} {...CARD} />
    </div>
  );

  return (
    <PageFrame>
      <ol className="rx-crumbs">
        <li><Link to="/resident/bookings">My Bookings</Link></li>
        <li aria-hidden="true"><i className="bi bi-chevron-right"></i></li>
        <li aria-current="page">{booking.reference}</li>
      </ol>

      <header className="bd-head">
        <div>
          <h1>Booking {booking.reference}</h1>
          <p className="bd-head-meta">
            <span className="rx-pill" style={{ color: badge.color, background: badge.bg }}>
              <i className={`bi ${badge.icon}`} aria-hidden="true"></i>
              {badge.longLabel}
            </span>
            <span>Requested {formatDateTime(booking.createdAt)}</span>
          </p>
        </div>
      </header>

      {notice && (
        <div className="bd-notice" role="status">
          <i className="bi bi-check-circle-fill" aria-hidden="true"></i>
          <span>{notice}</span>
          <button type="button" className="bd-notice-close" onClick={() => setNotice('')} aria-label="Dismiss">
            <i className="bi bi-x-lg"></i>
          </button>
        </div>
      )}

      {/* What happens next */}
      <section className={`bd-next is-${step.tone}`} aria-label="What happens next">
        <span className="bd-next-icon" aria-hidden="true"><i className={`bi ${step.icon}`}></i></span>
        <div className="bd-next-body">
          <h2>{step.title}</h2>
          <p>{step.text}</p>
        </div>
        {step.action && (
          <button
            type="button"
            className={`rx-btn ${step.tone === 'todo' || step.action.kind === 'review' ? 'rx-btn-primary' : 'rx-btn-secondary'} bd-next-action`}
            onClick={() => runStepAction(step.action)}
          >
            <i className={`bi ${step.action.icon}`} aria-hidden="true"></i>
            {step.action.label}
          </button>
        )}
      </section>

      <div className="rx-card bd-progress">
        <BookingProgress booking={booking} />
      </div>

      {/* Summary: what, when, where, how much, and who */}
      <section className="rx-card bd-summary" aria-label="Booking summary">
        <div className="bd-summary-top">
          <span className="bd-service-icon" aria-hidden="true">
            <i className={`bi ${booking.service.categoryIcon || 'bi-tools'}`}></i>
          </span>
          <div className="bd-service">
            <p className="bd-category">{booking.service.category}</p>
            <h2>{booking.service.name}</h2>
            {booking.quantityLabel && <p className="bd-quantity">{booking.quantityLabel}</p>}
            {booking.quote && booking.quote.status !== 'approved' && <p className="bd-quantity">Inspection visit, repair quoted on site</p>}
          </div>
          <div className="bd-total">
            <span>Total</span>
            <strong>{peso(booking.totalAmount)}</strong>
          </div>
        </div>

        <dl className="bd-facts">
          <div>
            <dt><i className="bi bi-calendar-event" aria-hidden="true"></i>When</dt>
            <dd>
              {formatBookingDate(booking.date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}
              <span className="bd-sub">{formatTimeRange(booking)}</span>
              {booking.can?.reschedule && !rescheduleOpen && (
                <button type="button" className="rx-link bd-inline-link" onClick={() => scrollTo('bd-reschedule')}>
                  {booking.status === 'pending' ? 'Change' : 'Ask for a new time'}
                </button>
              )}
            </dd>
          </div>
          <div>
            <dt>
              <i className={`bi ${booking.actualTime ? 'bi-stopwatch' : 'bi-hourglass-split'}`} aria-hidden="true"></i>
              {booking.actualTime ? 'Time taken' : 'Time needed'}
            </dt>
            <dd>{booking.actualTime ?? `Up to ${booking.duration}`}</dd>
          </div>
          <div>
            <dt><i className="bi bi-geo-alt" aria-hidden="true"></i>Where</dt>
            <dd>
              {booking.address}
              <span className="bd-sub">{booking.barangay}, Davao City</span>
            </dd>
          </div>
          <div>
            <dt><i className="bi bi-wallet2" aria-hidden="true"></i>Payment</dt>
            <dd>
              {paymentLabel(booking.payment?.method)}
              {booking.payment && <span className="bd-sub"><PaymentStageBadge stage={booking.payment.stage} /></span>}
            </dd>
          </div>
        </dl>

        <div className="bd-provider">
          <ProviderAvatar provider={provider} className="bd-avatar" style={{ fontSize: '0.875rem' }} />
          <div className="bd-provider-info">
            <p className="bd-provider-name">
              {provider.businessName}
              {provider.isVerified && (
                <i className="bi bi-patch-check-fill bd-verified" title="Approved by LingkodHub" aria-label="Approved by LingkodHub"></i>
              )}
            </p>
            <p className="bd-provider-meta">
              by {provider.ownerName}
              <span aria-hidden="true">·</span>
              <i className="bi bi-star-fill bd-star" aria-hidden="true"></i>
              {formatRating(provider.averageRating)}
              {provider.totalReviews > 0 && ` (${provider.totalReviews})`}
              {provider.phone && (
                <>
                  <span aria-hidden="true">·</span>
                  <a href={`tel:${provider.phone}`}>{provider.phone}</a>
                </>
              )}
            </p>
            {!booking.contactVisible && !isClosed && (
              <p className="bd-provider-note">
                <i className="bi bi-shield-lock" aria-hidden="true"></i>
                You&apos;ll see their full name and phone number once they accept.
              </p>
            )}
          </div>
          <div className="bd-provider-actions">
            <button type="button" className="rx-btn rx-btn-secondary rx-btn-sm" onClick={() => scrollTo('messages')}>
              <i className="bi bi-chat-dots" aria-hidden="true"></i> Message
            </button>
            {provider.phone && (
              <a className="rx-btn rx-btn-secondary rx-btn-sm" href={`tel:${provider.phone}`}>
                <i className="bi bi-telephone" aria-hidden="true"></i> Call
              </a>
            )}
            <Link className="rx-btn rx-btn-secondary rx-btn-sm" to={`/resident/provider/${provider.id}`}>
              <i className="bi bi-person" aria-hidden="true"></i> Profile
            </Link>
          </div>
        </div>
      </section>

      <div className="bd-grid">
        <div className="bd-col">
          <div id="bd-confirm" className="bd-anchor">
            <JobConfirmation
              booking={booking}
              viewer="resident"
              {...CARD}
              onUpdated={(next, message, { confirmed }) => {
                updated(next, message);
                if (confirmed && next.can?.review) openReview();
              }}
            />
          </div>

          {todo?.key === 'price' && priceChange}
          {rescheduleOpen && reschedule}

          {booking.review && (
            <section className="rx-card bd-card">
              <h3 className="bd-card-title">
                <i className="bi bi-star-fill bd-star" aria-hidden="true"></i>
                Your review
              </h3>
              <div className="bd-review-head">
                <Stars rating={booking.review.rating} size="1.125rem" />
                <span className="lh-review-meta">Posted {formatDateTime(booking.review.createdAt)}</span>
                <EditedTag at={booking.review.editedAt} />
              </div>
              {booking.review.review && <p className="lh-review-quote">{booking.review.review}</p>}
              <ReviewReply reply={booking.review.reply} businessName={provider.businessName} />
              {booking.review.canEdit && (
                <div className="rv-edit-row">
                  <button type="button" className="rv-btn-sm rv-btn-outline" onClick={openEditReview}>
                    <i className="bi bi-pencil"></i> Edit review
                  </button>
                  <span>You can change it until {formatReviewDate(booking.review.editableUntil)}.</span>
                </div>
              )}
            </section>
          )}

          <BookingChat bookingId={booking.id} autoFocus={searchParams.get('chat') === '1'} {...CARD} />

          <section className="rx-card bd-card">
            <h3 className="bd-card-title">
              <i className="bi bi-chat-left-text" aria-hidden="true"></i>
              The problem you described
            </h3>
            <p className="bd-notes">{booking.notes}</p>
          </section>

          <WorkPhotos booking={booking} viewer="resident" onUpdated={updated} {...CARD} />

          {!rescheduleOpen && reschedule}
          {todo?.key !== 'price' && priceChange}

          <section className="rx-card bd-card">
            <h3 className="bd-card-title">
              <i className="bi bi-receipt" aria-hidden="true"></i>
              Price breakdown
            </h3>
            <dl className="bd-price-rows">
              <div>
                <dt>{priceLabel}</dt>
                <dd>{peso(booking.servicePrice)}</dd>
              </div>
              {booking.priceUnit && (
                <div className="bd-price-sub">
                  <dt>Booked</dt>
                  <dd>
                    {booking.quantityLabel} × {peso(booking.unitPrice)}{perUnit(booking)}
                    {booking.priceChanged && <> (now {peso(booking.servicePrice)} after a price change)</>}
                  </dd>
                </div>
              )}
              {booking.quote?.status === 'approved' && (
                <div className="bd-price-sub">
                  <dt>Inspection fee</dt>
                  <dd>{peso(booking.quote.inspectionFee)} (part of the quote)</dd>
                </div>
              )}
              {booking.platformFee > 0 && (
                <div>
                  <dt>Platform fee</dt>
                  <dd>{peso(booking.platformFee)}</dd>
                </div>
              )}
              <div className="bd-price-total">
                <dt>Total</dt>
                <dd>{peso(booking.totalAmount)}</dd>
              </div>
            </dl>
            <p className="bd-price-typical">
              Usual price for {booking.quote ? 'this repair' : 'this service'} in Davao City: {peso(booking.service.minPrice)}–{peso(booking.service.maxPrice)}
              {booking.priceUnit && ` per ${booking.priceUnit}`}
            </p>
            <p className="bd-note">
              <i className="bi bi-info-circle" aria-hidden="true"></i>
              <span>{priceNote}</span>
            </p>
          </section>
        </div>

        <aside className="bd-col" aria-label="Payment, history and actions">
          <div id="bd-payment" className="bd-anchor">
            <PaymentCard booking={booking} viewer="resident" onUpdated={updated} {...CARD} />
          </div>

          <section className="rx-card bd-card">
            <h3 className="bd-card-title">
              <i className="bi bi-clock-history" aria-hidden="true"></i>
              History
            </h3>
            <ol className="bd-history">
              {[...history].reverse().map((item) => (
                <li key={item.key}>
                  <span className="bd-history-label">{item.label}</span>
                  {item.at && <span className="bd-history-time">{formatDateTime(item.at)}</span>}
                  {item.remarks && <span className="bd-history-remarks">“{item.remarks}”</span>}
                </li>
              ))}
            </ol>
          </section>

          <section className="rx-card bd-card">
            <h3 className="bd-card-title">
              <i className="bi bi-sliders" aria-hidden="true"></i>
              Manage
            </h3>
            <div className="bd-actions">
              {booking.can?.review && (
                <button type="button" className="rx-btn rx-btn-primary" onClick={openReview}>
                  <i className="bi bi-star" aria-hidden="true"></i> Leave a review
                </button>
              )}
              {(booking.status === 'completed' || isClosed) && (
                <button type="button" className="rx-btn rx-btn-secondary" onClick={rebook}>
                  <i className="bi bi-arrow-repeat" aria-hidden="true"></i> Book again
                </button>
              )}
              <Link className="rx-btn rx-btn-secondary" to="/resident/find-services">
                <i className="bi bi-search" aria-hidden="true"></i> Find other services
              </Link>
              {booking.can?.cancel && (
                <button type="button" className="rx-btn rx-btn-danger" onClick={openCancel}>
                  <i className="bi bi-x-circle" aria-hidden="true"></i>
                  {booking.status === 'pending' ? 'Cancel request' : 'Cancel booking'}
                </button>
              )}
              {booking.status === 'in-progress' && (
                <p className="bd-muted">The provider is working on this job, so it can&apos;t be cancelled now.</p>
              )}
              {booking.can?.cancel && booking.lateCancelFrom && !booking.isLateToCancel && (
                <p className="bd-muted">Free to cancel until {formatDateTime(booking.lateCancelFrom)}.</p>
              )}
            </div>
          </section>
        </aside>
      </div>

      {reviewMode && (
        <ReviewModal
          bookingId={booking.id}
          review={reviewMode === 'edit' ? booking.review : null}
          businessName={provider.businessName}
          intro={`How was your ${booking.service.name} on ${formatBookingDate(booking.date)}?`}
          onClose={closeReview}
          onSaved={reviewSaved}
        />
      )}

      {showCancelModal && (
        <div className="bd-modal-overlay" onClick={() => !cancelling && closeCancel()}>
          <div className="bd-modal" onClick={(e) => e.stopPropagation()} role="dialog" aria-modal="true" aria-labelledby="bd-cancel-title">
            <div className="bd-modal-head">
              <h3 id="bd-cancel-title">{booking.status === 'pending' ? 'Cancel request' : 'Cancel booking'}</h3>
              <button type="button" className="bd-modal-close" onClick={closeCancel} disabled={cancelling} aria-label="Close">
                <i className="bi bi-x-lg"></i>
              </button>
            </div>
            <div className="bd-modal-body">
              <p>Cancel {booking.service.name} on {formatBookingDate(booking.date)} at {formatBookingTime(booking.time)}?</p>
              {booking.isLateToCancel && (
                <div className="bd-warn">
                  <i className="bi bi-clock-history" aria-hidden="true"></i>
                  <span>
                    This job starts in less than {booking.rules?.lateCancelHours ?? 24} hours, so this will be recorded as a <strong>late cancellation</strong> and
                    the provider will see it on your future requests. If you just need another time, ask for a new time instead.
                  </span>
                </div>
              )}
              {!booking.isLateToCancel && booking.lateCancelFrom && (
                <p className="bd-muted">Free to cancel until {formatDateTime(booking.lateCancelFrom)}. After that it counts as a late cancellation.</p>
              )}
              <label htmlFor="cancel-reason" className="bd-label">
                Reason {booking.isLateToCancel ? <span className="bd-required">*</span> : <span className="bd-optional">(optional)</span>}
              </label>
              <textarea
                id="cancel-reason"
                className="bd-textarea"
                rows={3}
                maxLength={500}
                value={cancelReason}
                onChange={(e) => { setCancelReason(e.target.value); setActionError(''); }}
                placeholder="e.g., I fixed it myself, or I need a different date"
              />
              <div className="bd-warn">
                <i className="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <span>This can&apos;t be undone. The provider will see that you cancelled.</span>
              </div>
              {actionError && <p className="bd-error" role="alert">{actionError}</p>}
            </div>
            <div className="bd-modal-foot">
              <button type="button" className="rx-btn rx-btn-secondary" onClick={closeCancel} disabled={cancelling}>
                Keep booking
              </button>
              <button type="button" className="rx-btn rx-btn-danger" onClick={confirmCancelBooking} disabled={cancelling}>
                <i className="bi bi-x-circle" aria-hidden="true"></i>
                {cancelling ? 'Cancelling…' : 'Cancel booking'}
              </button>
            </div>
          </div>
        </div>
      )}
    </PageFrame>
  );
};

export default BookingDetails;
