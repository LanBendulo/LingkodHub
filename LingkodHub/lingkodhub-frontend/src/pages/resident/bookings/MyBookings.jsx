import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderAvatar from '../../../components/marketplace/ProviderAvatar';
import ResidentTodoList from '../../../components/bookings/ResidentTodoList';
import { useBookingList } from '../../../hooks/useBookingList';
import { useResidentOverview } from '../../../hooks/useResidentOverview';
import { peso, formatRating } from '../../../utils/providers';
import { closedLabel, formatBookingDate, formatTimeRange, isClosedStatus, residentTodo, statusMeta } from '../../../utils/bookings';
import './MyBookings.css';

// Tab id -> status filter sent to the API
const TABS = [
  { id: 'all', label: 'All', status: '' },
  { id: 'confirmed', label: 'Upcoming', status: 'confirmed,scheduled' },
  { id: 'pending', label: 'Requested', status: 'pending' },
  { id: 'in-progress', label: 'In progress', status: 'in-progress,for-confirmation,disputed' },
  { id: 'completed', label: 'Completed', status: 'completed' },
  { id: 'cancelled', label: 'Cancelled', status: 'cancelled,declined,expired,no-show' },
];

const countFor = (counts, tab) => {
  if (!tab.status) return counts.all ?? 0;
  return tab.status.split(',').reduce((sum, status) => sum + (counts[status] ?? 0), 0);
};

const dateParts = (date) => {
  const [year, month, day] = date.split('-').map(Number);
  const d = new Date(year, month - 1, day);
  return { month: d.toLocaleDateString('en-PH', { month: 'short' }).toUpperCase(), day, year };
};

