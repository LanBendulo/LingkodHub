import { Link, useNavigate } from 'react-router-dom';
import { useState } from 'react';
import MarketplaceLayout from '../../layouts/MarketplaceLayout';
import ProviderCard from '../../components/marketplace/ProviderCard';
import { useServiceCategories } from '../../hooks/useServiceCategories';
import { mockBookings, mockProviders } from '../../data/mockData';
import { useAuth } from '../../context/AuthContext';
import './ResidentHome.css';

const ResidentHome = () => {
  const { user } = useAuth();
  const navigate = useNavigate();
  const [searchQuery, setSearchQuery] = useState('');
  const { categories, loading: categoriesLoading, error: categoriesError } = useServiceCategories();
  
  const upcomingBooking = mockBookings.find(b => b.status === 'confirmed');
  
  const getGreeting = () => {
    const hour = new Date().getHours();
    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';
    return 'Good evening';
  };

  // Transform providers for ProviderCard component
  const transformedProviders = mockProviders.map(provider => ({
    ...provider,
    completedJobs: provider.completedJobs || Math.floor(Math.random() * 300) + 50,
    reviewCount: provider.reviews,
    startingPrice: provider.hourlyRate,
    responseTime: provider.responseTime || '~15 min',
    availableToday: provider.availability === 'Available Now',
  }));

  const recommendedProviders = transformedProviders.slice(0, 4);
  const popularProviders = transformedProviders.slice(0, 4);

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
                  {getGreeting()}, {user?.name?.split(' ')[0] || 'John'} 👋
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
                <p className="section-subtitle-gray">Based on your location and preferences</p>
              </div>
              <Link to="/resident/providers" className="section-link-main">
                View all providers <i className="bi bi-arrow-right"></i>
              </Link>
            </div>
            <div className="providers-grid-4">
              {recommendedProviders.map((provider) => (
                <ProviderCard key={provider.id} provider={provider} />
              ))}
            </div>
          </section>

          {/* Upcoming Booking */}
          {upcomingBooking && (
            <section className="home-section">
              <h2 className="section-title-main">Upcoming booking</h2>
              <div className="featured-booking-card">
                <div className="booking-card-main">
                  <div className="booking-card-header">
                    <img 
                      src={upcomingBooking.provider.avatar} 
                      alt={upcomingBooking.provider.name}
                      className="booking-provider-avatar"
                    />
                    <div className="booking-provider-info">
                      <div className="provider-name-verified">
                        <h3>{upcomingBooking.provider.name}</h3>
                        {upcomingBooking.provider.verified && (
                          <span className="verified-badge-small">
                            <i className="bi bi-patch-check-fill"></i>
                          </span>
                        )}
                      </div>
                      <p className="booking-service-name">
                        <i className="bi bi-briefcase"></i>
                        {upcomingBooking.service}
                      </p>
                      <div className="booking-datetime">
                        <span className="datetime-item">
                          <i className="bi bi-calendar"></i>
                          {new Date(upcomingBooking.date).toLocaleDateString('en-US', { 
                            month: 'long', 
                            day: 'numeric', 
                            year: 'numeric' 
                          })}
                        </span>
                        <span className="datetime-divider">•</span>
                        <span className="datetime-item">
                          <i className="bi bi-clock"></i>
                          {upcomingBooking.time}
                        </span>
                      </div>
                    </div>
                    <div className="booking-status-badge">
                      <span className="status-tag confirmed">Confirmed</span>
                    </div>
                  </div>
                  <div className="booking-card-actions">
                    <Link to={`/resident/bookings/${upcomingBooking.id}`} className="booking-btn primary">
                      View Booking
                    </Link>
                    <button className="booking-btn secondary">
                      <i className="bi bi-chat-dots"></i>
                      Message Provider
                    </button>
                  </div>
                </div>
                <div className="booking-illustration">
                  <i className="bi bi-calendar-check"></i>
                </div>
              </div>
            </section>
          )}

          {!upcomingBooking && (
            <section className="home-section">
              <h2 className="section-title-main">Upcoming booking</h2>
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
            </section>
          )}

          {/* Popular Near You */}
          <section className="home-section">
            <div className="section-header-split">
              <div>
                <h2 className="section-title-main">Popular near you</h2>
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
                <h3>Verified Providers</h3>
                <p>All providers are verified and trusted</p>
              </div>
              <div className="trust-card">
                <div className="trust-card-icon">
                  <i className="bi bi-shield-check"></i>
                </div>
                <h3>Government ID Verified</h3>
                <p>Government ID and documents verified</p>
              </div>
              <div className="trust-card">
                <div className="trust-card-icon">
                  <i className="bi bi-people"></i>
                </div>
                <h3>Face Verified</h3>
                <p>Face verification for added security</p>
              </div>
              <div className="trust-card">
                <div className="trust-card-icon">
                  <i className="bi bi-star-fill"></i>
                </div>
                <h3>Community Reviews</h3>
                <p>Real reviews from satisfied customers</p>
              </div>
            </div>
          </section>
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default ResidentHome;
