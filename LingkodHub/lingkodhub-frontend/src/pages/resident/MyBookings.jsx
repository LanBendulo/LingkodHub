import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import MarketplaceLayout from '../../layouts/MarketplaceLayout';
import './MyBookings.css';

const MyBookings = () => {
  const navigate = useNavigate();
  const [activeTab, setActiveTab] = useState('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [sortBy, setSortBy] = useState('newest');

  // Mock booking data
  const mockBookings = [
    {
      id: 'BK-2026-001',
      provider: {
        name: "Juan's Plumbing Services",
        owner: "Juan Dela Cruz",
        avatar: "https://ui-avatars.com/api/?name=Juan+Dela+Cruz&background=2563eb&color=fff",
        verified: true,
        rating: 4.9,
      },
      service: {
        name: "Leak Repair",
        category: "Plumbing",
        icon: "bi-droplet-fill",
      },
      date: "2026-07-05",
      time: "10:00 AM",
      status: "pending",
      price: 370,
      address: "123 JP Laurel Ave, Poblacion, Davao City",
      createdAt: "2026-07-01",
    },
    {
      id: 'BK-2026-002',
      provider: {
        name: "PowerFix Electrical",
        owner: "Maria Santos",
        avatar: "https://ui-avatars.com/api/?name=Maria+Santos&background=2563eb&color=fff",
        verified: true,
        rating: 4.8,
      },
      service: {
        name: "Outlet Installation",
        category: "Electrical",
        icon: "bi-lightning-charge-fill",
      },
      date: "2026-07-03",
      time: "02:00 PM",
      status: "confirmed",
      price: 450,
      address: "456 Roxas Ave, Buhangin, Davao City",
      createdAt: "2026-06-28",
    },
    {
      id: 'BK-2026-003',
      provider: {
        name: "SparkClean Services",
        owner: "Pedro Cruz",
        avatar: "https://ui-avatars.com/api/?name=Pedro+Cruz&background=2563eb&color=fff",
        verified: true,
        rating: 4.7,
      },
      service: {
        name: "Deep House Cleaning",
        category: "House Cleaning",
        icon: "bi-house-fill",
      },
      date: "2026-07-02",
      time: "09:00 AM",
      status: "in-progress",
      price: 800,
      address: "789 Quimpo Blvd, Talomo, Davao City",
      createdAt: "2026-06-25",
    },
    {
      id: 'BK-2026-004',
      provider: {
        name: "CoolAir Technicians",
        owner: "Ana Reyes",
        avatar: "https://ui-avatars.com/api/?name=Ana+Reyes&background=2563eb&color=fff",
        verified: true,
        rating: 4.9,
      },
      service: {
        name: "AC Maintenance",
        category: "AC Cleaning",
        icon: "bi-fan",
      },
      date: "2026-06-28",
      time: "11:00 AM",
      status: "completed",
      price: 600,
      address: "321 Bolton St, Agdao, Davao City",
      createdAt: "2026-06-20",
      completedAt: "2026-06-28",
    },
    {
      id: 'BK-2026-005',
      provider: {
        name: "QuickFix Plumbing",
        owner: "Carlos Mendoza",
        avatar: "https://ui-avatars.com/api/?name=Carlos+Mendoza&background=2563eb&color=fff",
        verified: false,
        rating: 4.5,
      },
      service: {
        name: "Drain Unclogging",
        category: "Plumbing",
        icon: "bi-droplet-fill",
      },
      date: "2026-06-25",
      time: "03:00 PM",
      status: "cancelled",
      price: 300,
      address: "654 Pichon St, Poblacion, Davao City",
      createdAt: "2026-06-22",
      cancelledAt: "2026-06-24",
      cancelReason: "Provider unavailable",
    },
  ];

  const tabs = [
    { id: 'all', label: 'All', icon: 'bi-list-ul' },
    { id: 'confirmed', label: 'Upcoming', icon: 'bi-calendar-check' },
    { id: 'pending', label: 'Pending', icon: 'bi-clock-history' },
    { id: 'in-progress', label: 'In Progress', icon: 'bi-arrow-repeat' },
    { id: 'completed', label: 'Completed', icon: 'bi-check-all' },
    { id: 'cancelled', label: 'Cancelled', icon: 'bi-x-circle' },
  ];

  const getStatusBadge = (status) => {
    const badges = {
      pending: { label: 'Pending', color: '#fbbf24', bg: '#fef3c7', icon: 'bi-clock-history' },
      confirmed: { label: 'Confirmed', color: '#2563eb', bg: '#dbeafe', icon: 'bi-check-circle-fill' },
      'in-progress': { label: 'In Progress', color: '#f97316', bg: '#ffedd5', icon: 'bi-arrow-repeat' },
      completed: { label: 'Completed', color: '#10b981', bg: '#d1fae5', icon: 'bi-check-all' },
      cancelled: { label: 'Cancelled', color: '#dc2626', bg: '#fee2e2', icon: 'bi-x-circle-fill' },
    };
    return badges[status] || badges.pending;
  };

  // Filter and search
  let filteredBookings = activeTab === 'all' 
    ? mockBookings 
    : mockBookings.filter(booking => booking.status === activeTab);

  // Apply search
  if (searchQuery.trim()) {
    filteredBookings = filteredBookings.filter(booking =>
      booking.provider.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
      booking.service.name.toLowerCase().includes(searchQuery.toLowerCase())
    );
  }

  // Apply sorting
  filteredBookings = [...filteredBookings].sort((a, b) => {
    if (sortBy === 'newest') {
      return new Date(b.createdAt) - new Date(a.createdAt);
    } else if (sortBy === 'oldest') {
      return new Date(a.createdAt) - new Date(b.createdAt);
    } else if (sortBy === 'price-high') {
      return b.price - a.price;
    } else if (sortBy === 'price-low') {
      return a.price - b.price;
    }
    return 0;
  });

  const getBookingCount = (tabId) => {
    if (tabId === 'all') return mockBookings.length;
    return mockBookings.filter(booking => booking.status === tabId).length;
  };

  const formatDate = (dateString) => {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  };

  const handleViewDetails = (bookingId) => {
    navigate(`/resident/bookings/${bookingId}`);
  };

  return (
    <MarketplaceLayout showSearch={false}>
      <div className="my-bookings-page">
        <div className="marketplace-container">
          {/* Compact Page Header */}
          <div className="page-header-compact">
            <div>
              <h1>My Bookings</h1>
              <p>Manage your scheduled and completed home services.</p>
            </div>
          </div>

          {/* Summary Chips */}
          <div className="summary-chips">
            <div className="summary-chip confirmed" onClick={() => setActiveTab('confirmed')}>
              <span className="chip-label">Upcoming</span>
              <span className="chip-value">{getBookingCount('confirmed')}</span>
            </div>
            <div className="summary-chip completed" onClick={() => setActiveTab('completed')}>
              <span className="chip-label">Completed</span>
              <span className="chip-value">{getBookingCount('completed')}</span>
            </div>
            <div className="summary-chip pending" onClick={() => setActiveTab('pending')}>
              <span className="chip-label">Pending</span>
              <span className="chip-value">{getBookingCount('pending')}</span>
            </div>
            <div className="summary-chip cancelled" onClick={() => setActiveTab('cancelled')}>
              <span className="chip-label">Cancelled</span>
              <span className="chip-value">{getBookingCount('cancelled')}</span>
            </div>
          </div>

          {/* Status Tabs */}
          <div className="status-tabs">
            {tabs.map(tab => (
              <button
                key={tab.id}
                className={`status-tab ${activeTab === tab.id ? 'active' : ''}`}
                onClick={() => setActiveTab(tab.id)}
              >
                {tab.label}
              </button>
            ))}
          </div>

          {/* Search and Filter Row */}
          <div className="search-filter-row">
            <div className="search-box-bookings">
              <i className="bi bi-search"></i>
              <input
                type="text"
                placeholder="Search bookings..."
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
              />
            </div>
            <select 
              className="sort-dropdown"
              value={sortBy}
              onChange={(e) => setSortBy(e.target.value)}
            >
              <option value="newest">Newest</option>
              <option value="oldest">Oldest</option>
              <option value="price-high">Price: High to Low</option>
              <option value="price-low">Price: Low to High</option>
            </select>
          </div>

          {/* Bookings List */}
          <div className="bookings-container">
            {filteredBookings.length === 0 ? (
              <div className="empty-state-modern">
                <div className="empty-illustration">
                  <i className="bi bi-calendar-x"></i>
                </div>
                <h3>No bookings yet</h3>
                <p>Book your first service to get started.</p>
                <button className="btn-explore" onClick={() => navigate('/resident/find-services')}>
                  <i className="bi bi-search"></i>
                  Explore Services
                </button>
              </div>
            ) : (
              filteredBookings.map(booking => {
                const statusBadge = getStatusBadge(booking.status);
                return (
                  <div key={booking.id} className="booking-card-modern">
                    {/* Card Header with Provider Info */}
                    <div className="booking-header">
                      <div className="provider-section">
                        <img 
                          src={booking.provider.avatar} 
                          alt={booking.provider.name}
                          className="provider-avatar-modern"
                        />
                        <div className="provider-details">
                          <div className="provider-name-row">
                            <h3>{booking.provider.owner}</h3>
                            {booking.provider.verified && (
                              <i className="bi bi-patch-check-fill verified-icon"></i>
                            )}
                          </div>
                          <div className="provider-rating-row">
                            <i className="bi bi-star-fill"></i>
                            <span>{booking.provider.rating}</span>
                          </div>
                        </div>
                      </div>
                      <div 
                        className="status-badge-modern" 
                        style={{ color: statusBadge.color, background: statusBadge.bg }}
                      >
                        <i className={statusBadge.icon}></i>
                        {statusBadge.label}
                      </div>
                    </div>

                    {/* Card Body with Booking Details */}
                    <div className="booking-body">
                      <div className="booking-info-grid">
                        <div className="info-item">
                          <div className="info-label">
                            <i className="bi bi-briefcase"></i>
                            Service
                          </div>
                          <div className="info-value">{booking.service.name}</div>
                        </div>

                        <div className="info-item">
                          <div className="info-label">
                            <i className="bi bi-calendar3"></i>
                            Date
                          </div>
                          <div className="info-value">{formatDate(booking.date)}</div>
                        </div>

                        <div className="info-item">
                          <div className="info-label">
                            <i className="bi bi-clock"></i>
                            Time
                          </div>
                          <div className="info-value">{booking.time}</div>
                        </div>

                        <div className="info-item">
                          <div className="info-label">
                            <i className="bi bi-geo-alt"></i>
                            Location
                          </div>
                          <div className="info-value">{booking.address.split(',')[0]}</div>
                        </div>
                      </div>

                      <div className="booking-price-row">
                        <span className="price-label">Price</span>
                        <span className="price-value">₱{booking.price}</span>
                      </div>

                      {booking.status === 'cancelled' && booking.cancelReason && (
                        <div className="cancel-info">
                          <i className="bi bi-info-circle"></i>
                          <span>Cancelled: {booking.cancelReason}</span>
                        </div>
                      )}
                    </div>

                    {/* Card Footer with Actions */}
                    <div className="booking-footer">
                      <button 
                        className="btn-action primary"
                        onClick={() => handleViewDetails(booking.id)}
                      >
                        View Details
                      </button>
                      {booking.status === 'confirmed' && (
                        <>
                          <button className="btn-action secondary">
                            <i className="bi bi-chat-dots"></i>
                            Message Provider
                          </button>
                          <button className="btn-action danger">
                            Cancel Booking
                          </button>
                        </>
                      )}
                      {booking.status === 'pending' && (
                        <button className="btn-action danger">
                          Cancel Request
                        </button>
                      )}
                    </div>
                  </div>
                );
              })
            )}
          </div>
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default MyBookings;
