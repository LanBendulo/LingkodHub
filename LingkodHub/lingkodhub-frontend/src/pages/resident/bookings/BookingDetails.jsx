import { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderAvatar from '../../../components/marketplace/ProviderAvatar';
import { StarPicker, Stars } from '../../../components/reviews/Stars';
import BookingChat from '../../../components/messages/BookingChat';
import PaymentCard from '../../../components/payments/PaymentCard';
import JobConfirmation from '../../../components/bookings/JobConfirmation';
import WorkPhotos from '../../../components/bookings/WorkPhotos';
import PriceChange from '../../../components/bookings/PriceChange';
import Reschedule from '../../../components/bookings/Reschedule';
import PaymentStageBadge from '../../../components/payments/PaymentStageBadge';
import api, { getErrorMessage } from '../../../api/client';
import { useBooking } from '../../../hooks/useBooking';
import { QUOTE_NOTE, formatRating, perUnit, peso } from '../../../utils/providers';
import {
  buildTimeline, formatBookingDate, formatBookingTime, formatDateTime, formatTimeRange, isClosedStatus, paymentLabel, statusMeta,
} from '../../../utils/bookings';
import './BookingDetails.css';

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

  const showReviewModal = searchParams.get('review') === '1' && !!booking?.can?.review;
  const [rating, setRating] = useState(0);
  const [reviewText, setReviewText] = useState('');
  const [savingReview, setSavingReview] = useState(false);

  const openCancel = () => { setActionError(''); setSearchParams({ cancel: '1' }, { replace: true }); };
  const closeCancel = () => setSearchParams({}, { replace: true });
  const openReview = () => { setActionError(''); setSearchParams({ review: '1' }, { replace: true }); };
  const closeReview = closeCancel;

  const submitReview = async () => {
    if (!rating) {
      setActionError('Please choose a star rating.');
      return;
    }
    setSavingReview(true);
    setActionError('');
    try {
      const { data } = await api.post(`/bookings/${bookingId}/review`, { rating, review: reviewText.trim() || null });
      setNotice(data.message);
      closeReview();
      reload(); // picks up the review and the provider's new rating
    } catch (err) {
      setActionError(getErrorMessage(err));
    } finally {
      setSavingReview(false);
    }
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
      setBooking(data.data);
      setNotice(data.message);
      closeCancel();
    } catch (err) {
      setActionError(getErrorMessage(err));
    } finally {
      setCancelling(false);
    }
  };

  if (!booking) {
    return (
      <MarketplaceLayout showSearch={false}>
        <div className="booking-details-page">
          <div className="marketplace-container">
            <div className="section-card" style={{ textAlign: 'center', padding: '3rem 1.5rem' }}>
              {notFound ? (
                <>
                  <h3 className="section-title" style={{ justifyContent: 'center' }}>Booking not found</h3>
                  <Link to="/resident/bookings">Back to My Bookings</Link>
                </>
              ) : (
                <p style={{ margin: 0, color: error ? '#dc2626' : '#64748b' }}>{error || 'Loading booking…'}</p>
              )}
            </div>
          </div>
        </div>
      </MarketplaceLayout>
    );
  }

  const statusBadge = statusMeta(booking.status);
  const timeline = buildTimeline(booking);
  const servicePrice = booking.servicePrice;
  const isClosed = isClosedStatus(booking.status);

  return (
    <MarketplaceLayout showSearch={false}>
      <div className="booking-details-page">
        <div className="marketplace-container">
          {/* Breadcrumb */}
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <i className="bi bi-chevron-right"></i>
            <span className="breadcrumb-link" onClick={() => navigate('/resident/bookings')}>My Bookings</span>
            <i className="bi bi-chevron-right"></i>
            <span>{booking.reference}</span>
          </div>

          {/* Page Header */}
          <div className="booking-details-header">
            <button type="button" className="btn-back-header" onClick={() => navigate('/resident/bookings')}>
              <i className="bi bi-arrow-left"></i>
            </button>
            <div className="header-info">
              <h1 className="page-title">Booking {booking.reference}</h1>
              <div className="booking-meta">
                <span className="booking-status-badge" style={{ color: statusBadge.color, background: statusBadge.bg }}>
                  <i className={`bi ${statusBadge.icon}`}></i>
                  {statusBadge.longLabel}
                </span>
                <span className="booking-date">
                  <i className="bi bi-calendar3"></i>
                  Requested {formatDateTime(booking.createdAt)}
                </span>
              </div>
            </div>
          </div>

          {notice && (
            <div className="pricing-info-notice" style={{ marginBottom: '1rem' }}>
              <i className="bi bi-check-circle"></i>
              <span>{notice}</span>
            </div>
          )}

          {isClosed && booking.cancelReason && (
            <div className="modal-warning-box" style={{ marginBottom: '1rem' }}>
              <i className="bi bi-info-circle-fill"></i>
              <span>
                {{
                  declined: 'The provider declined this request: ',
                  expired: 'This request expired. ',
                  'no-show': 'This booking was closed. ',
                }[booking.status] ?? 'This booking was cancelled: '}
                {booking.cancelReason}
                {booking.cancellation?.late && (booking.cancellation.by === 'resident' ? ' (late cancellation by you)' : ` (late cancellation by the ${booking.cancellation.by})`)}
                {booking.status === 'expired' && ' You can book another provider.'}
              </span>
            </div>
          )}

          <div className="booking-details-grid">
            <div className="details-main-column">
              <JobConfirmation
                booking={booking}
                viewer="resident"
                onUpdated={(updated, message, { confirmed }) => {
                  setBooking(updated);
                  setNotice(message);
                  if (confirmed && updated.can?.review) openReview();
                }}
              />

              <Reschedule booking={booking} viewer="resident" onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }} />

              {booking.review && (
                <div className="section-card">
                  <h3 className="section-title">
                    <i className="bi bi-star-fill" style={{ color: '#fbbf24' }}></i>
                    Your Review
                  </h3>
                  <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem' }}>
                    <Stars rating={booking.review.rating} size="1.125rem" />
                    <span className="lh-review-meta">Posted {formatDateTime(booking.review.createdAt)}</span>
                  </div>
                  {booking.review.review && <p className="lh-review-quote">{booking.review.review}</p>}
                </div>
              )}

              {/* Provider */}
              <div className="section-card provider-card-marketplace">
                <div className="provider-card-content">
                  <div className="provider-info-section">
                    <ProviderAvatar provider={booking.provider} className="provider-avatar-booking" style={{ fontSize: '1.125rem' }} />
                    <div className="provider-info-details">
                      <div className="provider-name-row">
                        <h3 className="provider-name-title">{booking.provider.businessName}</h3>
                        {booking.provider.isVerified && (
                          <span className="verified-badge-inline">
                            <i className="bi bi-patch-check-fill"></i>
                            Verified
                          </span>
                        )}
                      </div>
                      <div className="provider-subtitle">by {booking.provider.ownerName}</div>
                      <div className="provider-stats-inline">
                        <span className="stat-badge">
                          <i className="bi bi-star-fill"></i>
                          {formatRating(booking.provider.averageRating)} ({booking.provider.totalReviews})
                        </span>
                        {booking.provider.phone && (
                          <>
                            <span className="stat-separator">•</span>
                            <span className="stat-badge">
                              <i className="bi bi-telephone"></i>
                              <a href={`tel:${booking.provider.phone}`}>{booking.provider.phone}</a>
                            </span>
                          </>
                        )}
                      </div>
                    </div>
                  </div>

                  <div className="provider-actions-row">
                    <button
                      type="button"
                      className="btn-provider-action btn-outline"
                      onClick={() => navigate(`/resident/provider/${booking.provider.id}`)}
                    >
                      <i className="bi bi-person"></i>
                      View Profile
                    </button>
                    {booking.provider.phone && (
                      <a className="btn-provider-action btn-primary" href={`tel:${booking.provider.phone}`} style={{ textDecoration: 'none' }}>
                        <i className="bi bi-telephone"></i>
                        Call Provider
                      </a>
                    )}
                  </div>
                  {!booking.contactVisible && !isClosed && (
                    <p className="provider-subtitle" style={{ marginTop: '0.75rem' }}>
                      <i className="bi bi-shield-lock me-1"></i>
                      You&apos;ll see the provider&apos;s phone number once they accept your request.
                    </p>
                  )}
                </div>
              </div>

              <BookingChat bookingId={booking.id} autoFocus={searchParams.get('chat') === '1'} />

              {/* Service Details */}
              <div className="section-card">
                <h3 className="section-title">
                  <i className="bi bi-tools"></i>
                  Service Details
                </h3>
                <div className="service-info-display">
                  <div className="service-header-info">
                    <div className="service-icon-display">
                      <i className={`bi ${booking.service.categoryIcon || 'bi-tools'}`}></i>
                    </div>
                    <div>
                      <div className="service-category-label">{booking.service.category}</div>
                      <h4 className="service-name-display">{booking.service.name}</h4>
                      <p className="service-description-text">{booking.service.description}</p>
                    </div>
                  </div>
                  <div className="service-details-grid">
                    <div className="detail-item">
                      <i className="bi bi-calendar-event"></i>
                      <div>
                        <div className="detail-label">Scheduled Date</div>
                        <div className="detail-value">{formatBookingDate(booking.date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}</div>
                      </div>
                    </div>
                    <div className="detail-item">
                      <i className="bi bi-clock"></i>
                      <div>
                        <div className="detail-label">Scheduled Time</div>
                        <div className="detail-value">{formatTimeRange(booking)}</div>
                      </div>
                    </div>
                    <div className="detail-item">
                      <i className="bi bi-hourglass-split"></i>
                      <div>
                        <div className="detail-label">Estimated Duration</div>
                        <div className="detail-value">Up to {booking.duration}{booking.quantityLabel && ` for ${booking.quantityLabel}`}</div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              {/* Location */}
              <div className="section-card">
                <h3 className="section-title">
                  <i className="bi bi-info-circle"></i>
                  Booking Information
                </h3>
                <div className="info-section">
                  <div className="info-row">
                    <span className="info-label">
                      <i className="bi bi-geo-alt"></i>
                      Service Location
                    </span>
                    <span className="info-content">
                      {booking.address}, {booking.barangay}<br />
                      Davao City
                    </span>
                  </div>
                  <div className="info-row">
                    <span className="info-label">
                      <i className="bi bi-wallet2"></i>
                      Payment
                    </span>
                    <span className="info-content">
                      {paymentLabel(booking.payment?.method)}
                      {booking.payment && <>{' '}<PaymentStageBadge stage={booking.payment.stage} /></>}
                    </span>
                  </div>
                </div>
              </div>

              {/* Problem Description */}
              <div className="section-card">
                <h3 className="section-title">
                  <i className="bi bi-chat-left-text"></i>
                  Problem Description
                </h3>
                <p className="description-text">{booking.notes}</p>
              </div>

              <WorkPhotos booking={booking} viewer="resident" onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }} />

              <PriceChange booking={booking} viewer="resident" onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }} />

              {/* Pricing */}
              <div className="section-card pricing-summary-section">
                <h3 className="section-title">
                  <i className="bi bi-tag-fill"></i>
                  Pricing Summary
                </h3>
                <div className="pricing-display">
                  <div className="pricing-comparison-row">
                    <div className="pricing-item">
                      <span className="pricing-item-label">
                        {!booking.quote ? 'Service Price' : booking.quote.status === 'approved' ? 'Repair (accepted quote)' : 'Inspection Fee'}
                      </span>
                      <span className="pricing-item-value provider-price">{peso(servicePrice)}</span>
                    </div>
                    <div className="pricing-item">
                      <span className="pricing-item-label">
                        {booking.quote ? 'Typical Repair' : 'Typical Range'}{booking.priceUnit && ` (per ${booking.priceUnit})`}
                      </span>
                      <span className="pricing-item-value average-price">{peso(booking.service.minPrice)}–{peso(booking.service.maxPrice)}</span>
                    </div>
                  </div>
                  {booking.priceUnit && (
                    <div className="pricing-info-row">
                      <span className="pricing-info-label">Booked</span>
                      <span className="pricing-info-value">
                        {booking.quantityLabel} × {peso(booking.unitPrice)}{perUnit(booking)}
                        {booking.priceChanged && <> (now {peso(booking.servicePrice)} after a price change)</>}
                      </span>
                    </div>
                  )}
                  {booking.quote?.status === 'approved' && (
                    <div className="pricing-info-row">
                      <span className="pricing-info-label">Inspection Fee</span>
                      <span className="pricing-info-value">{peso(booking.quote.inspectionFee)} (part of the quote)</span>
                    </div>
                  )}
                  {booking.platformFee > 0 && (
                    <div className="pricing-info-row">
                      <span className="pricing-info-label">Platform Fee</span>
                      <span className="pricing-info-value">{peso(booking.platformFee)}</span>
                    </div>
                  )}
                  <div className="pricing-total-row">
                    <span className="total-label">Total Amount</span>
                    <span className="total-value">{peso(booking.totalAmount)}</span>
                  </div>
                  <div className="pricing-disclaimer">
                    <i className="bi bi-info-circle"></i>
                    <span>
                      {!booking.quote
                        ? 'The price was set when you booked and covers the work only. If parts, materials or extra work are needed, the provider must ask you to approve a new price here first.'
                        : booking.quote.status === 'approved'
                          ? 'You accepted the provider\'s quote, and the inspection fee is part of it. If more work is needed, the provider must ask you to approve a new price here first.'
                          : ['for-confirmation', 'completed', 'disputed'].includes(booking.status)
                            ? 'The visit ended as inspection only: no repair was done, so you pay the inspection fee only.'
                            : QUOTE_NOTE}
                    </span>
                  </div>
                </div>
              </div>
            </div>

            {/* Sidebar */}
            <div className="details-sidebar-column">
              <PaymentCard
                booking={booking}
                viewer="resident"
                onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }}
              />

              <div className="section-card timeline-section">
                <h3 className="section-title">
                  <i className="bi bi-clock-history"></i>
                  Booking Timeline
                </h3>
                <div className="timeline-vertical">
                  {timeline.map((item, index) => (
                    <div key={item.key} className={`timeline-item ${item.done ? 'completed' : 'pending'}`}>
                      <div className="timeline-marker">
                        <div className="timeline-icon">{item.done && <i className="bi bi-check"></i>}</div>
                        {index < timeline.length - 1 && <div className="timeline-connector"></div>}
                      </div>
                      <div className="timeline-details">
                        <div className="timeline-label">{item.label}</div>
                        {item.at && <div className="timeline-time">{formatDateTime(item.at)}</div>}
                        {item.remarks && <div className="timeline-time">“{item.remarks}”</div>}
                      </div>
                    </div>
                  ))}
                </div>
              </div>

              <div className="section-card actions-section">
                <h3 className="section-title">
                  <i className="bi bi-lightning-fill"></i>
                  Quick Actions
                </h3>
                <div className="actions-list">
                  {booking.can?.review && (
                    <button type="button" className="action-button btn-review" onClick={openReview}>
                      <i className="bi bi-star"></i>
                      Leave a Review
                    </button>
                  )}
                  {booking.can?.cancel && (
                    <button type="button" className="action-button btn-cancel-outline" onClick={openCancel}>
                      <i className="bi bi-x-circle"></i>
                      {booking.status === 'pending' ? 'Cancel Request' : 'Cancel Booking'}
                    </button>
                  )}
                  {(booking.status === 'completed' || isClosed) && (
                    <button
                      type="button"
                      className="action-button btn-rebook"
                      onClick={() => navigate('/resident/book-service', {
                        state: { provider: { id: booking.provider.id }, service: { id: booking.service.id } },
                      })}
                    >
                      <i className="bi bi-arrow-repeat"></i>
                      Book Again
                    </button>
                  )}
                  {booking.status === 'in-progress' && (
                    <p style={{ margin: 0, color: '#64748b', fontSize: '0.875rem' }}>
                      The provider is working on this job. It can&apos;t be cancelled now.
                    </p>
                  )}
                  {booking.status === 'disputed' && (
                    <p style={{ margin: 0, color: '#64748b', fontSize: '0.875rem' }}>
                      LingkodHub is reviewing the problem you reported.
                    </p>
                  )}
                  <button type="button" className="action-button btn-calendar" onClick={() => navigate('/resident/find-services')}>
                    <i className="bi bi-search"></i>
                    Find Other Services
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Review Modal */}
      {showReviewModal && (
        <div className="modal-overlay-marketplace" onClick={() => !savingReview && closeReview()}>
          <div className="modal-content-marketplace" onClick={(e) => e.stopPropagation()} role="dialog" aria-modal="true" aria-labelledby="review-title">
            <div className="modal-header-marketplace">
              <h3 id="review-title">Rate {booking.provider.businessName}</h3>
              <button type="button" className="modal-close-btn" onClick={closeReview} disabled={savingReview} aria-label="Close">
                <i className="bi bi-x"></i>
              </button>
            </div>
            <div className="modal-body-marketplace">
              <p>How was your {booking.service.name} on {formatBookingDate(booking.date)}?</p>
              <StarPicker value={rating} onChange={(value) => { setRating(value); setActionError(''); }} disabled={savingReview} />
              <label htmlFor="review-text" style={{ display: 'block', fontSize: '0.875rem', fontWeight: 600, marginTop: '1rem' }}>
                Your review (optional)
              </label>
              <textarea
                id="review-text"
                className="form-input-enhanced"
                rows={4}
                maxLength={1000}
                value={reviewText}
                onChange={(e) => setReviewText(e.target.value)}
                placeholder="What went well? Was the provider on time and was the problem fixed?"
                style={{ width: '100%', margin: '0.375rem 0 0.25rem' }}
              />
              <div className="lh-review-meta" style={{ textAlign: 'right' }}>{reviewText.length}/1000</div>
              <div className="lh-review-note">
                <i className="bi bi-info-circle-fill"></i>
                <span>Your review is public on the provider&apos;s profile with your first name and last initial. You can&apos;t change it after posting.</span>
              </div>
              {actionError && <p style={{ color: '#dc2626', margin: '0.75rem 0 0' }}>{actionError}</p>}
            </div>
            <div className="modal-footer-marketplace">
              <button type="button" className="btn-modal-secondary" onClick={closeReview} disabled={savingReview}>
                Not Now
              </button>
              <button type="button" className="btn-modal-danger btn-modal-review" onClick={submitReview} disabled={savingReview}>
                <i className="bi bi-send"></i>
                {savingReview ? 'Posting…' : 'Post Review'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Cancel Modal */}
      {showCancelModal && (
        <div className="modal-overlay-marketplace" onClick={() => !cancelling && closeCancel()}>
          <div className="modal-content-marketplace" onClick={(e) => e.stopPropagation()} role="dialog" aria-modal="true">
            <div className="modal-header-marketplace">
              <h3>{booking.status === 'pending' ? 'Cancel Request' : 'Cancel Booking'}</h3>
              <button type="button" className="modal-close-btn" onClick={closeCancel} disabled={cancelling}>
                <i className="bi bi-x"></i>
              </button>
            </div>
            <div className="modal-body-marketplace">
              <p>Cancel {booking.service.name} on {formatBookingDate(booking.date)} at {formatBookingTime(booking.time)}?</p>
              {booking.isLateToCancel && (
                <div className="modal-warning-box" style={{ marginBottom: '0.75rem' }}>
                  <i className="bi bi-clock-history"></i>
                  <span>
                    This job starts in less than {booking.rules?.lateCancelHours ?? 24} hours, so this will be recorded as a <strong>late cancellation</strong> and
                    the provider will see it on your future requests. If you just need another time, ask for a new time instead.
                  </span>
                </div>
              )}
              {!booking.isLateToCancel && booking.lateCancelFrom && (
                <p style={{ fontSize: '0.8125rem', color: '#64748b' }}>
                  Free to cancel until {formatDateTime(booking.lateCancelFrom)}. After that it counts as a late cancellation.
                </p>
              )}
              <label htmlFor="cancel-reason" style={{ fontSize: '0.875rem', fontWeight: 600 }}>
                Reason {booking.isLateToCancel ? <span className="text-danger">*</span> : '(optional)'}
              </label>
              <textarea
                id="cancel-reason"
                className="form-input-enhanced"
                rows={3}
                maxLength={500}
                value={cancelReason}
                onChange={(e) => { setCancelReason(e.target.value); setActionError(''); }}
                placeholder="e.g., I fixed it myself, or I need a different date"
                style={{ width: '100%', margin: '0.375rem 0 0.75rem' }}
              />
              <div className="modal-warning-box">
                <i className="bi bi-exclamation-triangle-fill"></i>
                <span>This can&apos;t be undone. The provider will see that you cancelled.</span>
              </div>
              {actionError && <p style={{ color: '#dc2626', margin: '0.75rem 0 0' }}>{actionError}</p>}
            </div>
            <div className="modal-footer-marketplace">
              <button type="button" className="btn-modal-secondary" onClick={closeCancel} disabled={cancelling}>
                Keep Booking
              </button>
              <button type="button" className="btn-modal-danger" onClick={confirmCancelBooking} disabled={cancelling}>
                <i className="bi bi-x-circle"></i>
                {cancelling ? 'Cancelling…' : 'Cancel Booking'}
              </button>
            </div>
          </div>
        </div>
      )}
    </MarketplaceLayout>
  );
};

export default BookingDetails;
