import { Link, useNavigate } from 'react-router-dom';
import { useState } from 'react';
import MarketplaceLayout from '../../layouts/MarketplaceLayout';
import ProviderCard from '../../components/marketplace/ProviderCard';
import { useServiceCategories } from '../../hooks/useServiceCategories';
import { useProviderSearch } from '../../hooks/useProviderSearch';
import ProviderAvatar from '../../components/marketplace/ProviderAvatar';
import ResidentTodoList from '../../components/bookings/ResidentTodoList';
import { useResidentOverview } from '../../hooks/useResidentOverview';
import { formatBookingDate, formatBookingTime, statusMeta } from '../../utils/bookings';
import { useAuth } from '../../context/AuthContext';
import './ResidentHome.css';

const ResidentHome = () => {
  const { user } = useAuth();
  const navigate = useNavigate();
  const [searchQuery, setSearchQuery] = useState('');
  const { categories, loading: categoriesLoading, error: categoriesError } = useServiceCategories();
  
  const overview = useResidentOverview();
  const next = overview?.next ?? null;
  const nextBadge = statusMeta(next?.status);
  
  const getGreeting = () => {
    const hour = new Date().getHours();
    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';
    return 'Good evening';
  };

  const { providers: recommendedProviders, loading: recommendedLoading } = useProviderSearch({ sort: 'rating', per_page: 4 });
  const { providers: popularProviders } = useProviderSearch({ sort: 'reviews', per_page: 4 });

  const popularSearches = ['Plumbing', 'Electrical', 'House Cleaning', 'Air Conditioner Cleaning'];

  const handleSearch = (e) => {
    e.preventDefault();
    if (searchQuery.trim()) {
      navigate(`/resident/find-services?q=${encodeURIComponent(searchQuery)}`);
    }
  };

  return (
    <MarketplaceLayout showSearch={false}>
      <div className="resident-home">
        {/* Modern Hero Section */}
        <section className="modern-hero">
          <div className="marketplace-container">
            <div className="hero-grid">
              {/* Left Side - Content */}
              <div className="hero-content">
                <div className="hero-greeting">
                  {getGreeting()}, {user?.firstName || user?.name?.split(' ')[0]} 👋
                </div>
                <h1 className="hero-title">Need help around your home?</h1>
                <p className="hero-subtitle">Find trusted service providers in Davao City.</p>

                {/* Large Search Bar */}
                <form onSubmit={handleSearch} className="hero-search-bar">
                  <div className="search-input-wrapper">
                    <i className="bi bi-search"></i>
                    <input
                      type="text"
                      placeholder="Search plumbers, electricians, cleaners..."
                      value={searchQuery}
                      onChange={(e) => setSearchQuery(e.target.value)}
                    />
                  </div>
                  <button type="submit" className="search-btn-primary">
                    Explore Services
                  </button>
                </form>

                {/* Popular Searches */}
                <div className="popular-searches">
                  <span className="popular-label">Popular:</span>
                  {popularSearches.map((search, index) => (
                    <button
                      key={index}
                      onClick={() => {
                        setSearchQuery(search);
                        navigate(`/resident/find-services?q=${encodeURIComponent(search)}`);
                      }}
                      className="popular-search-tag"
                    >
                      {search}
                    </button>
                  ))}
                </div>
              </div>

              {/* Right Side - Illustration */}
              <div className="hero-illustration">
                <div className="illustration-wrapper">
                  <div className="service-worker worker-1">
                    <div className="worker-avatar blue">
                      <i className="bi bi-wrench"></i>
                    </div>
                  </div>
                  <div className="service-worker worker-2">
                    <div className="worker-avatar green">
                      <i className="bi bi-droplet-fill"></i>
                    </div>
                  </div>
                  <div className="service-worker worker-3">
                    <div className="worker-avatar yellow">
                      <i className="bi bi-lightning-charge-fill"></i>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <div className="marketplace-container">
          {/* Service Categories - Premium Cards */}
          <section className="home-section">
            <div className="section-header-centered">
              <h2 className="section-title-main">What service do you need?</h2>
              <Link to="/resident/find-services" className="section-link-main">
                View all services <i className="bi bi-arrow-right"></i>
              </Link>
            </div>
            {categoriesLoading && (
              <div className="text-center text-muted py-4">
                <span className="spinner-border spinner-border-sm me-2"></span>
                Loading services...
              </div>
            )}
            {categoriesError && (
              <div className="alert alert-warning" role="alert">
                <i className="bi bi-exclamation-triangle me-2"></i>
                {categoriesError}
              </div>
            )}
            <div className="service-cards-grid">
              {categories.map((category) => (
                <Link
                  key={category.id}
                  to={`/resident/find-services?category=${category.slug}`}
                  className="premium-service-card"
                >
                  <div className="service-card-icon" style={{ background: `${category.color}15` }}>
                    <i className={category.icon} style={{ color: category.color }}></i>
                  </div>
                  <div className="service-card-content">
                    <h3 className="service-card-title">{category.name}</h3>
                    <p className="service-card-description">{category.description}</p>
                  </div>
                  <div className="service-card-arrow">
                    <i className="bi bi-arrow-right"></i>
                  </div>
                </Link>
              ))}
            </div>
          </section>

          {/* Recommended Providers */}
          <section className="home-section">
            <div className="section-header-split">
              <div>
                <h2 className="section-title-main">Recommended for you</h2>
                <p className="section-subtitle-gray">Top-rated providers approved by LingkodHub</p>
              </div>
              <Link to="/resident/providers" className="section-link-main">
                View all providers <i className="bi bi-arrow-right"></i>
              </Link>
            </div>
            {!recommendedLoading && recommendedProviders.length === 0 ? (
              <p className="section-subtitle-gray">No providers are available yet. Check back soon.</p>
            ) : (
              <div className="providers-grid-4">
                {recommendedProviders.map((provider) => (
                  <ProviderCard key={provider.id} provider={provider} />
                ))}
              </div>
            )}
          </section>

          {/* Bookings waiting on the resident, then the next booking */}
          <section className="home-section">
            <h2 className="section-title-main">{next?.status === 'in-progress' ? 'Happening now' : next?.status === 'pending' ? 'Your next request' : 'Upcoming booking'}</h2>
            <ResidentTodoList items={overview?.needsAction} />
            {next ? (
              <div className="featured-booking-card">
                <div className="booking-card-main">
                  <div className="booking-card-header">
                    <ProviderAvatar provider={next.provider} className="booking-provider-avatar" />
                    <div className="booking-provider-info">
                      <div className="provider-name-verified">
                        <h3>{next.provider.businessName}</h3>
                        {next.provider.isVerified && (
                          <span className="verified-badge-small" title="Verified by LingkodHub">
                            <i className="bi bi-patch-check-fill"></i>
                          </span>
                        )}
                      </div>
                      <p className="booking-service-name">
                        <i className="bi bi-briefcase"></i>
                        {next.service.name}
                      </p>
                      <div className="booking-datetime">
                        <span className="datetime-item">
                          <i className="bi bi-calendar"></i>
                          {formatBookingDate(next.date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}
                        </span>
                        <span className="datetime-divider">•</span>
                        <span className="datetime-item">
                          <i className="bi bi-clock"></i>
                          {formatBookingTime(next.time)}
                        </span>
                      </div>
                    </div>
                    <div className="booking-status-badge">
                      <span className="status-tag" style={{ color: nextBadge.color, background: nextBadge.bg }}>{nextBadge.label}</span>
                    </div>
                  </div>
                  <div className="booking-card-actions">
                    <Link to={`/resident/bookings/${next.id}`} className="booking-btn primary">
                      View Booking
                    </Link>
                    <Link to={`/resident/bookings/${next.id}?chat=1`} className="booking-btn secondary">
                      <i className="bi bi-chat-dots"></i>
                      Message Provider
                    </Link>
                  </div>
                  {overview.activeCount > 1 && (
                    <Link to="/resident/bookings" className="section-link-main" style={{ marginTop: '0.75rem', display: 'inline-flex' }}>
                      {overview.activeCount - 1} more active booking{overview.activeCount - 1 === 1 ? '' : 's'} <i className="bi bi-arrow-right"></i>
                    </Link>
                  )}
                </div>
                <div className="booking-illustration">
                  <i className="bi bi-calendar-check"></i>
                </div>
              </div>
            ) : overview && (
              <div className="no-booking-state">
                <div className="no-booking-icon">
                  <i className="bi bi-calendar-x"></i>
                </div>
                <h3>No upcoming bookings</h3>
                <p>Book a service provider to get started</p>
                <Link to="/resident/find-services" className="btn-explore-services">
                  <i className="bi bi-search"></i>
                  Explore Services
                </Link>
              </div>
            )}
          </section>

          {/* Popular Near You */}
          <section className="home-section">
            <div className="section-header-split">
              <div>
                <h2 className="section-title-main">Most reviewed</h2>
              </div>
              <Link to="/resident/providers" className="section-link-main">
                View all providers <i className="bi bi-arrow-right"></i>
              </Link>
            </div>
            <div className="popular-providers-scroll">
              {popularProviders.map((provider) => (
                <ProviderCard key={provider.id} provider={provider} />
              ))}
            </div>
          </section>

          {/* Trust Section */}
          <section className="trust-section-premium">
            <h2 className="trust-section-title">Why choose LingkodHub</h2>
            <div className="trust-cards-grid">
              <div className="trust-card">
                <div className="trust-card-icon">
                  <i className="bi bi-patch-check-fill"></i>
                </div>
                <h3>Approved by an admin</h3>
                <p>Providers appear here only after a LingkodHub admin approves them</p>
              </div>
              <div className="trust-card">
                <div className="trust-card-icon">
                  <i className="bi bi-shield-check"></i>
                </div>
                <h3>ID checked by a person</h3>
                <p>An admin reviews each provider's government ID before approval</p>
              </div>
              <div className="trust-card">
                <div className="trust-card-icon">
                  <i className="bi bi-person-vcard"></i>
                </div>
                <h3>Selfie matched to ID</h3>
                <p>Providers send a selfie holding their ID, which the admin compares</p>
              </div>
              <div className="trust-card">
                <div className="trust-card-icon">
                  <i className="bi bi-star-fill"></i>
                </div>
                <h3>Reviews from real jobs</h3>
                <p>Only residents with a completed booking can leave a review</p>
              </div>
            </div>
          </section>
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default ResidentHome;
