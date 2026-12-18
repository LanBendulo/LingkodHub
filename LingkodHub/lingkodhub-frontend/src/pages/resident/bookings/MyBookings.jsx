import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderAvatar from '../../../components/marketplace/ProviderAvatar';
import { useBookingList } from '../../../hooks/useBookingList';
import { peso, formatRating } from '../../../utils/providers';
import { closedLabel, formatBookingDate, formatBookingTime, isClosedStatus, residentTodo, statusMeta } from '../../../utils/bookings';
import ResidentTodoList from '../../../components/bookings/ResidentTodoList';
import { useResidentOverview } from '../../../hooks/useResidentOverview';
import './MyBookings.css';

// Tab id -> status filter sent to the API
const TABS = [
  { id: 'all', label: 'All', status: '' },
  { id: 'confirmed', label: 'Upcoming', status: 'confirmed,scheduled' },
  { id: 'pending', label: 'Pending', status: 'pending' },
  { id: 'in-progress', label: 'In Progress', status: 'in-progress,for-confirmation,disputed' },
  { id: 'completed', label: 'Completed', status: 'completed' },
  { id: 'cancelled', label: 'Cancelled', status: 'cancelled,declined,expired,no-show' },
];

const countFor = (counts, tabId) => {
  const tab = TABS.find((t) => t.id === tabId);
  if (!tab.status) return counts.all ?? 0;
  return tab.status.split(',').reduce((sum, status) => sum + (counts[status] ?? 0), 0);
};

