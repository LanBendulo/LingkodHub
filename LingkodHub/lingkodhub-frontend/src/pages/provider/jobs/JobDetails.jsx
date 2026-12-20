import { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import ProviderLayout from '../../../layouts/ProviderLayout';
import BookingChat from '../../../components/messages/BookingChat';
import PaymentCard from '../../../components/payments/PaymentCard';
import JobConfirmation from '../../../components/bookings/JobConfirmation';
import WorkPhotos from '../../../components/bookings/WorkPhotos';
import PriceChange from '../../../components/bookings/PriceChange';
import Reschedule from '../../../components/bookings/Reschedule';
import { Stars } from '../../../components/reviews/Stars';
import ReplyEditor from '../../../components/reviews/ReplyEditor';
import { EditedTag } from '../../../components/reviews/ReviewReply';
import api, { getErrorMessage } from '../../../api/client';
import { useBooking } from '../../../hooks/useBooking';
import { initials, perUnit, peso } from '../../../utils/providers';
import {
  buildTimeline, closedLabel, formatBookingDate, formatBookingTime, formatDateTime, formatTimeRange, isClosedStatus, paymentLabel,
  statusMeta,
} from '../../../utils/bookings';
import './ProviderWorkflow.css';

// What each action button does. `reason`: a text box is shown (and required) for this action.
const ACTIONS = {
  accept: {
    title: 'Accept Booking Request', button: 'Accept Booking', icon: 'bi-check-circle', style: 'btn-modal-primary',
    note: "You'll see each other's phone numbers.",
  },
  decline: {
    title: 'Decline Booking Request', button: 'Decline Booking', icon: 'bi-x-circle', style: 'btn-modal-danger',
    reason: 'Please tell the resident why (e.g., fully booked that day, outside my service area).', warning: true,
  },
  start: {
    title: 'Start Service', button: 'Start Service', icon: 'bi-play-circle', style: 'btn-modal-primary',
    note: 'The booking status will change to "In Progress". The resident can no longer cancel it.',
  },
  complete: {
    title: 'Mark Job as Done', button: 'Mark as Done', icon: 'bi-check-circle', style: 'btn-modal-primary',
    note: (booking) => `The resident will be asked to confirm the job is done (or report a problem). If they don't answer within ${booking.rules?.confirmWithinHours ?? 48} hours, it is confirmed automatically.`,
  },
  // "complete" for an inspection with no accepted quote: the resident pays the inspection fee only.
  inspectionOnly: {
    title: 'Finish as Inspection Only', button: 'Finish Visit', icon: 'bi-clipboard-check', style: 'btn-modal-primary',
    note: (booking) => `No repair is done, so the resident pays the ${peso(booking.servicePrice)} inspection fee only. They will be asked to confirm (or report a problem); if they don't answer within ${booking.rules?.confirmWithinHours ?? 48} hours, it is confirmed automatically.`,
  },
  cancel: {
    title: 'Cancel Confirmed Booking', button: 'Cancel Booking', icon: 'bi-x-circle', style: 'btn-modal-danger',
    reason: 'Please tell the resident why you need to cancel.', warning: true,
  },
};

/** The modal for an action; finishing an inspection without an accepted quote has its own wording. */
const actionConfig = (action, booking) =>
  (action === 'complete' && booking?.quote?.inspectionOnly ? ACTIONS.inspectionOnly : ACTIONS[action]);

const Row = ({ label, children }) => (
  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '1rem', marginBottom: '0.75rem' }}>
    <span style={{ fontSize: '0.8125rem', fontWeight: 600, color: '#64748b' }}>{label}</span>
    <span style={{ fontSize: '0.875rem', fontWeight: 700, color: '#0f172a', textAlign: 'right' }}>{children}</span>
  </div>
);

