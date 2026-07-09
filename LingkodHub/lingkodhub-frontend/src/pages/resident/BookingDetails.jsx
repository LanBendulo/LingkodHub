import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import MarketplaceLayout from '../../layouts/MarketplaceLayout';
import './BookingDetails.css';

const BookingDetails = () => {
  const navigate = useNavigate();
  const { bookingId } = useParams();
  const [showCancelModal, setShowCancelModal] = useState(false);

  // Mock booking data - Enhanced with pricing transparency
  const booking = {
    id: bookingId || 'BK-2026-001',
    provider: {
      name: "Juan's Plumbing Services",
      owner: "Juan Dela Cruz",
      avatar: "https://ui-avatars.com/api/?name=Juan+Dela+Cruz&background=2563eb&color=fff",
      verified: true,
      rating: 4.9,
      reviews: 127,
      completedJobs: 145,
      responseTime: '~15 min',
      phone: "+63 912 345 6789",
      email: "juan@plumbing.com",
    },
    service: {
      name: "Leak Repair",
      category: "Plumbing",
      icon: "bi-droplet-fill",
      description: "Professional leak detection and repair service for kitchen and bathroom fixtures. Includes inspection, diagnosis, and repair of water leaks.",
    },
    date: "2026-07-05",
    time: "10:00 AM",
    status: "confirmed",
    pricing: {
      providerPrice: 370,
      averagePrice: 450,
      minimumPrice: 300,
      maximumPrice: 650,
    },
    estimatedDuration: "45–60 mins",
    address: {
      houseNo: "123",
      street: "JP Laurel Avenue",
      barangay: "Poblacion District",
      city: "Davao City",
      postalCode: "8000",
    },
    problemDescription: "My kitchen sink has been leaking since yesterday. Water is dripping from under the sink basin. The leak seems to be coming from the pipe connection. I've tried tightening it but it didn't help.",
    images: [
      "https://via.placeholder.com/400x300/2563eb/ffffff?text=Leak+Photo+1",
      "https://via.placeholder.com/400x300/3b82f6/ffffff?text=Leak+Photo+2",
    ],
    createdAt: "2026-07-01T14:30:00",
    confirmedAt: "2026-07-01T15:45:00",
    bookingDate: "2026-07-01",
    timeline: [
      { status: 'submitted', label: 'Booking Submitted', timestamp: '2026-07-01T14:30:00', completed: true },
      { status: 'confirmed', label: 'Provider Confirmed', timestamp: '2026-07-01T15:45:00', completed: true },
      { status: 'scheduled', label: 'Scheduled for Service', timestamp: null, completed: false },
      { status: 'in-progress', label: 'Service in Progress', timestamp: null, completed: false },
      { status: 'completed', label: 'Service Completed', timestamp: null, completed: false },
    ],
  };

  const getStatusBadge = (status) => {
    const badges = {
      pending: { label: 'Pending Approval', color: '#fbbf24', bg: 'rgba(251, 191, 36, 0.1)', icon: 'bi-clock-history' },
      confirmed: { label: 'Confirmed', color: '#2563eb', bg: 'rgba(37, 99, 235, 0.1)', icon: 'bi-check-circle-fill' },
      scheduled: { label: 'Scheduled', color: '#8b5cf6', bg: 'rgba(139, 92, 246, 0.1)', icon: 'bi-calendar-check' },
      'in-progress': { label: 'In Progress', color: '#f59e0b', bg: 'rgba(245, 158, 11, 0.1)', icon: 'bi-arrow-repeat' },
      completed: { label: 'Completed', color: '#10b981', bg: 'rgba(16, 185, 129, 0.1)', icon: 'bi-check-all' },
      cancelled: { label: 'Cancelled', color: '#dc2626', bg: 'rgba(220, 38, 38, 0.1)', icon: 'bi-x-circle-fill' },
    };
    return badges[status] || badges.pending;
  };

  const formatDateTime = (dateString) => {
    const date = new Date(dateString);
    return date.toLocaleString('en-US', { 
      month: 'long', 
      day: 'numeric', 
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      hour12: true
    });
  };

  const formatDate = (dateString) => {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', { 
      month: 'long', 
      day: 'numeric', 
      year: 'numeric'
    });
  };

  const statusBadge = getStatusBadge(booking.status);

  const handleCancelBooking = () => {
    setShowCancelModal(true);
  };

  const confirmCancelBooking = () => {
    // Mock cancel action
    setShowCancelModal(false);
    alert('Booking cancelled successfully');
    navigate('/resident/bookings');
  };

  return (
    <MarketplaceLayout showSearch={false}>
      <div className="booking-details-page">
        <div className="marketplace-container">
          {/* Breadcrumb */}
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <i className="bi bi-chevron-right"></i>
            <span className="breadcrumb-link" onClick={() => navigate('/resident/bookings')}>My Bookings</span>
            <i className="bi bi-chevron-right"></i>
            <span>{booking.id}</span>
          </div>

          {/* Page Header */}
          <div className="booking-details-header">
            <button 
              className="btn-back-header"
              onClick={() => navigate('/resident/bookings')}
            >
              <i className="bi bi-arrow-left"></i>
            </button>
            <div className="header-info">
              <h1 className="page-title">Booking #{booking.id}</h1>
              <div className="booking-meta">
                <span className="booking-status-badge" style={{ color: statusBadge.color, background: statusBadge.bg }}>
                  <i className={statusBadge.icon}></i>
                  {statusBadge.label}
                </span>
                <span className="booking-date">
                  <i className="bi bi-calendar3"></i>
                  Booked on {formatDate(booking.bookingDate)}
                </span>
              </div>
            </div>
          </div>

          {/* Main Grid Layout */}
          <div className="booking-details-grid">
            {/* Left Column - Main Content */}
            <div className="details-main-column">
              
              {/* Provider Card - Marketplace Style */}
              <div className="section-card provider-card-marketplace">
                <div className="provider-card-content">
                  <div className="provider-info-section">
                    <img 
                      src={booking.provider.avatar} 
                      alt={booking.provider.name}
                      className="provider-avatar-booking"
                    />
                    <div className="provider-info-details">
                      <div className="provider-name-row">
                        <h3 className="provider-name-title">{booking.provider.name}</h3>
                        {booking.provider.verified && (
                          <span className="verified-badge-inline">
                            <i className="bi bi-patch-check-fill"></i>
                            Verified
                          </span>
                        )}
                      </div>
                      <div className="provider-subtitle">by {booking.provider.owner}</div>
                      <div className="provider-stats-inline">
                        <span className="stat-badge">
                          <i className="bi bi-star-fill"></i>
                          {booking.provider.rating} ({booking.provider.reviews})
                        </span>
                        <span className="stat-separator">•</span>
                        <span className="stat-badge">
                          <i className="bi bi-check-circle"></i>
                          {booking.provider.completedJobs} completed
                        </span>
                        <span className="stat-separator">•</span>
                        <span className="stat-badge">
                          <i className="bi bi-clock"></i>
                          {booking.provider.responseTime}
                        </span>
                      </div>
                    </div>
                  </div>
                  
                  <div className="provider-actions-row">
                    <button 
                      className="btn-provider-action btn-outline"
                      onClick={() => navigate(`/resident/provider/${booking.provider.id || 1}`)}
                    >
                      <i className="bi bi-person"></i>
                      View Profile
                    </button>
                    <button className="btn-provider-action btn-primary">
                      <i className="bi bi-chat-dots"></i>
                      Message Provider
                    </button>
                  </div>
                </div>
              </div>

              {/* Service Details Card */}
              <div className="section-card">
                <h3 className="section-title">
                  <i className="bi bi-tools"></i>
                  Service Details
                </h3>
                
                <div className="service-info-display">
                  <div className="service-header-info">
                    <div className="service-icon-display">
                      <i className={booking.service.icon}></i>
                    </div>
                    <div>
                      <div className="service-category-label">{booking.service.category}</div>
                      <h4 className="service-name-display">{booking.service.name}</h4>
                      <p className="service-description-text">{booking.service.description}</p>
                    </div>
                  </div>

                  <div className="service-details-grid">
                    <div className="detail-item">
                      <i className="bi bi-calendar-event"></i>
                      <div>
                        <div className="detail-label">Scheduled Date</div>
                        <div className="detail-value">{formatDate(booking.date)}</div>
                      </div>
                    </div>
                    <div className="detail-item">
                      <i className="bi bi-clock"></i>
                      <div>
                        <div className="detail-label">Scheduled Time</div>
                        <div className="detail-value">{booking.time}</div>
                      </div>
                    </div>
                    <div className="detail-item">
                      <i className="bi bi-hourglass-split"></i>
                      <div>
                        <div className="detail-label">Estimated Duration</div>
                        <div className="detail-value">{booking.estimatedDuration}</div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              {/* Booking Information */}
              <div className="section-card">
                <h3 className="section-title">
                  <i className="bi bi-info-circle"></i>
                  Booking Information
                </h3>
                
                <div className="info-section">
                  <div className="info-row">
                    <span className="info-label">
                      <i className="bi bi-geo-alt"></i>
                      Service Location
                    </span>
                    <span className="info-content">
                      {booking.address.houseNo} {booking.address.street}, {booking.address.barangay}<br />
                      {booking.address.city} {booking.address.postalCode}
                    </span>
                  </div>
                </div>
              </div>

              {/* Problem Description */}
              <div className="section-card">
                <h3 className="section-title">
                  <i className="bi bi-chat-left-text"></i>
                  Problem Description
                </h3>
                <p className="description-text">{booking.problemDescription}</p>
              </div>

              {/* Uploaded Photos */}
              {booking.images && booking.images.length > 0 && (
                <div className="section-card">
                  <h3 className="section-title">
                    <i className="bi bi-images"></i>
                    Uploaded Photos ({booking.images.length})
                  </h3>
                  <div className="images-grid">
                    {booking.images.map((image, index) => (
                      <div key={index} className="image-thumbnail">
                        <img src={image} alt={`Problem photo ${index + 1}`} />
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {/* Pricing Summary - Marketplace Style */}
              <div className="section-card pricing-summary-section">
                <h3 className="section-title">
                  <i className="bi bi-tag-fill"></i>
                  Pricing Summary
                </h3>
                
                <div className="pricing-display">
                  <div className="pricing-comparison-row">
                    <div className="pricing-item">
                      <span className="pricing-item-label">Provider Price</span>
                      <span className="pricing-item-value provider-price">₱{booking.pricing.providerPrice}</span>
                    </div>
                    <div className="pricing-item">
                      <span className="pricing-item-label">Platform Average</span>
                      <span className="pricing-item-value average-price">₱{booking.pricing.averagePrice}</span>
                    </div>
                  </div>
                  
                  <div className="pricing-info-row">
                    <span className="pricing-info-label">Typical Price Range</span>
                    <span className="pricing-info-value">₱{booking.pricing.minimumPrice}–₱{booking.pricing.maximumPrice}</span>
                  </div>
                  
                  <div className="pricing-total-row">
                    <span className="total-label">Total Amount</span>
                    <span className="total-value">₱{booking.pricing.providerPrice}</span>
                  </div>
                  
                  {booking.pricing.providerPrice > booking.pricing.averagePrice && (
                    <div className="pricing-info-notice">
                      <i className="bi bi-info-circle"></i>
                      <span>This price is above the average market price for this service in Davao City.</span>
                    </div>
                  )}
                  
                  <div className="pricing-disclaimer">
                    <i className="bi bi-info-circle"></i>
                    <span>Final price may vary based on actual work required</span>
                  </div>
                </div>
              </div>
            </div>

            {/* Right Column - Sidebar */}
            <div className="details-sidebar-column">
              
              {/* Booking Timeline */}
              <div className="section-card timeline-section">
                <h3 className="section-title">
                  <i className="bi bi-clock-history"></i>
                  Booking Timeline
                </h3>
                
                <div className="timeline-vertical">
                  {booking.timeline.map((item, index) => (
                    <div key={index} className={`timeline-item ${item.completed ? 'completed' : 'pending'}`}>
                      <div className="timeline-marker">
                        <div className="timeline-icon">
                          {item.completed && <i className="bi bi-check"></i>}
                        </div>
                        {index < booking.timeline.length - 1 && <div className="timeline-connector"></div>}
                      </div>
                      <div className="timeline-details">
                        <div className="timeline-label">{item.label}</div>
                        {item.timestamp && (
                          <div className="timeline-time">{formatDateTime(item.timestamp)}</div>
                        )}
                      </div>
                    </div>
                  ))}
                </div>
              </div>

              {/* Booking Actions */}
              <div className="section-card actions-section">
                <h3 className="section-title">
                  <i className="bi bi-lightning-fill"></i>
                  Quick Actions
                </h3>
                
                <div className="actions-list">
                  {booking.status === 'pending' && (
                    <button className="action-button btn-cancel-outline" onClick={handleCancelBooking}>
                      <i className="bi bi-x-circle"></i>
                      Cancel Booking
                    </button>
                  )}
                  
                  {booking.status === 'confirmed' && (
                    <>
                      <button className="action-button btn-calendar">
                        <i className="bi bi-calendar-plus"></i>
                        Add to Calendar
                      </button>
                      <button className="action-button btn-cancel-outline" onClick={handleCancelBooking}>
                        <i className="bi bi-x-circle"></i>
                        Cancel Booking
                      </button>
                    </>
                  )}
                  
                  {booking.status === 'scheduled' && (
                    <>
                      <button className="action-button btn-primary">
                        <i className="bi bi-geo-alt-fill"></i>
                        View Directions
                      </button>
                      <button className="action-button btn-contact">
                        <i className="bi bi-chat-dots-fill"></i>
                        Message Provider
                      </button>
                    </>
                  )}
                  
                  {booking.status === 'in-progress' && (
                    <button className="action-button btn-contact">
                      <i className="bi bi-chat-dots-fill"></i>
                      Message Provider
                    </button>
                  )}
                  
                  {booking.status === 'completed' && (
                    <>
                      <button className="action-button btn-review">
                        <i className="bi bi-star-fill"></i>
                        Leave Review
                      </button>
                      <button className="action-button btn-rebook">
                        <i className="bi bi-arrow-repeat"></i>
                        Book Again
                      </button>
                    </>
                  )}
                </div>
              </div>

              {/* Help Card */}
              <div className="section-card help-card">
                <div className="help-content">
                  <i className="bi bi-question-circle-fill"></i>
                  <div>
                    <h4>Need Help?</h4>
                    <p>Contact our support team if you have any questions about your booking.</p>
                    <button className="btn-help">
                      <i className="bi bi-headset"></i>
                      Get Support
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Cancel Modal */}
      {showCancelModal && (
        <div className="modal-overlay-marketplace" onClick={() => setShowCancelModal(false)}>
          <div className="modal-content-marketplace" onClick={(e) => e.stopPropagation()}>
            <div className="modal-header-marketplace">
              <h3>Cancel Booking</h3>
              <button className="modal-close-btn" onClick={() => setShowCancelModal(false)}>
                <i className="bi bi-x"></i>
              </button>
            </div>
            <div className="modal-body-marketplace">
              <p>Are you sure you want to cancel this booking?</p>
              <div className="modal-warning-box">
                <i className="bi bi-exclamation-triangle-fill"></i>
                <span>This action cannot be undone. The provider will be notified.</span>
              </div>
            </div>
            <div className="modal-footer-marketplace">
              <button className="btn-modal-secondary" onClick={() => setShowCancelModal(false)}>
                Keep Booking
              </button>
              <button className="btn-modal-danger" onClick={confirmCancelBooking}>
                <i className="bi bi-x-circle"></i>
                Cancel Booking
              </button>
            </div>
          </div>
        </div>
      )}
    </MarketplaceLayout>
  );
};

export default BookingDetails;
