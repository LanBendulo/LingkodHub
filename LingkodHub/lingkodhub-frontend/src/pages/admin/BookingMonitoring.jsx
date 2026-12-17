import { Fragment, useEffect, useState } from 'react';
import AdminLayout from '../../layouts/AdminLayout';
import { useBookingList } from '../../hooks/useBookingList';
import { useBooking } from '../../hooks/useBooking';
import { peso } from '../../utils/providers';
import {
  buildTimeline, formatBookingDate, formatBookingTime, formatDateTime, paymentLabel, statusMeta,
} from '../../utils/bookings';
import { stageMeta } from '../../utils/payments';
import './AdminPages.css';

const STATUS_FILTERS = [
  { value: '', label: 'All Status' },
  { value: 'pending', label: 'Pending' },
  { value: 'confirmed,scheduled', label: 'Confirmed' },
  { value: 'in-progress', label: 'In Progress' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
  { value: 'declined', label: 'Declined' },
  { value: 'expired', label: 'Expired' },
  { value: 'no-show', label: 'No-show' },
];

/** Loads one booking's status history when its row is opened. */
const BookingHistory = ({ id }) => {
  const { booking, error } = useBooking(`/admin/bookings/${id}`);
  if (error) return <span style={{ color: '#dc2626' }}>{error}</span>;
  if (!booking) return <span style={{ color: '#64748b' }}>Loading…</span>;
  return buildTimeline(booking).filter((item) => item.done).map((item) => (
    <div key={item.key}>
      {formatDateTime(item.at)}: {item.label}{item.by ? ` (${item.by})` : ''}{item.remarks ? ` — “${item.remarks}”` : ''}
    </div>
  ));
};

/** Read-only view of every booking on the platform. */
const BookingMonitoring = () => {
  const [filterStatus, setFilterStatus] = useState('');
  const [searchTerm, setSearchTerm] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [sortBy, setSortBy] = useState('newest');
  const [page, setPage] = useState(1);
  const [expandedId, setExpandedId] = useState(null);

  useEffect(() => {
    const timer = setTimeout(() => { setDebouncedSearch(searchTerm.trim()); setPage(1); }, 350);
    return () => clearTimeout(timer);
  }, [searchTerm]);

  const { bookings, meta, counts, loading, error } = useBookingList('/admin/bookings', {
    status: filterStatus, q: debouncedSearch, sort: sortBy, page, per_page: 20,
  });
  const lastPage = meta?.last_page ?? 1;
  const active = (counts.confirmed ?? 0) + (counts.scheduled ?? 0) + (counts['in-progress'] ?? 0);

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Dashboard</span>
            <i className="bi bi-chevron-right" style={{ fontSize: '0.7rem', margin: '0 0.25rem' }}></i>
            <span>Booking Monitoring</span>
          </div>
          <h1 className="page-title">Booking Monitoring</h1>
          <p className="page-subtitle">All bookings on the platform, newest first. Click a booking number for details.</p>
        </div>
      </div>

      <div className="stats-grid-small">
        <div className="stat-card-small">
          <div className="stat-label-small">Total Bookings</div>
          <div className="stat-value-small">{counts.all ?? 0}</div>
        </div>
        <div className="stat-card-small">
          <div className="stat-label-small">Pending</div>
          <div className="stat-value-small">{counts.pending ?? 0}</div>
        </div>
        <div className="stat-card-small">
          <div className="stat-label-small">Active</div>
          <div className="stat-value-small">{active}</div>
        </div>
        <div className="stat-card-small">
          <div className="stat-label-small">Completed</div>
          <div className="stat-value-small">{counts.completed ?? 0}</div>
        </div>
        <div className="stat-card-small">
          <div className="stat-label-small">Completed Value</div>
          <div className="stat-value-small">{peso(meta?.completedValue ?? 0)}</div>
        </div>
      </div>

      <div className="filter-bar">
        <div className="filter-row">
          <div className="search-input-wrapper">
            <i className="bi bi-search"></i>
            <input
              type="text"
              placeholder="Search by booking number, service, provider or resident..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
            />
          </div>
          <select className="filter-select" value={filterStatus} onChange={(e) => { setFilterStatus(e.target.value); setPage(1); }}>
            {STATUS_FILTERS.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </select>
          <select className="filter-select" value={sortBy} onChange={(e) => { setSortBy(e.target.value); setPage(1); }}>
            <option value="newest">Newest first</option>
            <option value="oldest">Oldest first</option>
            <option value="date">By service date</option>
            <option value="price-high">Amount: high to low</option>
          </select>
        </div>
      </div>

      {error && <p style={{ color: '#dc2626' }}>{error}</p>}

      <div className="admin-table-card" style={{ opacity: loading && bookings.length ? 0.6 : 1 }}>
        <table className="admin-table">
          <thead>
            <tr>
              <th>Booking</th>
              <th>Service</th>
              <th>Resident</th>
              <th>Provider</th>
              <th>Schedule</th>
              <th>Barangay</th>
              <th className="text-end">Amount</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {bookings.length === 0 && (
              <tr>
                <td colSpan={8} style={{ textAlign: 'center', color: '#64748b', padding: '2rem' }}>
                  {loading ? 'Loading bookings…' : 'No bookings match these filters.'}
                </td>
              </tr>
            )}
            {bookings.map((booking) => {
              const badge = statusMeta(booking.status);
              const expanded = expandedId === booking.id;
              return (
                <Fragment key={booking.id}>
                  <tr>
                    <td>
                      <button
                        type="button"
                        onClick={() => setExpandedId(expanded ? null : booking.id)}
                        style={{ border: 'none', background: 'none', padding: 0, fontWeight: 700, color: '#2563eb', cursor: 'pointer' }}
                        aria-expanded={expanded}
                      >
                        {booking.reference} <i className={`bi bi-chevron-${expanded ? 'up' : 'down'}`}></i>
                      </button>
                    </td>
                    <td>
                      <div style={{ fontWeight: 600 }}>{booking.service.name}</div>
                      <div style={{ fontSize: '0.75rem', color: '#64748b' }}>{booking.service.category}</div>
                    </td>
                    <td>{booking.resident.name}</td>
                    <td>{booking.provider.businessName}</td>
                    <td>
                      <div>{formatBookingDate(booking.date)}</div>
                      <div style={{ fontSize: '0.75rem', color: '#64748b' }}>{formatBookingTime(booking.time)}</div>
                    </td>
                    <td style={{ color: '#64748b', fontSize: '0.8125rem' }}>{booking.barangay}</td>
                    <td className="text-end" style={{ fontWeight: 700 }}>{peso(booking.totalAmount)}</td>
                    <td>
                      <span className="status-badge" style={{ color: badge.color, background: badge.bg }}>{badge.label}</span>
                    </td>
                  </tr>
                  {expanded && (
                    <tr>
                      <td colSpan={8} style={{ background: '#f8fafc' }}>
                        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: '1rem', fontSize: '0.8125rem' }}>
                          <div>
                            <strong>Resident</strong><br />
                            {booking.resident.name} · {booking.resident.phone || '—'}<br />
                            {booking.resident.email}<br />
                            {booking.address}, {booking.barangay}
                          </div>
                          <div>
                            <strong>Provider</strong><br />
                            {booking.provider.businessName} ({booking.provider.ownerName})<br />
                            {booking.provider.phone || '—'}<br />
                            Payment: {paymentLabel(booking.payment?.method)} · {stageMeta(booking.payment?.stage).label}
                          </div>
                          <div>
                            <strong>Problem</strong><br />
                            {booking.notes}
                            {booking.cancelReason && (<><br /><strong>Reason:</strong> {booking.cancelReason}</>)}
                          </div>
                          <div>
                            <strong>History</strong><br />
                            <BookingHistory id={booking.id} />
                          </div>
                        </div>
                      </td>
                    </tr>
                  )}
                </Fragment>
              );
            })}
          </tbody>
        </table>
      </div>

      {lastPage > 1 && (
        <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '1rem', marginTop: '1.25rem' }}>
          <button type="button" className="filter-select" style={{ width: 'auto' }} disabled={page <= 1} onClick={() => setPage(page - 1)}>
            <i className="bi bi-chevron-left"></i> Previous
          </button>
          <span style={{ color: '#64748b' }}>Page {page} of {lastPage}</span>
          <button type="button" className="filter-select" style={{ width: 'auto' }} disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
            Next <i className="bi bi-chevron-right"></i>
          </button>
        </div>
      )}
    </AdminLayout>
  );
};

export default BookingMonitoring;