const JobDetails = () => {
  const navigate = useNavigate();
  const { bookingId } = useParams();
  const [searchParams] = useSearchParams();
  const { booking, error, notFound, setBooking, reload } = useBooking(`/provider/bookings/${bookingId}`);

  const [action, setAction] = useState(null); // key of ACTIONS while its modal is open
  const [reason, setReason] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [actionError, setActionError] = useState('');
  const [notice, setNotice] = useState('');

  const openAction = (key) => { setAction(key); setReason(''); setActionError(''); };
  const closeAction = () => { if (!submitting) setAction(null); };

  const runAction = async () => {
    const config = actionConfig(action, booking);
    if (config.reason && !reason.trim()) {
      setActionError(config.reason);
      return;
    }
    setSubmitting(true);
    setActionError('');
    try {
      const { data } = await api.post(`/provider/bookings/${bookingId}/${action}`, config.reason ? { reason: reason.trim() } : {});
      setBooking(data.data);
      setNotice(data.message);
      setAction(null);
    } catch (err) {
      setActionError(getErrorMessage(err));
      if (err.response?.status === 409) reload(); // it changed in the meantime: show the current state
    } finally {
      setSubmitting(false);
    }
  };

  if (!booking) {
    return (
      <ProviderLayout>
        <div className="detail-card-provider" style={{ textAlign: 'center', padding: '3rem 1.5rem' }}>
          {notFound ? (
            <>
              <h3 className="detail-card-title" style={{ justifyContent: 'center' }}>Booking not found</h3>
              <Link to="/provider/requests">Back to Booking Requests</Link>
            </>
          ) : (
            <p style={{ margin: 0, color: error ? '#dc2626' : '#64748b' }}>{error || 'Loading booking…'}</p>
          )}
        </div>
      </ProviderLayout>
    );
  }

  const badge = statusMeta(booking.status);
  const can = booking.can ?? {};
  const timeline = buildTimeline(booking);
  const today = booking.status === 'confirmed' && !can.start;
  // An inspection with no accepted quote ends as "inspection only": the resident pays the fee only.
  const inspectionOnly = !!booking.quote?.inspectionOnly;
  const images = booking.images ?? [];
  // The server refuses "done" without a photo or while a proposal is unanswered; say why up front.
  const completeBlocker = inspectionOnly && !images.some((image) => image.stage === 'during' || image.stage === 'after')
    ? 'Add a photo of what you found (below) before finishing the visit.'
    : !inspectionOnly && !images.some((image) => image.stage === 'after')
      ? 'Add a photo of the finished work (below) before marking the job as done.'
      : (booking.priceAdjustments ?? []).some((a) => a.status === 'pending')
        ? `Wait for the resident to answer your ${booking.quote ? 'quote' : 'price change'} first.`
        : null;
  const modal = action ? actionConfig(action, booking) : null;
  const mapsQuery = booking.address ? `${booking.address}, ${booking.barangay}, Davao City` : null;

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span className="breadcrumb-link" style={{ cursor: 'pointer' }} onClick={() => navigate('/provider/requests')}>Booking Requests</span>
            <i className="bi bi-chevron-right"></i>
            <span>{booking.reference}</span>
          </div>
          <h1 className="page-title">Booking Details</h1>
          <p className="page-subtitle">Review booking request and take action</p>
        </div>
        <button type="button" className="action-btn" style={{ width: 'auto', padding: '0 0.875rem' }} onClick={() => navigate('/provider/requests')}>
          <i className="bi bi-arrow-left me-2"></i>
          Back to Requests
        </button>
      </div>

      {notice && (
        <div className="modal-success" style={{ marginBottom: '1rem' }}>
          <i className="bi bi-check-circle"></i>
          <span>{notice}</span>
        </div>
      )}
      {isClosedStatus(booking.status) && booking.cancelReason && (
        <div className="modal-warning" style={{ marginBottom: '1rem' }}>
          <i className="bi bi-info-circle"></i>
          <span>{closedLabel(booking.status)}: {booking.cancelReason}</span>
        </div>
      )}

      <div className="provider-detail-grid">
        <div className="provider-detail-main">
          <JobConfirmation booking={booking} viewer="provider" onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }} cardClassName="detail-card-provider" titleClassName="detail-card-title" />

          {booking.review && (
            <div className="detail-card-provider">
              <h3 className="detail-card-title">
                <i className="bi bi-star-fill" style={{ color: '#fbbf24' }}></i>
                Resident&apos;s Review
              </h3>
              <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem', flexWrap: 'wrap' }}>
                <Stars rating={booking.review.rating} size="1.125rem" />
                <span style={{ fontSize: '0.8125rem', color: '#64748b' }}>Posted {formatDateTime(booking.review.createdAt)}</span>
                <EditedTag at={booking.review.editedAt} />
              </div>
              {booking.review.review
                ? <p className="lh-review-quote">{booking.review.review}</p>
                : <p style={{ margin: '0.5rem 0 0', color: '#94a3b8', fontStyle: 'italic', fontSize: '0.875rem' }}>No written review.</p>}
              <ReplyEditor
                review={booking.review}
                businessName={booking.provider.businessName}
                onSaved={(_review, message) => { setNotice(message); reload(); }}
              />
            </div>
          )}

          {/* Resident */}
          <div className="detail-card-provider">
            <h3 className="detail-card-title">
              <i className="bi bi-person-circle"></i>
              Resident Information
            </h3>
            <div className="booking-resident">
              {booking.resident.photo ? (
                <img src={booking.resident.photo} alt={booking.resident.name} className="resident-avatar-booking" />
              ) : (
                <div className="resident-avatar-booking" style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', background: '#e0e7ff', color: '#3730a3', fontWeight: 700 }}>
                  {initials(booking.resident.name)}
                </div>
              )}
              <div className="resident-info-booking">
                <h4 className="resident-name-booking">{booking.resident.name}</h4>
                {booking.address && (
                  <div style={{ fontSize: '0.875rem', color: '#334155', marginBottom: '0.375rem' }}>
                    <i className="bi bi-geo-alt me-1" style={{ color: '#2563eb' }}></i>
                    {booking.address}, {booking.barangay}, Davao City
                  </div>
                )}
                {booking.resident.lateCancellations > 0 && (
                  <div style={{ fontSize: '0.8125rem', color: '#b45309', marginBottom: '0.375rem' }}>
                    <i className="bi bi-clock-history me-1"></i>
                    Cancelled an accepted job at short notice {booking.resident.lateCancellations === 1 ? 'once' : `${booking.resident.lateCancellations} times`}
                  </div>
                )}
                <div className="resident-contact-row">
                  {booking.resident.phone ? (
                    <a className="contact-info-item" href={`tel:${booking.resident.phone}`}>
                      <i className="bi bi-telephone-fill"></i>
                      {booking.resident.phone}
                    </a>
                  ) : (
                    <div className="contact-info-item" style={{ color: '#94a3b8' }}>
                      <i className="bi bi-shield-lock"></i>
                      Phone number is shown after you accept. Until then, use the messages below.
                    </div>
                  )}
                </div>
              </div>
            </div>
          </div>

          <BookingChat
            bookingId={booking.id}
            autoFocus={searchParams.get('chat') === '1'}
            cardClassName="detail-card-provider"
            titleClassName="detail-card-title"
          />

          {/* Service */}
          <div className="detail-card-provider">
            <h3 className="detail-card-title">
              <i className="bi bi-tools"></i>
              Service Details
            </h3>
            <div className="booking-details-grid">
              {[
                [booking.service.categoryIcon || 'bi-tools', 'Service', booking.service.name, 'detail-icon-service'],
                ['bi-tag-fill', 'Category', booking.service.category, 'detail-icon-service'],
                ['bi-calendar-event', 'Date', formatBookingDate(booking.date), 'detail-icon-date'],
                ['bi-clock', 'Time', formatTimeRange(booking), 'detail-icon-date'],
                booking.actualTime
                  ? ['bi-stopwatch', 'Time Taken', `${booking.actualTime} (booked for up to ${booking.duration})`, 'detail-icon-service']
                  : ['bi-hourglass-split', 'Duration', `Up to ${booking.duration}${booking.quantityLabel ? ` (${booking.quantityLabel})` : ''}`, 'detail-icon-service'],
                ['bi-wallet2', 'Payment', paymentLabel(booking.payment?.method), 'detail-icon-price'],
              ].map(([icon, label, value, iconClass]) => (
                <div key={label} className="booking-detail-item">
                  <div className={`detail-icon-wrapper ${iconClass}`}>
                    <i className={`bi ${icon}`}></i>
                  </div>
                  <div className="detail-content">
                    <div className="detail-label">{label}</div>
                    <div className="detail-value">{value}</div>
                  </div>
                </div>
              ))}
            </div>
          </div>

          {/* Problem */}
          <div className="detail-card-provider">
            <h3 className="detail-card-title">
              <i className="bi bi-chat-left-text"></i>
              Problem Description
            </h3>
            <p style={{ fontSize: '0.9375rem', color: '#0f172a', lineHeight: '1.7', margin: 0, whiteSpace: 'pre-line' }}>
              {booking.notes}
            </p>
          </div>

          {/* Location */}
          <div className="detail-card-provider">
            <h3 className="detail-card-title">
              <i className="bi bi-geo-alt"></i>
              Service Location
            </h3>
            <div style={{ padding: '1.25rem', background: 'linear-gradient(135deg, #f8fafc 0%, #ffffff 100%)', border: '1px solid #f1f5f9', borderRadius: '0.625rem' }}>
              <div style={{ fontSize: '1.0625rem', fontWeight: '700', color: '#0f172a', marginBottom: '0.5rem' }}>
                {booking.address ? `${booking.address}, ${booking.barangay}` : `Barangay ${booking.barangay}`}
              </div>
              <div style={{ fontSize: '0.875rem', color: '#64748b' }}>
                Davao City
              </div>
              {mapsQuery && (
                <button
                  type="button"
                  className="btn-booking-action btn-view-details"
                  style={{ width: '100%', marginTop: '1rem' }}
                  onClick={() => window.open(`https://www.google.com/maps/search/${encodeURIComponent(mapsQuery)}`, '_blank', 'noopener')}
                >
                  <i className="bi bi-map me-2"></i>
                  Get Directions
                </button>
              )}
            </div>
          </div>

          <WorkPhotos
            booking={booking}
            viewer="provider"
            onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }}
            cardClassName="detail-card-provider"
            titleClassName="detail-card-title"
          />

          <Reschedule
            booking={booking}
            viewer="provider"
            onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }}
            cardClassName="detail-card-provider"
            titleClassName="detail-card-title"
          />

          <PriceChange
            booking={booking}
            viewer="provider"
            onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }}
            cardClassName="detail-card-provider"
            titleClassName="detail-card-title"
          />
        </div>

        {/* Sidebar */}
        <div className="provider-detail-sidebar sticky-sidebar-provider">
          <div className="detail-card-provider">
            <h3 className="detail-card-title">
              <i className="bi bi-clipboard-check"></i>
              Booking Summary
            </h3>

            <div style={{ marginBottom: '1.5rem' }}>
              <Row label="Booking ID">{booking.reference}</Row>
              <Row label="Status">
                <span className="booking-status-badge" style={{ color: badge.color, background: badge.bg }}>{badge.label}</span>
              </Row>
              <Row label="Date & Time">{formatBookingDate(booking.date)}<br />{formatTimeRange(booking)}</Row>
              <Row label="Requested">{formatDateTime(booking.createdAt)}</Row>
            </div>

            <div style={{ padding: '1.25rem', background: 'linear-gradient(135deg, rgba(37, 99, 235, 0.05) 0%, rgba(59, 130, 246, 0.02) 100%)', borderRadius: '0.625rem', border: '1px solid rgba(37, 99, 235, 0.1)', marginBottom: '1.5rem' }}>
              <div style={{ marginBottom: '0.75rem' }}>
                <div style={{ fontSize: '0.75rem', color: '#64748b', marginBottom: '0.375rem' }}>{booking.quote ? 'Typical Repair' : 'Typical Range'}</div>
                <div style={{ fontSize: '1rem', fontWeight: '700', color: '#64748b' }}>
                  {peso(booking.service.minPrice)}–{peso(booking.service.maxPrice)}{perUnit(booking)}
                </div>
              </div>
              <div>
                <div style={{ fontSize: '0.75rem', color: '#2563eb', marginBottom: '0.375rem' }}>
                  {!booking.quote ? 'Your Price' : inspectionOnly ? 'Inspection Fee' : 'Accepted Quote'}
                </div>
                <div style={{ fontSize: '1.75rem', fontWeight: '800', color: '#2563eb', letterSpacing: '-0.03em' }}>
                  {peso(booking.servicePrice)}
                </div>
                {booking.priceUnit && (
                  <div style={{ fontSize: '0.8125rem', color: '#475569', marginTop: '0.25rem' }}>
                    {booking.priceChanged
                      ? `Booked as ${booking.quantityLabel} × ${peso(booking.unitPrice)}; price changed on site`
                      : `${booking.quantityLabel} × ${peso(booking.unitPrice)}`}
                  </div>
                )}
                {booking.quote && (
                  <div style={{ fontSize: '0.8125rem', color: '#475569', marginTop: '0.25rem' }}>
                    {inspectionOnly
                      ? 'Quote the repair after checking (Repair Quote, on the left).'
                      : `Includes your ${peso(booking.quote.inspectionFee)} inspection fee.`}
                  </div>
                )}
              </div>
            </div>

            <div style={{ display: 'flex', flexDirection: 'column', gap: '0.625rem' }}>
              {can.accept && (
                <button
                  type="button"
                  className="btn-booking-action btn-accept-booking"
                  style={{ width: '100%', justifyContent: 'center', ...(booking.clash ? { opacity: 0.5, cursor: 'not-allowed' } : {}) }}
                  onClick={() => openAction('accept')}
                  disabled={Boolean(booking.clash)}
                >
                  <i className="bi bi-check-circle me-2"></i>
                  Accept Booking
                </button>
              )}
              {can.accept && booking.clash && (
                <p style={{ fontSize: '0.8125rem', color: '#b45309', margin: 0, textAlign: 'center' }}>
                  <i className="bi bi-calendar-x me-1"></i>{booking.clash.message}
                </p>
              )}
              {can.decline && (
                <button type="button" className="btn-booking-action btn-decline-booking" style={{ width: '100%', justifyContent: 'center' }} onClick={() => openAction('decline')}>
                  <i className="bi bi-x-circle me-2"></i>
                  Decline Booking
                </button>
              )}
              {can.start && (
                <button type="button" className="btn-booking-action btn-start-service" style={{ width: '100%', justifyContent: 'center' }} onClick={() => openAction('start')}>
                  <i className="bi bi-play-circle me-2"></i>
                  Start Service
                </button>
              )}
              {today && (
                <p style={{ fontSize: '0.8125rem', color: '#64748b', margin: 0, textAlign: 'center' }}>
                  You can start this job on {formatBookingDate(booking.date)}.
                </p>
              )}
              {can.complete && (
                <button
                  type="button"
                  className="btn-booking-action btn-accept-booking"
                  style={{
                    width: '100%', justifyContent: 'center', background: 'linear-gradient(135deg, #10b981 0%, #059669 100%)',
                    ...(completeBlocker ? { opacity: 0.5, cursor: 'not-allowed' } : {}),
                  }}
                  onClick={() => openAction('complete')}
                  disabled={Boolean(completeBlocker)}
                >
                  <i className={`bi ${inspectionOnly ? 'bi-clipboard-check' : 'bi-check-circle'} me-2`}></i>
                  {inspectionOnly ? 'Finish as Inspection Only' : 'Mark Job as Done'}
                </button>
              )}
              {can.complete && completeBlocker && (
                <p style={{ fontSize: '0.8125rem', color: '#64748b', margin: 0, textAlign: 'center' }}>{completeBlocker}</p>
              )}
              {booking.resident.phone && (
                <a className="btn-booking-action btn-view-details" style={{ width: '100%', justifyContent: 'center', textDecoration: 'none' }} href={`tel:${booking.resident.phone}`}>
                  <i className="bi bi-telephone me-2"></i>
                  Call Resident
                </a>
              )}
              {can.cancel && (
                <button type="button" className="btn-booking-action btn-decline-booking" style={{ width: '100%', justifyContent: 'center' }} onClick={() => openAction('cancel')}>
                  <i className="bi bi-x-octagon me-2"></i>
                  Cancel Booking
                </button>
              )}
            </div>
          </div>

          <PaymentCard
            booking={booking}
            viewer="provider"
            onUpdated={(updated, message) => { setBooking(updated); setNotice(message); }}
            cardClassName="detail-card-provider"
            titleClassName="detail-card-title"
          />

          <div className="detail-card-provider">
            <h3 className="detail-card-title">
              <i className="bi bi-clock-history"></i>
              Timeline
            </h3>
            <div className="timeline-container">
              {timeline.map((item) => (
                <div key={item.key} className={`timeline-item-provider ${item.done ? 'active' : 'pending'}`}>
                  <div className="timeline-dot-provider">
                    <i className={`bi ${item.done ? 'bi-check' : 'bi-clock'}`}></i>
                  </div>
                  <div className="timeline-content-provider">
                    <div className="timeline-label-provider">{item.label}</div>
                    {item.at && <div className="timeline-time-provider">{formatDateTime(item.at)}</div>}
                    {item.remarks && <div className="timeline-time-provider">“{item.remarks}”</div>}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </div>

      {modal && (
        <div className="modal-overlay-provider" onClick={closeAction}>
          <div className="modal-content-provider" onClick={(e) => e.stopPropagation()} role="dialog" aria-modal="true">
            <div className="modal-header-provider">
              <h3 className="modal-title-provider">{modal.title}</h3>
              <button type="button" className="modal-close-btn" onClick={closeAction} disabled={submitting}>
                <i className="bi bi-x"></i>
              </button>
            </div>
            <div className="modal-body-provider">
              <p style={{ marginBottom: modal.reason ? '0.5rem' : 0 }}>
                <strong>Resident:</strong> {booking.resident.name}<br />
                <strong>Service:</strong> {booking.service.name}{booking.quantityLabel && ` (${booking.quantityLabel})`}<br />
                <strong>Date:</strong> {formatBookingDate(booking.date)} at {formatBookingTime(booking.time)}<br />
                <strong>{inspectionOnly ? 'Inspection fee' : 'Price'}:</strong> {peso(booking.servicePrice)}
              </p>
              {modal.reason && (
                <textarea
                  className="form-input-enhanced"
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                  placeholder={modal.reason}
                  rows="4"
                  maxLength={500}
                  aria-label="Reason"
                  style={{ width: '100%', marginTop: '0.5rem' }}
                />
              )}
              <div className={modal.warning ? 'modal-warning' : 'modal-success'}>
                <i className={`bi ${modal.warning ? 'bi-exclamation-triangle' : 'bi-info-circle'}`}></i>
                <span>
                  {typeof modal.note === 'function' ? modal.note(booking) : (modal.note ?? 'The resident will see your reason on their booking.')}
                </span>
              </div>
              {action === 'cancel' && booking.isLateToCancel && (
                <div className="modal-warning" style={{ marginTop: '0.75rem' }}>
                  <i className="bi bi-clock-history"></i>
                  <span>
                    The job starts in less than {booking.rules?.lateCancelHours ?? 24} hours, so this will be recorded as a <strong>late cancellation</strong> on
                    your account. If you only need another time, ask the resident for a new time instead.
                  </span>
                </div>
              )}
              {actionError && <p style={{ color: '#dc2626', margin: '0.75rem 0 0' }}>{actionError}</p>}
            </div>
            <div className="modal-footer-provider">
              <button type="button" className="btn-modal-secondary" onClick={closeAction} disabled={submitting}>
                Back
              </button>
              <button type="button" className={modal.style} onClick={runAction} disabled={submitting}>
                <i className={`bi ${modal.icon}`}></i>
                {submitting ? 'Saving…' : modal.button}
              </button>
            </div>
          </div>
        </div>
      )}
    </ProviderLayout>
  );
};

export default JobDetails;
