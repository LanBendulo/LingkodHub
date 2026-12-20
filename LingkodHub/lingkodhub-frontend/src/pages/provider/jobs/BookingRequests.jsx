import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import ProviderLayout from '../../../layouts/ProviderLayout';
import { useBookingList } from '../../../hooks/useBookingList';
import { initials, peso } from '../../../utils/providers';
import { formatBookingDate, formatDateTime, formatTimeRange, statusMeta } from '../../../utils/bookings';
import '../ProviderPages.css';
import './ProviderWorkflow.css';

const FILTERS = [
  { id: 'all', label: 'All', status: '', color: '#2563eb' },
  { id: 'pending', label: 'Pending', status: 'pending', color: '#d97706' },
  { id: 'confirmed', label: 'Confirmed', status: 'confirmed,scheduled', color: '#2563eb' },
  { id: 'in-progress', label: 'In Progress', status: 'in-progress,for-confirmation,disputed', color: '#8b5cf6' },
  { id: 'completed', label: 'Completed', status: 'completed', color: '#10b981' },
  { id: 'declined', label: 'Declined / Cancelled', status: 'declined,cancelled,expired,no-show', color: '#dc2626' },
];

const countFor = (counts, filter) =>
  filter.status ? filter.status.split(',').reduce((sum, s) => sum + (counts[s] ?? 0), 0) : counts.all ?? 0;

