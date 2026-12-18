import { Link } from 'react-router-dom';
import { formatBookingDate, formatBookingTime, statusMeta } from '../../utils/bookings';
import { peso } from '../../utils/providers';

/**
 * A provider's bookings as compact rows: time (and date), service, resident, barangay, status.
 * `onStart(booking)` adds a Start button to jobs that can be started; `busyId` disables it while saving.
 */
const JobList = ({ bookings, showDate = false, empty = 'Nothing here.', onStart = null, busyId = null }) => {
  if (!bookings?.length) return <p className="pv-empty">{empty}</p>;

  return (
    <ul className="pv-jobs">
      {bookings.map((booking) => {
        const badge = statusMeta(booking.status);
        const waitingReschedule = booking.reschedules?.some((r) => r.status === 'pending');
        return (
          <li key={booking.id} className="pv-job">
            <div className="pv-job-time">
              <strong>{formatBookingTime(booking.time)}</strong>
              {showDate && <span>{formatBookingDate(booking.date, { month: 'short', day: 'numeric', weekday: 'short' })}</span>}
            </div>
            <div className="pv-job-main">
              <div className="pv-job-title">
                <i className={`bi ${booking.service.categoryIcon || 'bi-tools'} me-1`}></i>
                {booking.service.name}
                {booking.quantityLabel && <span className="pv-job-qty"> · {booking.quantityLabel}</span>}
              </div>
              <div className="pv-job-meta">
                {booking.resident.name} · {booking.barangay} · {peso(booking.servicePrice)} · {booking.reference}
              </div>
              {waitingReschedule && <div className="pv-job-meta" style={{ color: '#b45309' }}>New time requested</div>}
            </div>
            <div className="pv-job-side">
              <span className="pv-badge" style={{ color: badge.color, background: badge.bg }}>{badge.label}</span>
              <div style={{ display: 'flex', gap: '0.375rem' }}>
                {onStart && booking.can?.start && (
                  <button type="button" className="pv-button pv-primary" onClick={() => onStart(booking)} disabled={busyId === booking.id}>
                    <i className="bi bi-play-circle"></i> {busyId === booking.id ? 'Starting…' : 'Start'}
                  </button>
                )}
                <Link to={`/provider/booking/${booking.id}`} className="pv-button pv-outline">Open</Link>
              </div>
            </div>
          </li>
        );
      })}
    </ul>
  );
};

export default JobList;
