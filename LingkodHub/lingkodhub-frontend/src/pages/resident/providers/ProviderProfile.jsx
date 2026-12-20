import { useEffect, useState } from 'react';
import { useParams, useNavigate, Link } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderAvatar from '../../../components/marketplace/ProviderAvatar';
import ReviewReply, { EditedTag } from '../../../components/reviews/ReviewReply';
import api, { getErrorMessage } from '../../../api/client';
import {
  DAY_NAMES, PRICE_NOTE, formatRating, formatTime, isQuote, perUnit, peso, priceRange, toBookingState,
} from '../../../utils/providers';
import './ProviderProfile.css';

const renderStars = (rating) => {
  const rounded = Math.round(rating * 2) / 2;
  const fullStars = Math.floor(rounded);
  const hasHalfStar = rounded % 1 !== 0;
  const emptyStars = 5 - fullStars - (hasHalfStar ? 1 : 0);

  return (
    <>
      {[...Array(fullStars)].map((_, i) => <i key={`full-${i}`} className="bi bi-star-fill"></i>)}
      {hasHalfStar && <i className="bi bi-star-half"></i>}
      {[...Array(emptyStars)].map((_, i) => <i key={`empty-${i}`} className="bi bi-star"></i>)}
    </>
  );
};

const timeAgo = (iso) => {
  const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86400000);
  if (days < 1) return 'Today';
  if (days < 7) return `${days} day${days === 1 ? '' : 's'} ago`;
  if (days < 30) return `${Math.floor(days / 7)} week${days < 14 ? '' : 's'} ago`;
  return new Date(iso).toLocaleDateString('en-PH', { dateStyle: 'medium' });
};

const pricingNote = (service) => {
  if (isQuote(service)) {
    return 'The repair is quoted after the inspection. Nothing more is charged unless you accept it, and the fee counts toward it.';
  }
  const average = service.averagePrice ?? service.basePrice;
  if (service.price > service.maxPrice) return 'Above the usual range';
  if (service.price < average) return 'Below the platform average';
  if (service.price > average) return 'Above the platform average';
  return 'At the platform average';
};

/** Groups weekly hours by day: [{ day: 'Monday', slots: ['8:00 AM – 5:00 PM'] }] */
const groupHours = (availability) =>
  DAY_NAMES.map((day, index) => ({
    day,
    slots: availability.filter((slot) => slot.dayOfWeek === index)
      .map((slot) => `${formatTime(slot.startTime)} – ${formatTime(slot.endTime)}`),
  })).filter((entry) => entry.slots.length > 0);

