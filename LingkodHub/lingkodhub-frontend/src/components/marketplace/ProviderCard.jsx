import { Link, useNavigate } from 'react-router-dom';
import ProviderAvatar from './ProviderAvatar';
import { formatRating, peso, toBookingState } from '../../utils/providers';
import './ProviderCard.css';

/** A provider from GET /api/providers. */
const ProviderCard = ({ provider }) => {
  const navigate = useNavigate();
  const profileUrl = `/resident/provider/${provider.id}`;

  const handleBookNow = (e) => {
    e.preventDefault();
    e.stopPropagation();
    navigate('/resident/book-service', { state: toBookingState(provider) });
  };

  return (
    <div className="provider-card-marketplace">
      <div className="provider-card-wrapper">
        <Link to={profileUrl} className="provider-card-image-link">
          <div className="provider-card-image">
            <ProviderAvatar provider={provider} style={{ width: '100%', height: '100%', fontSize: '2.25rem' }} />
            {provider.isVerified && (
              <div className="verified-badge" title="Approved by LingkodHub">
                <i className="bi bi-patch-check-fill"></i>
              </div>
            )}
          </div>
        </Link>

        <div className="provider-card-content">
          <div className="provider-heading">
            <Link to={profileUrl} className="provider-name-link" title={provider.businessName}>
              <h3 className="provider-name">{provider.businessName}</h3>
            </Link>

            <div className="provider-rating">
              <i className="bi bi-star-fill" aria-hidden="true"></i>
              <span className="rating-value">{formatRating(provider.averageRating)}</span>
              <span className="rating-count">
                ({provider.totalReviews} {provider.totalReviews === 1 ? 'review' : 'reviews'})
              </span>
            </div>
          </div>

          <div className="provider-stats-compact">
            <div className="stat-item">
              <i className="bi bi-check-circle"></i>
              <span>{provider.completedJobs} {provider.completedJobs === 1 ? 'job' : 'jobs'}</span>
            </div>
            {provider.barangay && (
              <div className="stat-item">
                <i className="bi bi-geo-alt"></i>
                <span>{provider.barangay}</span>
              </div>
            )}
          </div>

          <div className="provider-services">
            {provider.services.slice(0, 2).map((service) => (
              <span key={service.id} className="service-chip">{service.name}</span>
            ))}
            {provider.services.length > 2 && (
              <span className="service-chip more">+{provider.services.length - 2}</span>
            )}
          </div>

          <div className="provider-price">
            <div className="price-block">
              {provider.startingPrice === null ? (
                <>
                  <span className="price-label">Price</span>
                  <span className="price-value price-value-quote">Quoted after inspection</span>
                </>
              ) : (
                <>
                  <span className="price-label">Starting at</span>
                  <span className="price-value">{peso(provider.startingPrice)}</span>
                </>
              )}
            </div>
            <div className="price-meta">
              <span className="price-meta-item">
                <i className="bi bi-person"></i> {provider.ownerName}
              </span>
              {provider.experienceYears > 0 && (
                <span className="price-meta-item">
                  <i className="bi bi-award"></i> {provider.experienceYears} yrs exp.
                </span>
              )}
            </div>
          </div>

          <div className="provider-actions">
            <Link to={profileUrl} className="btn-view-profile">View Profile</Link>
            <button type="button" className="btn-book-now" onClick={handleBookNow}>Book Now</button>
          </div>
        </div>
      </div>
    </div>
  );
};

export default ProviderCard;
