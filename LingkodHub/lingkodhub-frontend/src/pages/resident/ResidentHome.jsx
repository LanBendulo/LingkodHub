import { Link, useNavigate } from 'react-router-dom';
import { useState } from 'react';
import MarketplaceLayout from '../../layouts/MarketplaceLayout';
import ProviderCard from '../../components/marketplace/ProviderCard';
import ProviderAvatar from '../../components/marketplace/ProviderAvatar';
import ResidentTodoList from '../../components/bookings/ResidentTodoList';
import { useServiceCategories } from '../../hooks/useServiceCategories';
import { useProviderSearch } from '../../hooks/useProviderSearch';
import { useResidentOverview } from '../../hooks/useResidentOverview';
import { useNotifications } from '../../hooks/useNotifications';
import { useSideSwitch } from '../../hooks/useSideSwitch';
import { useAuth } from '../../hooks/useAuth';
import { hasSide } from '../../utils/sides';
import { formatBookingDate, formatTimeRange, statusMeta } from '../../utils/bookings';
import { formatRating } from '../../utils/providers';
import './ResidentHome.css';

const greeting = () => {
  const hour = new Date().getHours();
  if (hour < 12) return 'Good morning';
  if (hour < 18) return 'Good afternoon';
  return 'Good evening';
};

/** "2026-12-22" -> { month: 'DEC', day: '22', weekday: 'Tue' } for the date tile. */
const dateTile = (date) => {
  const [year, month, day] = date.split('-').map(Number);
  const d = new Date(year, month - 1, day);
  return {
    month: d.toLocaleDateString('en-PH', { month: 'short' }).toUpperCase(),
    day: String(day),
    weekday: d.toLocaleDateString('en-PH', { weekday: 'short' }),
  };
};

const UpcomingRow = ({ booking }) => {
  const tile = dateTile(booking.date);
  const badge = statusMeta(booking.status);
  return (
    <li>
      <Link to={`/resident/bookings/${booking.id}`} className="rh-booking">
        <span className="rh-date" aria-hidden="true">
          <span className="rh-date-month">{tile.month}</span>
          <span className="rh-date-day">{tile.day}</span>
          <span className="rh-date-weekday">{tile.weekday}</span>
        </span>
        <span className="rh-booking-main">
          <span className="rh-booking-service">
            {booking.service.name}{booking.quantityLabel && ` (${booking.quantityLabel})`}
          </span>
          <span className="rh-booking-meta">
            {booking.provider.businessName}
            <span aria-hidden="true"> · </span>
            <span className="visually-hidden">{formatBookingDate(booking.date)}, </span>
            {formatTimeRange(booking)}
          </span>
        </span>
        <span className="rx-pill" style={{ color: badge.color, background: badge.bg }}>
          <i className={`bi ${badge.icon}`} aria-hidden="true"></i>{badge.label}
        </span>
        <i className="bi bi-chevron-right rh-chevron" aria-hidden="true"></i>
      </Link>
    </li>
  );
};

const Shortcut = ({ to, icon, label, detail, count, tone }) => (
  <li>
    <Link to={to} className="rh-shortcut">
      <span className={`rh-shortcut-icon ${tone ? `is-${tone}` : ''}`}><i className={`bi ${icon}`} aria-hidden="true"></i></span>
      <span className="rh-shortcut-text">
        <span className="rh-shortcut-label">{label}</span>
        <span className="rh-shortcut-detail">{detail}</span>
      </span>
      {count > 0 && <span className="rx-count rh-shortcut-count">{count > 9 ? '9+' : count}</span>}
      <i className="bi bi-chevron-right rh-chevron" aria-hidden="true"></i>
    </Link>
  </li>
);

/**
 * The resident's home: their own things first (what needs them, active bookings, shortcuts, providers
 * they used before), then ways to find a new provider.
 */
