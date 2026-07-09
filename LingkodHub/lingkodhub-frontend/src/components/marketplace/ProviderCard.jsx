import { Link, useNavigate } from 'react-router-dom';
import './ProviderCard.css';

const ProviderCard = ({ provider }) => {
  const navigate = useNavigate();

  const handleBookNow = (e) => {
    e.preventDefault();
    e.stopPropagation();
    
    // Navigate to book service page with provider data
    navigate('/resident/book-service', {
      state: {
        provider: {
          id: provider.id,
          name: provider.name,
          owner: provider.name,
          avatar: provider.avatar,
          verified: provider.verified,
          rating: provider.rating,
          reviews: provider.reviews || provider.reviewCount,
          completedJobs: provider.completedJobs,
        },
        service: null // Let user choose service on booking page
      }
    });
  };

  return (
    <div className="provider-card-marketplace">
      <div className="provider-card-wrapper">
        {/* Provider Image/Avatar - Clickable to profile */}
        <Link to={`/resident/provider/${provider.id}`} className="provider-card-image-link">
          <div className="provider-card-image">
            <img src={provider.avatar} alt={provider.name} />
            {provider.verified && (
              <div className="verified-badge">
                <i className="bi bi-patch-check-fill"></i>
              </div>
            )}
          </div>
        </Link>

        <div className="provider-card-content">
          {/* Provider Name - Clickable to profile */}
          <Link to={`/resident/provider/${provider.id}`} className="provider-name-link">
            <h3 className="provider-name">{provider.name}</h3>
          </Link>

          {/* Rating & Reviews */}
          <div className="provider-rating">
            <i className="bi bi-star-fill"></i>
            <span className="rating-value">{provider.rating}</span>
            <span className="rating-count">({provider.reviewCount || provider.reviews})</span>
          </div>

          {/* Stats Row */}
          <div className="provider-stats-compact">
            <div className="stat-item">
              <i className="bi bi-check-circle"></i>
              <span>{provider.completedJobs} jobs</span>
            </div>
            <div className="stat-item">
              <i className="bi bi-clock"></i>
              <span>{provider.responseTime || '~15 min'}</span>
            </div>
          </div>

          {/* Service Chips */}
          <div className="provider-services">
            {provider.services.slice(0, 2).map((service, index) => (
              <span key={index} className="service-chip">
                {service}
              </span>
            ))}
            {provider.services.length > 2 && (
              <span className="service-chip more">
                +{provider.services.length - 2}
              </span>
            )}
          </div>

          {/* Price */}
          <div className="provider-price">
            <span className="price-label">STARTING AT</span>
            <span className="price-value">₱{provider.startingPrice || provider.hourlyRate}</span>
            <div className="price-meta">
              <span className="price-meta-item">
                <i className="bi bi-graph-up"></i> Avg ₱{Math.round((provider.startingPrice || provider.hourlyRate) * 1.3)}
              </span>
              {provider.estimatedDuration && (
                <span className="price-meta-item">
                  <i className="bi bi-clock"></i> {provider.estimatedDuration}
                </span>
              )}
            </div>
          </div>

          {/* Action Buttons */}
          <div className="provider-actions">
            <Link 
              to={`/resident/provider/${provider.id}`}
              className="btn-view-profile"
            >
              View Profile
            </Link>
            <button className="btn-book-now" onClick={handleBookNow}>
              Book Now
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

export default ProviderCard;