const MyBookings = () => {
  const navigate = useNavigate();
  const [activeTab, setActiveTab] = useState('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [sortBy, setSortBy] = useState('newest');
  const [page, setPage] = useState(1);
  const overview = useResidentOverview();

  useEffect(() => {
    const timer = setTimeout(() => { setDebouncedSearch(searchQuery.trim()); setPage(1); }, 350);
    return () => clearTimeout(timer);
  }, [searchQuery]);

  const { bookings, meta, counts, loading, error } = useBookingList('/bookings', {
    status: TABS.find((t) => t.id === activeTab).status,
    q: debouncedSearch,
    sort: sortBy,
    page,
  });
  const lastPage = meta?.last_page ?? 1;

  const selectTab = (tabId) => { setActiveTab(tabId); setPage(1); };
  // action: 'cancel' or 'review' opens that dialog on the details page.
  const openBooking = (booking, action = null) =>
    navigate(`/resident/bookings/${booking.id}${action ? `?${action}=1` : ''}`);

  return (
    <MarketplaceLayout showSearch={false}>
      <div className="my-bookings-page">
        <div className="marketplace-container">
          <div className="page-header-compact">
            <div>
              <h1>My Bookings</h1>
              <p>Manage your scheduled and completed home services.</p>
            </div>
          </div>

          <ResidentTodoList items={overview?.needsAction} />

          {/* Summary Chips */}
          <div className="summary-chips">
            {[['confirmed', 'Upcoming'], ['completed', 'Completed'], ['pending', 'Pending'], ['cancelled', 'Cancelled']].map(([id, label]) => (
              <div key={id} className={`summary-chip ${id}`} onClick={() => selectTab(id)}>
                <span className="chip-label">{label}</span>
                <span className="chip-value">{countFor(counts, id)}</span>
              </div>
            ))}
          </div>

          {/* Status Tabs */}
          <div className="status-tabs">
            {TABS.map((tab) => (
              <button
                key={tab.id}
                type="button"
                className={`status-tab ${activeTab === tab.id ? 'active' : ''}`}
                onClick={() => selectTab(tab.id)}
              >
                {tab.label}
              </button>
            ))}
          </div>

          {/* Search and Sort */}
          <div className="search-filter-row">
            <div className="search-box-bookings">
              <i className="bi bi-search"></i>
              <input
                type="text"
                placeholder="Search by service, provider or booking number..."
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
              />
            </div>
            <select className="sort-dropdown" value={sortBy} onChange={(e) => { setSortBy(e.target.value); setPage(1); }}>
              <option value="newest">Newest</option>
              <option value="oldest">Oldest</option>
              <option value="date">Service Date</option>
              <option value="price-high">Price: High to Low</option>
              <option value="price-low">Price: Low to High</option>
            </select>
          </div>

          {/* Bookings List */}
          <div className="bookings-container" style={{ opacity: loading && bookings.length ? 0.6 : 1 }}>
            {error ? (
              <div className="empty-state-modern">
                <div className="empty-illustration"><i className="bi bi-exclamation-triangle"></i></div>
                <h3>Could not load your bookings</h3>
                <p>{error}</p>
              </div>
            ) : loading && bookings.length === 0 ? (
              <p style={{ textAlign: 'center', color: '#64748b', padding: '2rem 0' }}>Loading bookings…</p>
            ) : bookings.length === 0 ? (
              <div className="empty-state-modern">
                <div className="empty-illustration"><i className="bi bi-calendar-x"></i></div>
                <h3>{counts.all ? 'No bookings match' : 'No bookings yet'}</h3>
                <p>{counts.all ? 'Try another tab or search.' : 'Book your first service to get started.'}</p>
                <button type="button" className="btn-explore" onClick={() => navigate('/resident/find-services')}>
                  <i className="bi bi-search"></i>
                  Explore Services
                </button>
              </div>
            ) : (
              bookings.map((booking) => {
                const badge = statusMeta(booking.status);
                const todo = residentTodo(booking);
                return (
                  <div key={booking.id} className="booking-card-modern">
                    <div className="booking-header">
                      <div className="provider-section">
                        <ProviderAvatar provider={booking.provider} className="provider-avatar-modern" style={{ fontSize: '0.9375rem' }} />
                        <div className="provider-details">
                          <div className="provider-name-row">
                            <h3>{booking.provider.businessName}</h3>
                            {booking.provider.isVerified && <i className="bi bi-patch-check-fill verified-icon"></i>}
                          </div>
                          <div className="provider-rating-row">
                            <i className="bi bi-star-fill"></i>
                            <span>{formatRating(booking.provider.averageRating)}</span>
                            <span style={{ color: '#94a3b8', marginLeft: '0.5rem' }}>{booking.reference}</span>
                          </div>
                        </div>
                      </div>
                      <div className="status-badge-modern" style={{ color: badge.color, background: badge.bg }}>
                        <i className={`bi ${badge.icon}`}></i>
                        {badge.label}
                      </div>
                    </div>

                    <div className="booking-body">
                      <div className="booking-info-grid">
                        <div className="info-item">
                          <div className="info-label"><i className="bi bi-briefcase"></i> Service</div>
                          <div className="info-value">
                            {booking.service.name}{booking.quantityLabel && ` (${booking.quantityLabel})`}
                          </div>
                        </div>
                        <div className="info-item">
                          <div className="info-label"><i className="bi bi-calendar3"></i> Date</div>
                          <div className="info-value">{formatBookingDate(booking.date)}</div>
                        </div>
                        <div className="info-item">
                          <div className="info-label"><i className="bi bi-clock"></i> Time</div>
                          <div className="info-value">{formatBookingTime(booking.time)}</div>
                        </div>
                        <div className="info-item">
                          <div className="info-label"><i className="bi bi-geo-alt"></i> Location</div>
                          <div className="info-value">{booking.barangay}</div>
                        </div>
                      </div>

                      <div className="booking-price-row">
                        <span className="price-label">Price</span>
                        <span className="price-value">{peso(booking.totalAmount)}</span>
                      </div>

                      {todo && (
                        <div className="ra-todo-tag"><i className={`bi ${todo.icon}`}></i>Needs your action: {todo.label.toLowerCase()}</div>
                      )}

                      {isClosedStatus(booking.status) && booking.cancelReason && (
                        <div className="cancel-info">
                          <i className="bi bi-info-circle"></i>
                          <span>{closedLabel(booking.status)}: {booking.cancelReason}</span>
                        </div>
                      )}
                    </div>

                    <div className="booking-footer">
                      <button type="button" className="btn-action primary" onClick={() => openBooking(booking)}>
                        View Details
                      </button>
                      {booking.can?.cancel && (
                        <button type="button" className="btn-action danger" onClick={() => openBooking(booking, 'cancel')}>
                          {booking.status === 'pending' ? 'Cancel Request' : 'Cancel Booking'}
                        </button>
                      )}
                      {booking.can?.review && (
                        <button type="button" className="btn-action review" onClick={() => openBooking(booking, 'review')}>
                          <i className="bi bi-star"></i> Leave Review
                        </button>
                      )}
                      {booking.review && (
                        <span className="booking-reviewed" title="Your rating">
                          <i className="bi bi-star-fill"></i> You rated {booking.review.rating}/5
                        </span>
                      )}
                    </div>
                  </div>
                );
              })
            )}
          </div>

          {lastPage > 1 && (
            <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '1rem', margin: '1.5rem 0' }}>
              <button type="button" className="btn-action secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                <i className="bi bi-chevron-left"></i> Previous
              </button>
              <span style={{ color: '#64748b' }}>Page {page} of {lastPage}</span>
              <button type="button" className="btn-action secondary" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
                Next <i className="bi bi-chevron-right"></i>
              </button>
            </div>
          )}
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default MyBookings;