const BookingCard = ({ booking, onOpen }) => {
  const badge = statusMeta(booking.status);
  const todo = residentTodo(booking);
  const date = dateParts(booking.date);
  const closed = isClosedStatus(booking.status);

  return (
    <article className={`rx-card rb-card ${closed ? 'is-closed' : ''}`} aria-labelledby={`rb-title-${booking.id}`}>
      <div className="rb-top">
        <div className="rb-date" aria-hidden="true">
          <span className="rb-date-month">{date.month}</span>
          <span className="rb-date-day">{date.day}</span>
          <span className="rb-date-year">{date.year}</span>
        </div>

        <div className="rb-main">
          <h2 id={`rb-title-${booking.id}`} className="rb-service">
            <Link to={`/resident/bookings/${booking.id}`}>
              {booking.service.name}{booking.quantityLabel && ` (${booking.quantityLabel})`}
            </Link>
          </h2>
          <div className="rb-provider">
            <ProviderAvatar provider={booking.provider} className="rb-avatar" style={{ fontSize: '0.625rem' }} />
            <span className="rb-provider-name">{booking.provider.businessName}</span>
            {booking.provider.isVerified && <i className="bi bi-patch-check-fill rb-verified" title="Approved by LingkodHub" aria-label="Approved by LingkodHub"></i>}
            <span className="rb-rating"><i className="bi bi-star-fill" aria-hidden="true"></i>{formatRating(booking.provider.averageRating)}</span>
          </div>
          <ul className="rb-facts">
            <li><i className="bi bi-calendar3" aria-hidden="true"></i>{formatBookingDate(booking.date)}</li>
            <li><i className="bi bi-clock" aria-hidden="true"></i>{formatTimeRange(booking)}</li>
            <li><i className="bi bi-geo-alt" aria-hidden="true"></i>{booking.barangay}</li>
            <li className="rb-ref">{booking.reference}</li>
          </ul>
        </div>

        <div className="rb-side">
          <span className="rx-pill" style={{ color: badge.color, background: badge.bg }}>
            <i className={`bi ${badge.icon}`} aria-hidden="true"></i>{badge.label}
          </span>
          <span className="rb-price">{peso(booking.totalAmount)}</span>
        </div>
      </div>

      {todo && (
        <Link to={`/resident/bookings/${booking.id}`} className="rb-todo">
          <i className={`bi ${todo.icon}`} aria-hidden="true"></i>
          <span><strong>Needs your action:</strong> {todo.label.toLowerCase()}</span>
          <i className="bi bi-chevron-right" aria-hidden="true"></i>
        </Link>
      )}

      {closed && booking.cancelReason && (
        <p className="rb-note"><i className="bi bi-info-circle" aria-hidden="true"></i>{closedLabel(booking.status)}: {booking.cancelReason}</p>
      )}

      <div className="rb-foot">
        {booking.review && (
          <span className="rb-rated"><i className="bi bi-star-fill" aria-hidden="true"></i>You rated {booking.review.rating}/5</span>
        )}
        <div className="rb-actions">
          {booking.can?.cancel && (
            <button type="button" className="rx-btn rx-btn-danger rx-btn-sm" onClick={() => onOpen(booking, 'cancel')}>
              {booking.status === 'pending' ? 'Cancel request' : 'Cancel booking'}
            </button>
          )}
          {booking.can?.review && (
            <button type="button" className="rx-btn rx-btn-secondary rx-btn-sm" onClick={() => onOpen(booking, 'review')}>
              <i className="bi bi-star" aria-hidden="true"></i>Leave a review
            </button>
          )}
          <button type="button" className="rx-btn rx-btn-primary rx-btn-sm" onClick={() => onOpen(booking)}>
            View details
          </button>
        </div>
      </div>
    </article>
  );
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
    <MarketplaceLayout>
      <div className="rx-page rb-page">
        <div className="marketplace-container">
          <div className="rx-head">
            <div>
              <h1>My Bookings</h1>
              <p>Every service you've booked, with its status and what to do next.</p>
            </div>
            <div className="rx-head-actions">
              <Link to="/resident/find-services" className="rx-btn rx-btn-primary"><i className="bi bi-plus-lg" aria-hidden="true"></i>Book a service</Link>
            </div>
          </div>

          <ResidentTodoList items={overview?.needsAction} />

          <div className="rx-tabs" role="tablist" aria-label="Booking status">
            {TABS.map((tab) => (
              <button
                key={tab.id}
                type="button"
                role="tab"
                aria-selected={activeTab === tab.id}
                className={`rx-tab ${activeTab === tab.id ? 'is-active' : ''}`}
                onClick={() => selectTab(tab.id)}
              >
                {tab.label}
                <span className="rx-count">{countFor(counts, tab)}</span>
              </button>
            ))}
          </div>

          <div className="rb-filters" role="search">
            <div className="rx-search">
              <i className="bi bi-search" aria-hidden="true"></i>
              <input
                type="search"
                aria-label="Search bookings"
                placeholder="Search by service, provider or booking number"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
              />
            </div>
            <select className="rx-select rb-sort" aria-label="Sort by" value={sortBy} onChange={(e) => { setSortBy(e.target.value); setPage(1); }}>
              <option value="newest">Sort: Newest booked</option>
              <option value="oldest">Sort: Oldest booked</option>
              <option value="date">Sort: Service date</option>
              <option value="price-high">Sort: Price, high to low</option>
              <option value="price-low">Sort: Price, low to high</option>
            </select>
          </div>

          <div className="rb-list" style={{ opacity: loading && bookings.length ? 0.6 : 1 }} aria-busy={loading}>
            {error ? (
              <div className="rx-card rx-empty">
                <div className="rx-empty-icon"><i className="bi bi-exclamation-triangle" aria-hidden="true"></i></div>
                <h3>Couldn't load your bookings</h3>
                <p>{error}</p>
              </div>
            ) : loading && bookings.length === 0 ? (
              <div className="rx-card rx-empty"><p>Loading your bookings…</p></div>
            ) : bookings.length === 0 ? (
              <div className="rx-card rx-empty">
                <div className="rx-empty-icon"><i className="bi bi-calendar-x" aria-hidden="true"></i></div>
                <h3>{counts.all ? 'No bookings here' : 'No bookings yet'}</h3>
                <p>{counts.all ? 'Try another tab or a different search.' : 'Find a provider and book your first service.'}</p>
                {!counts.all && <Link to="/resident/find-services" className="rx-btn rx-btn-primary"><i className="bi bi-search" aria-hidden="true"></i>Find a service</Link>}
              </div>
            ) : (
              bookings.map((booking) => <BookingCard key={booking.id} booking={booking} onOpen={openBooking} />)
            )}
          </div>

          {lastPage > 1 && (
            <nav className="rx-pager" aria-label="Pages">
              <button type="button" className="rx-btn rx-btn-secondary rx-btn-sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                <i className="bi bi-chevron-left" aria-hidden="true"></i>Previous
              </button>
              <span>Page {page} of {lastPage}</span>
              <button type="button" className="rx-btn rx-btn-secondary rx-btn-sm" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
                Next<i className="bi bi-chevron-right" aria-hidden="true"></i>
              </button>
            </nav>
          )}
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default MyBookings;
