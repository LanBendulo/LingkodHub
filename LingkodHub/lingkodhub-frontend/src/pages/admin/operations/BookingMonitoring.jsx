import { Fragment, useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import ChatTranscript from '../../../components/messages/ChatTranscript';
import AdminLayout from '../../../layouts/AdminLayout';
import { useBookingList } from '../../../hooks/useBookingList';
import { useBooking } from '../../../hooks/useBooking';
import { peso } from '../../../utils/providers';
import {
  buildTimeline, formatBookingDate, formatBookingTime, formatDateTime, formatTimeRange, paymentLabel, statusMeta,
} from '../../../utils/bookings';
import { stageMeta } from '../../../utils/payments';
import api, { getErrorMessage } from '../../../api/client';
import '../../../components/payments/Payments.css';
import '../../../styles/data-tables.css';

const STATUS_FILTERS = [
  { value: '', label: 'All Status' },
  { value: 'pending', label: 'Pending' },
  { value: 'confirmed,scheduled', label: 'Confirmed' },
  { value: 'in-progress', label: 'In Progress' },
  { value: 'for-confirmation', label: 'To Confirm' },
  { value: 'disputed', label: 'Disputed' },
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
  const moves = (booking.reschedules ?? []).filter((r) => ['accepted', 'changed'].includes(r.status));
  return (
    <>
      {buildTimeline(booking).filter((item) => item.done).map((item) => (
        <div key={item.key}>
          {formatDateTime(item.at)}: {item.label}{item.by ? ` (${item.by})` : ''}{item.remarks ? ` — “${item.remarks}”` : ''}
        </div>
      ))}
      {moves.map((r) => (
        <div key={`r${r.id}`}>
          {formatDateTime(r.respondedAt ?? r.createdAt)}: Moved from {formatBookingDate(r.previousDate)} {formatBookingTime(r.previousTime)} (asked by {r.requestedBy})
        </div>
      ))}
      <div style={{ marginTop: '0.375rem', color: '#64748b' }}>
        Late cancellations: resident {booking.resident.lateCancellations ?? 0}, provider {booking.provider.lateCancellations ?? 0}
      </div>
    </>
  );
};

/** Every booking on the platform. Admins can cancel one that is still active. */
const BookingMonitoring = () => {
  const [params] = useSearchParams();
  const [filterStatus, setFilterStatus] = useState('');
  // ?q= comes from the top bar search.
  const [searchTerm, setSearchTerm] = useState(() => params.get('q') ?? '');
  const [debouncedSearch, setDebouncedSearch] = useState(() => (params.get('q') ?? '').trim());
  const [sortBy, setSortBy] = useState('newest');
  const [page, setPage] = useState(1);
  const [expandedId, setExpandedId] = useState(null);
  const [chatId, setChatId] = useState(null); // the booking whose chat is shown
  const [tick, setTick] = useState(0);
  const [notice, setNotice] = useState('');
  const [cancelling, setCancelling] = useState(null); // the booking being cancelled
  const [reason, setReason] = useState('');
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState('');

  const openCancel = (booking) => { setCancelling(booking); setReason(''); setFormError(''); };
  const closeCancel = () => { if (!saving) setCancelling(null); };
  const submitCancel = async (e) => {
    e.preventDefault();
    if (!reason.trim()) { setFormError('Please give a reason. Both the resident and the provider will see it.'); return; }
    setSaving(true);
    setFormError('');
    try {
      const { data } = await api.post(`/admin/bookings/${cancelling.id}/cancel`, { reason: reason.trim() });
      setNotice(`${cancelling.reference}: ${data.message}`);
      setCancelling(null);
      setTick((t) => t + 1);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setFormError(errors ? Object.values(errors)[0][0] : getErrorMessage(err));
      if (err.response?.status === 409) setTick((t) => t + 1);
    } finally {
      setSaving(false);
    }
  };

  useEffect(() => {
    const timer = setTimeout(() => { setDebouncedSearch(searchTerm.trim()); setPage(1); }, 350);
    return () => clearTimeout(timer);
  }, [searchTerm]);

  const { bookings, meta, counts, loading, error } = useBookingList('/admin/bookings', {
    status: filterStatus, q: debouncedSearch, sort: sortBy, page, per_page: 20,
  }, tick);
  const lastPage = meta?.last_page ?? 1;
  const active = (counts.confirmed ?? 0) + (counts.scheduled ?? 0) + (counts['in-progress'] ?? 0) + (counts['for-confirmation'] ?? 0);

  return (
    <AdminLayout>
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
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

      {notice && (
        <div className="pc-alert" style={{ background: '#ecfdf5', color: '#047857' }}>
          <i className="bi bi-check-circle-fill"></i>
          <span>{notice}</span>
        </div>
      )}
      {(counts.disputed ?? 0) > 0 && (
        <div className="pc-alert" style={{ background: '#fff7ed', color: '#9a3412' }}>
          <i className="bi bi-flag-fill"></i>
          <span>{counts.disputed} booking{counts.disputed === 1 ? ' has' : 's have'} a reported problem. <Link to="/admin/disputes">Review disputes</Link></span>
        </div>
      )}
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
                      <div style={{ fontSize: '0.75rem', color: '#64748b' }}>
                        {booking.service.category}{booking.quantityLabel && ` · ${booking.quantityLabel}`}
                      </div>
                    </td>
                    <td>{booking.resident.name}</td>
                    <td>{booking.provider.businessName}</td>
                    <td>
                      <div>{formatBookingDate(booking.date)}</div>
                      <div style={{ fontSize: '0.75rem', color: '#64748b' }}>{formatTimeRange(booking)}</div>
                    </td>
                    <td style={{ color: '#64748b', fontSize: '0.8125rem' }}>{booking.barangay}</td>
                    <td className="text-end" style={{ fontWeight: 700 }}>{peso(booking.totalAmount)}</td>
                    <td>
                      <span className="status-badge" style={{ color: badge.color, background: badge.bg }}>{badge.label}</span>
                      {booking.cancellation?.late && (
                        <div style={{ fontSize: '0.6875rem', color: '#b45309', marginTop: '0.25rem', whiteSpace: 'nowrap' }}>
                          <i className="bi bi-clock-history"></i> Late, by {booking.cancellation.by}
                        </div>
                      )}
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
                        <div style={{ marginTop: '0.875rem', display: 'flex', gap: '0.5rem', flexWrap: 'wrap' }}>
                          <button type="button" className="pc-small-button" onClick={() => setChatId(chatId === booking.id ? null : booking.id)} aria-expanded={chatId === booking.id}>
                            <i className="bi bi-chat-dots"></i> {chatId === booking.id ? 'Hide messages' : 'Read messages'}
                          </button>
                          {booking.can?.cancel && (
                            <button type="button" className="pc-small-button pc-danger" onClick={() => openCancel(booking)}>
                              <i className="bi bi-x-circle"></i> Cancel booking
                            </button>
                          )}
                        </div>
                        {chatId === booking.id && (
                          <div style={{ marginTop: '0.75rem' }}>
                            <ChatTranscript path={`/admin/bookings/${booking.id}/messages`} />
                          </div>
                        )}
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
      {cancelling && (
        <div className="pc-modal-backdrop" onClick={closeCancel}>
          <div className="pc-modal" role="dialog" aria-modal="true" aria-label="Cancel booking" onClick={(e) => e.stopPropagation()}>
            <h3>Cancel {cancelling.reference}?</h3>
            <p className="pc-message">
              {cancelling.service.name} for {cancelling.resident.name} with {cancelling.provider.businessName},{' '}
              {formatBookingDate(cancelling.date)} at {formatBookingTime(cancelling.time)}. Both will be notified.
              If the resident already paid, the refund will appear under Payments → Refunds due (cash the provider kept is charged to their balance).
            </p>
            <form onSubmit={submitCancel}>
              <label htmlFor="bm-reason">Reason (shown to both)</label>
              <textarea id="bm-reason" className="pc-input" rows={3} maxLength={500} autoFocus value={reason}
                onChange={(e) => setReason(e.target.value)} disabled={saving} />
              {formError && <div className="pc-alert pc-alert-danger" style={{ marginTop: '0.75rem' }}><span>{formError}</span></div>}
              <div className="pc-modal-actions">
                <button type="button" className="pc-small-button" onClick={closeCancel} disabled={saving}>Keep booking</button>
                <button type="submit" className="pc-small-button pc-danger" disabled={saving}>{saving ? 'Cancelling…' : 'Cancel booking'}</button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminLayout>
  );
};

export default BookingMonitoring;