const BookingRequests = () => {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const filterId = FILTERS.some((f) => f.id === searchParams.get('tab')) ? searchParams.get('tab') : 'all';
  const filter = FILTERS.find((f) => f.id === filterId);

  // ?q= comes from the top bar search.
  const [search, setSearch] = useState(() => searchParams.get('q') ?? '');
  const [debouncedSearch, setDebouncedSearch] = useState(() => (searchParams.get('q') ?? '').trim());
  useEffect(() => {
    const timer = setTimeout(() => setDebouncedSearch(search.trim()), 350);
    return () => clearTimeout(timer);
  }, [search]);

  const { bookings, counts, loading, error } = useBookingList('/provider/bookings', {
    status: filter.status,
    q: debouncedSearch,
    // Requests waiting for an answer and upcoming jobs are easiest to read by service date.
    sort: ['pending', 'confirmed'].includes(filterId) ? 'date' : 'newest',
    per_page: 50,
  });

  const setFilter = (id) => setSearchParams(id === 'all' ? {} : { tab: id });

  return (
    <ProviderLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right"></i>
            <span>Booking Requests</span>
          </div>
          <h1 className="page-title">Booking Requests</h1>
          <p className="page-subtitle">Manage incoming service requests and bookings</p>
        </div>
      </div>

      {/* Stats */}
      <div className="stats-grid-small">
        {FILTERS.map((f) => (
          <div key={f.id} className="stat-card-small" style={{ cursor: 'pointer' }} onClick={() => setFilter(f.id)}>
            <div className="stat-label-small">{f.id === 'all' ? 'All Requests' : f.label}</div>
            <div className="stat-value-small">{countFor(counts, f)}</div>
          </div>
        ))}
      </div>

      {/* Filter Bar */}
      <div className="filter-bar">
        <div className="filter-row" style={{ gridTemplateColumns: '1fr' }}>
          <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap', alignItems: 'center' }}>
            {FILTERS.map((f) => {
              const active = filterId === f.id;
              return (
                <button
                  key={f.id}
                  type="button"
                  onClick={() => setFilter(f.id)}
                  className={`filter-select ${active ? 'active' : ''}`}
                  style={{
                    background: active ? f.color : '#f8fafc',
                    color: active ? 'white' : '#0f172a',
                    border: `1px solid ${active ? f.color : '#e2e8f0'}`,
                    cursor: 'pointer',
                    width: 'auto',
                  }}
                >
                  {f.label} ({countFor(counts, f)})
                </button>
              );
            })}
            <div className="search-input-wrapper" style={{ marginLeft: 'auto', minWidth: '240px' }}>
              <i className="bi bi-search"></i>
              <input
                type="text"
                placeholder="Search resident, service or BK-number"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>
          </div>
        </div>
      </div>

      {error && <p style={{ color: '#dc2626' }}>{error}</p>}

      {loading && bookings.length === 0 ? (
        <p style={{ color: '#64748b' }}>Loading bookings…</p>
      ) : bookings.length > 0 ? (
        <div style={{ display: 'flex', flexDirection: 'column', gap: '1.125rem', opacity: loading ? 0.6 : 1 }}>
          {bookings.map((booking) => {
            const badge = statusMeta(booking.status);
            return (
              <div key={booking.id} className="booking-card-provider">
                <div className="booking-card-header">
                  <div className="booking-id-badge">
                    <i className="bi bi-bookmark-fill"></i>
                    {booking.reference}
                  </div>
                  <span className="booking-status-badge" style={{ color: badge.color, background: badge.bg }}>
                    {badge.label}
                  </span>
                </div>

                <div className="booking-card-body">
                  <div className="booking-resident">
                    {booking.resident.photo ? (
                      <img src={booking.resident.photo} alt={booking.resident.name} className="resident-avatar-booking" />
                    ) : (
                      <div
                        className="resident-avatar-booking"
                        style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', background: '#e0e7ff', color: '#3730a3', fontWeight: 700 }}
                      >
                        {initials(booking.resident.name)}
                      </div>
                    )}
                    <div className="resident-info-booking">
                      <h4 className="resident-name-booking">{booking.resident.name}</h4>
                      <div className="resident-contact-row">
                        {booking.resident.phone ? (
                          <div className="contact-info-item">
                            <i className="bi bi-telephone-fill"></i>
                            {booking.resident.phone}
                          </div>
                        ) : (
                          <div className="contact-info-item" style={{ color: '#94a3b8' }}>
                            <i className="bi bi-shield-lock"></i>
                            Phone number shown after you accept
                          </div>
                        )}
                      </div>
                    </div>
                  </div>

                  <div className="booking-details-grid">
                    <div className="booking-detail-item">
                      <div className="detail-icon-wrapper detail-icon-service">
                        <i className={`bi ${booking.service.categoryIcon || 'bi-tools'}`}></i>
                      </div>
                      <div className="detail-content">
                        <div className="detail-label">Service</div>
                        <div className="detail-value">
                          {booking.service.name}{booking.quantityLabel && ` (${booking.quantityLabel})`}
                        </div>
                      </div>
                    </div>
                    <div className="booking-detail-item">
                      <div className="detail-icon-wrapper detail-icon-date">
                        <i className="bi bi-calendar-event"></i>
                      </div>
                      <div className="detail-content">
                        <div className="detail-label">Date & Time</div>
                        <div className="detail-value">{formatBookingDate(booking.date)}, {formatTimeRange(booking)}</div>
                      </div>
                    </div>
                    <div className="booking-detail-item">
                      <div className="detail-icon-wrapper detail-icon-location">
                        <i className="bi bi-geo-alt-fill"></i>
                      </div>
                      <div className="detail-content">
                        <div className="detail-label">Location</div>
                        <div className="detail-value">
                          {booking.address ? `${booking.address}, ${booking.barangay}` : booking.barangay}
                        </div>
                      </div>
                    </div>
                    <div className="booking-detail-item">
                      <div className="detail-icon-wrapper detail-icon-price">
                        <i className="bi bi-cash-stack"></i>
                      </div>
                      <div className="detail-content">
                        <div className="detail-label">Your Price</div>
                        <div className="detail-value detail-value-price">{peso(booking.servicePrice)}</div>
                      </div>
                    </div>
                  </div>

                  {booking.notes && (
                    <div className="problem-preview">
                      <div className="problem-preview-label">
                        <i className="bi bi-chat-left-text"></i>
                        Problem Description
                      </div>
                      <p className="problem-preview-text">
                        {booking.notes.length > 150 ? `${booking.notes.substring(0, 150)}...` : booking.notes}
                      </p>
                    </div>
                  )}
                </div>

                <div className="booking-card-footer">
                  <div className="booking-meta-time">
                    <i className="bi bi-clock-history"></i>
                    Requested {formatDateTime(booking.createdAt)}
                  </div>
                  <div className="booking-actions-row">
                    <button
                      type="button"
                      className="btn-booking-action btn-view-details"
                      onClick={() => navigate(`/provider/booking/${booking.id}`)}
                    >
                      <i className="bi bi-eye"></i>
                      {booking.status === 'pending' ? 'Review Request' : 'View Details'}
                    </button>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      ) : !error && (
        <div className="settings-card">
          <div className="settings-card-body text-center py-5">
            <i className="bi bi-inbox" style={{ fontSize: '4rem', color: '#cbd5e1', marginBottom: '1.5rem', display: 'block' }}></i>
            <h3 style={{ fontSize: '1.25rem', fontWeight: '700', color: '#0f172a', marginBottom: '0.5rem' }}>No requests found</h3>
            <p style={{ color: '#64748b', margin: 0, fontSize: '0.9375rem' }}>
              {filterId === 'all' && !debouncedSearch
                ? "You don't have any booking requests yet. They will appear here when residents book your services."
                : 'Nothing matches this filter at the moment.'}
            </p>
          </div>
        </div>
      )}
    </ProviderLayout>
  );
};

export default BookingRequests;