const ResidentHome = () => {
  const { user } = useAuth();
  const navigate = useNavigate();
  const [query, setQuery] = useState('');
  const { categories } = useServiceCategories();
  const overview = useResidentOverview();
  const { unreadCount } = useNotifications();
  const sideSwitch = useSideSwitch('resident');
  const { providers: topProviders, loading: providersLoading } = useProviderSearch({ sort: 'rating', per_page: 4 });

  const upcoming = overview?.upcoming ?? [];
  const activeCount = overview?.activeCount ?? 0;
  const unreadMessages = overview?.unreadMessages ?? 0;
  const bookAgain = overview?.bookAgain ?? [];
  const firstName = user?.firstName || user?.name?.split(' ')[0];

  const search = (e) => {
    e.preventDefault();
    const q = query.trim();
    navigate(q ? `/resident/find-services?q=${encodeURIComponent(q)}` : '/resident/find-services');
  };

  return (
    <MarketplaceLayout>
      <div className="rh-home">
        <section className="rh-welcome" aria-labelledby="rh-title">
          <div className="marketplace-container">
            <p className="rh-hello">{greeting()}, {firstName}</p>
            <h1 id="rh-title">What do you need help with today?</h1>
            <form className="rh-search" onSubmit={search} role="search">
              <i className="bi bi-search" aria-hidden="true"></i>
              <input
                type="search"
                aria-label="Search services or providers"
                placeholder="Try “leak repair” or “aircon cleaning”"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
              />
              <button type="submit">Search</button>
            </form>
            {categories.length > 0 && (
              <ul className="rh-quick" aria-label="Popular categories">
                {categories.map((cat) => (
                  <li key={cat.id}>
                    <Link to={`/resident/find-services?category=${cat.slug}`}>
                      <i className={`bi ${cat.icon}`} aria-hidden="true"></i>{cat.name}
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </section>

        <div className="marketplace-container rh-body">
          <ResidentTodoList items={overview?.needsAction} />

          <div className="rh-grid">
            <section className="rx-card" aria-labelledby="rh-bookings-title">
              <div className="rx-card-head">
                <h2 id="rh-bookings-title"><i className="bi bi-calendar-check" aria-hidden="true"></i>Your bookings</h2>
                {activeCount > 0 && <Link to="/resident/bookings" className="rx-link">All bookings <i className="bi bi-arrow-right" aria-hidden="true"></i></Link>}
              </div>
              {!overview ? (
                <p className="rx-empty">Loading your bookings…</p>
              ) : upcoming.length > 0 ? (
                <>
                  <ul className="rh-bookings">
                    {upcoming.map((booking) => <UpcomingRow key={booking.id} booking={booking} />)}
                  </ul>
                  {activeCount > upcoming.length && (
                    <Link to="/resident/bookings" className="rh-more">
                      {activeCount - upcoming.length} more active booking{activeCount - upcoming.length === 1 ? '' : 's'}
                      <i className="bi bi-arrow-right" aria-hidden="true"></i>
                    </Link>
                  )}
                </>
              ) : (
                <div className="rx-empty">
                  <div className="rx-empty-icon"><i className="bi bi-calendar-plus" aria-hidden="true"></i></div>
                  <h3>No active bookings</h3>
                  <p>When you book a service, it shows up here with its date and status.</p>
                  <Link to="/resident/find-services" className="rx-btn rx-btn-primary"><i className="bi bi-search" aria-hidden="true"></i>Find a service</Link>
                </div>
              )}
            </section>

            <aside className="rx-card" aria-labelledby="rh-shortcuts-title">
              <div className="rx-card-head">
                <h2 id="rh-shortcuts-title"><i className="bi bi-grid" aria-hidden="true"></i>Shortcuts</h2>
              </div>
              <ul className="rh-shortcuts">
                <Shortcut to="/resident/find-services" icon="bi-search" label="Find a service" detail="Providers near you, by price and rating" />
                <Shortcut
                  to="/resident/messages" icon="bi-chat-dots" label="Messages" count={unreadMessages}
                  detail={unreadMessages ? `${unreadMessages} unread from your providers` : 'Chat with your providers'}
                />
                <Shortcut
                  to="/resident/notifications" icon="bi-bell" label="Notifications" count={unreadCount}
                  detail={unreadCount ? `${unreadCount} unread` : 'Updates on your bookings'}
                />
                <Shortcut to="/resident/reviews" icon="bi-star" label="My reviews" detail="Rate finished jobs, edit your reviews" />
                {sideSwitch ? (
                  <Shortcut to={sideSwitch.to} icon={sideSwitch.icon} label={sideSwitch.label} detail="Requests, schedule and earnings" tone="amber" />
                ) : !hasSide(user, 'provider') && (
                  <Shortcut to="/resident/become-provider" icon="bi-shop" label="Offer your services" detail="Get booked by residents near you" tone="amber" />
                )}
              </ul>
            </aside>
          </div>

          {bookAgain.length > 0 && (
            <section className="rx-section" aria-labelledby="rh-again-title">
              <div className="rx-section-head">
                <div>
                  <h2 id="rh-again-title">Book again</h2>
                  <p>Providers you had a finished job with</p>
                </div>
              </div>
              <ul className="rh-again">
                {bookAgain.map((provider) => (
                  <li key={provider.id}>
                    <Link to={`/resident/provider/${provider.id}`} className="rx-card rh-again-card">
                      <ProviderAvatar provider={provider} className="rh-again-avatar" style={{ fontSize: '1rem' }} />
                      <span className="rh-again-text">
                        <span className="rh-again-name">{provider.businessName}</span>
                        <span className="rh-again-meta">
                          <i className="bi bi-star-fill" aria-hidden="true"></i>{formatRating(provider.averageRating)}
                          <span aria-hidden="true"> · </span>
                          {provider.lastService}, {formatBookingDate(provider.lastDate, { month: 'short', day: 'numeric' })}
                        </span>
                      </span>
                      <span className="rh-again-cta">Book again</span>
                    </Link>
                  </li>
                ))}
              </ul>
            </section>
          )}

          {categories.length > 0 && (
            <section className="rx-section" aria-labelledby="rh-cat-title">
              <div className="rx-section-head">
                <h2 id="rh-cat-title">Browse by category</h2>
                <Link to="/resident/find-services" className="rx-link">All services <i className="bi bi-arrow-right" aria-hidden="true"></i></Link>
              </div>
              <ul className="rh-categories">
                {categories.map((cat) => (
                  <li key={cat.id}>
                    <Link to={`/resident/find-services?category=${cat.slug}`} className="rx-card rh-category">
                      <span className="rh-category-icon" style={{ color: cat.color, background: `${cat.color}14` }}>
                        <i className={`bi ${cat.icon}`} aria-hidden="true"></i>
                      </span>
                      <span className="rh-category-text">
                        <span className="rh-category-name">{cat.name}</span>
                        <span className="rh-category-desc">{cat.description}</span>
                      </span>
                      <i className="bi bi-chevron-right rh-chevron" aria-hidden="true"></i>
                    </Link>
                  </li>
                ))}
              </ul>
            </section>
          )}

          <section className="rx-section" aria-labelledby="rh-top-title">
            <div className="rx-section-head">
              <div>
                <h2 id="rh-top-title">Top-rated providers</h2>
                <p>Approved by LingkodHub after an ID check</p>
              </div>
              <Link to="/resident/find-services" className="rx-link">See all <i className="bi bi-arrow-right" aria-hidden="true"></i></Link>
            </div>
            {!providersLoading && topProviders.length === 0 ? (
              <div className="rx-card rx-empty"><p>No providers are available yet. Check back soon.</p></div>
            ) : (
              <div className="rh-providers">
                {topProviders.map((provider) => <ProviderCard key={provider.id} provider={provider} />)}
              </div>
            )}
          </section>

          <ul className="rh-trust" aria-label="How LingkodHub checks providers">
            <li><i className="bi bi-person-vcard" aria-hidden="true"></i>Every provider's government ID is checked by an admin</li>
            <li><i className="bi bi-camera" aria-hidden="true"></i>Their selfie is matched to the ID before approval</li>
            <li><i className="bi bi-star" aria-hidden="true"></i>Only residents with a finished job can leave a review</li>
          </ul>
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default ResidentHome;