const ProviderProfile = () => {
  const { id } = useParams();
  const navigate = useNavigate();
  // `id` records which provider this result is for, so a stale profile is never shown.
  const [result, setResult] = useState({ id: null, provider: null, error: '', notFound: false });

  useEffect(() => {
    let cancelled = false;
    api.get(`/providers/${id}`)
      .then(({ data }) => { if (!cancelled) setResult({ id, provider: data.data, error: '', notFound: false }); })
      .catch((err) => {
        if (cancelled) return;
        setResult({
          id,
          provider: null,
          notFound: err.response?.status === 404,
          error: getErrorMessage(err, 'Could not load this provider.'),
        });
      });
    return () => { cancelled = true; };
  }, [id]);

  const current = result.id === id ? result : { provider: null, error: '', notFound: false };
  const { provider, error, notFound } = current;

  const handleBookService = (service) => {
    navigate('/resident/book-service', { state: toBookingState(provider, service) });
  };

  if (!provider) {
    return (
      <MarketplaceLayout>
        <div className="provider-profile-page">
          <div className="marketplace-container">
            <div className="section-card" style={{ textAlign: 'center', padding: '3rem 1.5rem' }}>
              {notFound ? (
                <>
                  <i className="bi bi-person-x" style={{ fontSize: '3rem', color: '#cbd5e1' }}></i>
                  <h2 className="section-title" style={{ justifyContent: 'center' }}>Provider not available</h2>
                  <p className="about-text">This provider doesn&apos;t exist or isn&apos;t accepting bookings right now.</p>
                  <Link to="/resident/find-services" className="btn-book-hero" style={{ display: 'inline-flex', textDecoration: 'none' }}>
                    Find other providers
                  </Link>
                </>
              ) : error ? (
                <p className="about-text" style={{ color: '#dc2626' }}>{error}</p>
              ) : (
                <p className="about-text">Loading provider…</p>
              )}
            </div>
          </div>
        </div>
      </MarketplaceLayout>
    );
  }

  const totalRated = Object.values(provider.ratingBreakdown).reduce((sum, count) => sum + count, 0);
  const hours = groupHours(provider.availability);
  const memberSince = provider.memberSince
    ? new Date(provider.memberSince).toLocaleDateString('en-PH', { month: 'short', year: 'numeric' })
    : '—';
  const verifications = [
    { label: 'Approved by LingkodHub', verified: provider.verifications.approvedByAdmin },
    { label: 'Government ID checked by an admin', verified: provider.verifications.identityVerified },
    { label: 'Selfie matched to ID by an admin', verified: provider.verifications.faceVerified },
  ];

  return (
    <MarketplaceLayout>
      <div className="provider-profile-page">
        <div className="marketplace-container">
          {/* Breadcrumb */}
          <nav aria-label="Breadcrumb">
            <ol className="rx-crumbs">
              <li><Link to="/resident/dashboard">Home</Link></li>
              <li aria-hidden="true"><i className="bi bi-chevron-right"></i></li>
              <li><Link to="/resident/find-services">Find Services</Link></li>
              <li aria-hidden="true"><i className="bi bi-chevron-right"></i></li>
              <li aria-current="page">{provider.businessName}</li>
            </ol>
          </nav>

          {/* Header Card */}
          <div className="provider-header-card">
            <div className="provider-header-content">
              <div className="provider-avatar-section">
                <ProviderAvatar provider={provider} className="provider-avatar-hero" style={{ fontSize: '2.5rem' }} />
              </div>

              <div className="provider-header-info">
                <div className="provider-name-row">
                  <h1 className="provider-name-hero">{provider.businessName}</h1>
                  {provider.isVerified && (
                    <span className="verified-badge-hero">
                      <i className="bi bi-patch-check-fill"></i>
                      Verified
                    </span>
                  )}
                </div>
                {provider.formerName && <div className="provider-former-name">Formerly {provider.formerName}</div>}

                <div className="provider-meta-row">
                  <div className="rating-hero">
                    <span className="rating-value">{formatRating(provider.averageRating)}</span>
                    <div className="stars-hero">{renderStars(provider.averageRating)}</div>
                    <span className="reviews-count">({provider.totalReviews} reviews)</span>
                  </div>
                  <div className="meta-separator">•</div>
                  <div className="meta-item">
                    <i className="bi bi-check-circle"></i>
                    {provider.completedJobs} completed jobs
                  </div>
                  <div className="meta-separator">•</div>
                  <div className="meta-item">
                    <i className="bi bi-calendar"></i>
                    {provider.experienceYears} years experience
                  </div>
                  <div className="meta-separator">•</div>
                  <div className="meta-item">
                    <i className="bi bi-geo-alt"></i>
                    {provider.barangay}, Davao City
                  </div>
                </div>

                {provider.isMine ? (
                  <div className="provider-actions-hero">
                    <span className="sd-own-note"><i className="bi bi-shop"></i> This is your business. You can't book your own services.</span>
                    <button type="button" className="btn-message-hero" onClick={() => navigate('/provider/profile')}>
                      <i className="bi bi-pencil"></i>
                      Manage my business
                    </button>
                  </div>
                ) : (
                <div className="provider-actions-hero">
                  <button type="button" className="btn-book-hero" onClick={() => handleBookService(provider.services[0])}>
                    <i className="bi bi-calendar-check"></i>
                    Book Service
                  </button>
                  <button
                    type="button"
                    className="btn-message-hero"
                    disabled={!provider.messageBookingId}
                    title={provider.messageBookingId ? 'Message about your booking' : 'Book a service first: messages are about a booking'}
                    onClick={() => navigate(`/resident/bookings/${provider.messageBookingId}?chat=1`)}
                  >
                    <i className="bi bi-chat-dots"></i>
                    Send Message
                  </button>
                </div>
                )}
              </div>
            </div>
          </div>

          <div className="provider-profile-grid">
            <div className="provider-main">
              {/* Services */}
              <div className="section-card">
                <h2 className="section-title">
                  <i className="bi bi-tools"></i>
                  Services Offered
                </h2>
                <p className="pp-price-note">
                  <i className="bi bi-info-circle"></i> {PRICE_NOTE}
                </p>
                <div className="services-grid">
                  {provider.services.map((service) => (
                    <div key={service.id} className="service-card">
                      <div className="service-card-header">
                        <div className="service-icon">
                          <i className={`bi ${service.categoryIcon || 'bi-tools'}`}></i>
                        </div>
                        <div>
                          <div className="service-category">{service.category}</div>
                          <h3 className="service-name">{service.name}</h3>
                        </div>
                      </div>
                      <div className="service-card-body">
                        <p className="service-description">{service.description}</p>

                        <div className="service-pricing-grid">
                          <div className="pricing-item">
                            <span className="pricing-label">{isQuote(service) ? 'Inspection Fee' : 'Provider Price'}</span>
                            <span className="pricing-value provider">
                              {peso(service.price)}<small className="pp-unit">{perUnit(service)}</small>
                            </span>
                          </div>
                          <div className="pricing-item">
                            <span className="pricing-label">{isQuote(service) ? 'Average Fee' : 'Platform Average'}</span>
                            <span className="pricing-value average">
                              {peso(service.averagePrice ?? (isQuote(service) ? priceRange(service)[0] : service.basePrice))}
                              <small className="pp-unit">{perUnit(service)}</small>
                            </span>
                          </div>
                        </div>

                        <div className="service-details-row">
                          <div className="service-detail">
                            <i className="bi bi-clock"></i>
                            <span className="detail-label">{service.usualTime ? 'Usual Time Here' : 'Estimated Duration'}</span>
                            <span className="detail-value" title={service.usualTime ? `This provider's own usual time. LingkodHub's estimate: ${service.estimatedDuration}.` : undefined}>
                              {service.usualTime ? `About ${service.usualTime}` : service.estimatedDuration}{service.priceUnit ? ` per ${service.priceUnit}` : ''}
                            </span>
                          </div>
                          <div className="service-detail">
                            <i className="bi bi-graph-up-arrow"></i>
                            <span className="detail-label">{isQuote(service) ? 'Typical Repair' : 'Typical Range'}</span>
                            <span className="detail-value">{peso(service.minPrice)}–{peso(service.maxPrice)}{perUnit(service)}</span>
                          </div>
                        </div>
                        <p className="service-description" style={{ marginTop: '0.5rem', fontSize: '0.75rem' }}>
                          {pricingNote(service)}
                        </p>
                      </div>
                      {!provider.isMine && (
                        <button type="button" className="btn-book-service" onClick={() => handleBookService(service)}>
                          Book Now
                          <i className="bi bi-arrow-right"></i>
                        </button>
                      )}
                    </div>
                  ))}
                </div>
              </div>

              {/* About */}
              <div className="section-card">
                <h2 className="section-title">
                  <i className="bi bi-info-circle"></i>
                  About
                </h2>
                {provider.bio && <p className="about-text">{provider.bio}</p>}
                {provider.introduction && <p className="about-text" style={{ fontStyle: 'italic' }}>“{provider.introduction}”</p>}
                {!provider.bio && !provider.introduction && <p className="about-text">This provider hasn&apos;t written an introduction yet.</p>}

                <div className="about-details-compact">
                  <div className="about-detail-item-compact">
                    <i className="bi bi-person"></i>
                    <div>
                      <div className="about-detail-label">Run by</div>
                      <div className="about-detail-value">{provider.ownerName}</div>
                    </div>
                  </div>
                  <div className="about-detail-item-compact">
                    <i className="bi bi-calendar-check"></i>
                    <div>
                      <div className="about-detail-label">On LingkodHub since</div>
                      <div className="about-detail-value">{memberSince}</div>
                    </div>
                  </div>
                </div>

                <div className="contact-info-notice" style={{ marginTop: '1rem' }}>
                  <i className="bi bi-shield-lock"></i>
                  <span>For everyone&apos;s privacy, the provider&apos;s phone number and address are shared once your booking is confirmed.</span>
                </div>
              </div>

              {/* Reviews */}
              <div className="section-card">
                <h2 className="section-title">
                  <i className="bi bi-star"></i>
                  Reviews ({provider.totalReviews})
                </h2>

                {totalRated === 0 ? (
                  <p className="about-text">No reviews yet. Reviews appear here after residents complete a booking.</p>
                ) : (
                  <>
                    <div className="rating-summary">
                      <div className="rating-summary-left">
                        <div className="rating-large">{formatRating(provider.averageRating)}</div>
                        <div className="stars-large">{renderStars(provider.averageRating)}</div>
                        <div className="rating-label">{provider.totalReviews} reviews</div>
                      </div>

                      <div className="rating-distribution">
                        {[5, 4, 3, 2, 1].map((stars) => {
                          const percent = Math.round((provider.ratingBreakdown[stars] / totalRated) * 100);
                          return (
                            <div key={stars} className="distribution-row">
                              <span className="distribution-label">{stars}</span>
                              <i className="bi bi-star-fill"></i>
                              <div className="distribution-bar">
                                <div className="distribution-fill" style={{ width: `${percent}%` }}></div>
                              </div>
                              <span className="distribution-percent">{percent}%</span>
                            </div>
                          );
                        })}
                      </div>
                    </div>

                    <div className="reviews-list">
                      {provider.recentReviews.map((review) => (
                        <div key={review.id} className="review-card">
                          <div className="review-header">
                            <ProviderAvatar
                              provider={{ businessName: review.reviewer }}
                              className="reviewer-avatar"
                              style={{ fontSize: '0.875rem' }}
                            />
                            <div className="reviewer-info">
                              <div className="reviewer-name">{review.reviewer}</div>
                              <div className="review-meta">
                                <div className="review-stars">{renderStars(review.rating)}</div>
                                <span className="review-separator">•</span>
                                <span className="review-date">{timeAgo(review.createdAt)}</span>
                                <EditedTag at={review.editedAt} />
                              </div>
                            </div>
                          </div>
                          {review.service && (
                            <div className="review-service">
                              <i className="bi bi-tools"></i>
                              {review.service}
                            </div>
                          )}
                          {review.review && <p className="review-text">{review.review}</p>}
                          <ReviewReply reply={review.reply} businessName={provider.businessName} />
                        </div>
                      ))}
                    </div>
                  </>
                )}
              </div>
            </div>

            {/* Sidebar */}
            <div className="provider-sidebar">
              <div className="sidebar-card">
                <h3 className="sidebar-title">Provider Summary</h3>
                <div className="summary-stats-grid">
                  <div className="summary-stat-compact">
                    <i className="bi bi-check-circle"></i>
                    <div>
                      <div className="stat-value-compact">{provider.completedJobs}</div>
                      <div className="stat-label-compact">Completed Jobs</div>
                    </div>
                  </div>
                  <div className="summary-stat-compact">
                    <i className="bi bi-star-fill"></i>
                    <div>
                      <div className="stat-value-compact">{formatRating(provider.averageRating)}</div>
                      <div className="stat-label-compact">Average Rating</div>
                    </div>
                  </div>
                  <div className="summary-stat-compact">
                    <i className="bi bi-award"></i>
                    <div>
                      <div className="stat-value-compact">{provider.experienceYears} yrs</div>
                      <div className="stat-label-compact">Experience</div>
                    </div>
                  </div>
                  <div className="summary-stat-compact">
                    <i className="bi bi-calendar-check"></i>
                    <div>
                      <div className="stat-value-compact">{memberSince}</div>
                      <div className="stat-label-compact">Member Since</div>
                    </div>
                  </div>
                  <div className="summary-stat-compact">
                    <i className="bi bi-cash-coin"></i>
                    <div>
                      <div className="stat-value-compact">
                        {provider.startingPrice === null ? 'Quoted on site' : peso(provider.startingPrice)}
                      </div>
                      <div className="stat-label-compact">{provider.startingPrice === null ? 'After inspection' : 'Starting Price'}</div>
                    </div>
                  </div>
                </div>
              </div>

              <div className="sidebar-card">
                <h3 className="sidebar-title">
                  <i className="bi bi-shield-check"></i>
                  Trust & Verification
                </h3>
                <div className="verification-badges-compact">
                  {verifications.map((item) => (
                    <div key={item.label} className={`verification-item-compact ${item.verified ? 'verified' : 'not-verified'}`}>
                      <i className={item.verified ? 'bi bi-check-circle-fill' : 'bi bi-x-circle-fill'}></i>
                      <span>{item.label}</span>
                    </div>
                  ))}
                </div>
              </div>

              <div className="sidebar-card">
                <h3 className="sidebar-title">
                  <i className="bi bi-clock-history"></i>
                  Working Hours
                </h3>
                {hours.length === 0 ? (
                  <p className="about-text" style={{ margin: 0 }}>Hours not set yet. Choose a date when you book and the provider will confirm.</p>
                ) : (
                  <div className="about-details-compact" style={{ gridTemplateColumns: '1fr' }}>
                    {hours.map((entry) => (
                      <div key={entry.day} style={{ display: 'flex', justifyContent: 'space-between', gap: '0.5rem', fontSize: '0.875rem' }}>
                        <span style={{ color: '#64748b' }}>{entry.day}</span>
                        <span style={{ fontWeight: 600, textAlign: 'right' }}>{entry.slots.join(', ')}</span>
                      </div>
                    ))}
                  </div>
                )}
                {(provider.daysOff ?? []).length > 0 && (
                  <div className="pp-days-off">
                    <div className="pp-days-off-title"><i className="bi bi-calendar-x"></i> Days off</div>
                    {provider.daysOff.map((dayOff) => (
                      <div key={dayOff.id} className="pp-days-off-item">Not available {dayOff.label}</div>
                    ))}
                  </div>
                )}
              </div>

              <div className="sidebar-card">
                <h3 className="sidebar-title">
                  <i className="bi bi-geo-alt"></i>
                  Service Area
                </h3>
                <div className="service-area-chips">
                  {provider.serviceAreas.map((area) => (
                    <div key={area} className="service-area-chip">
                      <i className="bi bi-check-circle-fill"></i>
                      {area}
                    </div>
                  ))}
                </div>
                <div className="service-area-note">
                  <i className="bi bi-info-circle"></i>
                  Serving Davao City
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default ProviderProfile;
