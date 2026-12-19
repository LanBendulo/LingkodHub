import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderAvatar from '../../../components/marketplace/ProviderAvatar';
import { Stars } from '../../../components/reviews/Stars';
import ReviewModal from '../../../components/reviews/ReviewModal';
import ReviewReply, { EditedTag } from '../../../components/reviews/ReviewReply';
import { formatReviewDate } from '../../../utils/reviews';
import { useReviewList } from '../../../hooks/useReviewList';
import { formatRating } from '../../../utils/providers';
import { formatBookingDate, formatDateTime } from '../../../utils/bookings';
import '../ResidentLists.css';

const ResidentReviews = () => {
  const navigate = useNavigate();
  const [rating, setRating] = useState('');
  const [sort, setSort] = useState('newest');
  const [page, setPage] = useState(1);
  const { reviews, meta, summary, loading, error, reload, replace } = useReviewList('/reviews', { rating, sort, page });
  const [editing, setEditing] = useState(null);
  const [notice, setNotice] = useState('');

  const total = summary?.totalReviews ?? 0;
  const awaiting = meta?.awaitingReview ?? [];
  const awaitingCount = meta?.awaitingReviewCount ?? 0;
  const lastPage = meta?.last_page ?? 1;

  const chooseRating = (value) => { setRating(value); setPage(1); };

  return (
    <MarketplaceLayout showSearch={false}>
      <div className="rr-page">
        <div className="marketplace-container">
          <div className="rr-header">
            <h1>My Reviews</h1>
            <p>Ratings you&apos;ve given providers after completed jobs. They help other residents choose.</p>
          </div>

          <div className="rr-stats">
            <div className="rr-stat">
              <span className="rr-stat-label">Reviews Posted</span>
              <span className="rr-stat-value">{total}</span>
            </div>
            <div className="rr-stat">
              <span className="rr-stat-label">Average Rating Given</span>
              <span className="rr-stat-value">
                {total ? formatRating(summary.averageRating) : '–'}
                {total > 0 && <i className="bi bi-star-fill rr-star-icon"></i>}
              </span>
            </div>
            <div className="rr-stat">
              <span className="rr-stat-label">Last 30 Days</span>
              <span className="rr-stat-value">{summary?.last30Days ?? 0}</span>
            </div>
            <div className={`rr-stat ${awaitingCount ? 'rr-stat-highlight' : ''}`}>
              <span className="rr-stat-label">Waiting for Your Review</span>
              <span className="rr-stat-value">{awaitingCount}</span>
            </div>
          </div>

          {awaiting.length > 0 && (
            <section className="rr-card rr-awaiting">
              <h2 className="rr-section-title">
                <i className="bi bi-hourglass-split"></i>
                Rate your completed jobs
              </h2>
              <ul>
                {awaiting.map((booking) => (
                  <li key={booking.id}>
                    <div>
                      <strong>{booking.service}</strong> · {booking.businessName}
                      <div className="rr-muted">{booking.reference} · {formatBookingDate(booking.date)}</div>
                    </div>
                    <button type="button" className="rr-btn-review" onClick={() => navigate(`/resident/bookings/${booking.id}?review=1`)}>
                      <i className="bi bi-star"></i> Leave Review
                    </button>
                  </li>
                ))}
              </ul>
              {awaitingCount > awaiting.length && (
                <Link to="/resident/bookings" className="rr-more-link">
                  {awaitingCount - awaiting.length} more in My Bookings <i className="bi bi-arrow-right"></i>
                </Link>
              )}
            </section>
          )}

          <div className="rr-toolbar">
            <div className="rr-filters" role="group" aria-label="Filter by rating">
              <button type="button" className={rating === '' ? 'active' : ''} onClick={() => chooseRating('')}>
                All ({total})
              </button>
              {[5, 4, 3, 2, 1].map((star) => (
                <button key={star} type="button" className={rating === star ? 'active' : ''} onClick={() => chooseRating(star)}>
                  {star} <i className="bi bi-star-fill"></i> ({summary?.breakdown?.[star] ?? 0})
                </button>
              ))}
            </div>
            <select className="rr-sort" value={sort} onChange={(e) => { setSort(e.target.value); setPage(1); }} aria-label="Sort reviews">
              <option value="newest">Newest</option>
              <option value="oldest">Oldest</option>
              <option value="highest">Highest rating</option>
              <option value="lowest">Lowest rating</option>
            </select>
          </div>

          {notice && (
            <div className="rr-notice" role="status">
              <i className="bi bi-check-circle-fill"></i> {notice}
            </div>
          )}

          <div className="rr-list" style={{ opacity: loading && reviews.length ? 0.6 : 1 }}>
            {error ? (
              <div className="rr-card rr-empty">
                <i className="bi bi-exclamation-triangle"></i>
                <h3>Could not load your reviews</h3>
                <p>{error}</p>
              </div>
            ) : loading && reviews.length === 0 ? (
              <p className="rr-muted" style={{ textAlign: 'center', padding: '2rem 0' }}>Loading reviews…</p>
            ) : reviews.length === 0 ? (
              <div className="rr-card rr-empty">
                <i className="bi bi-star"></i>
                <h3>{total ? 'No reviews with this rating' : 'No reviews yet'}</h3>
                <p>
                  {total
                    ? 'Try another filter.'
                    : 'After a provider completes a job, you can rate it from the booking page.'}
                </p>
              </div>
            ) : (
              reviews.map((review) => (
                <article key={review.id} className="rr-card rr-review">
                  <div className="rr-review-head">
                    <ProviderAvatar provider={review.provider} className="rr-avatar" style={{ fontSize: '0.9375rem' }} />
                    <div className="rr-review-who">
                      <Link to={`/resident/provider/${review.provider.id}`} className="rr-provider-name">
                        {review.provider.businessName}
                      </Link>
                      <div className="rr-muted">
                        {review.booking.service} · {formatBookingDate(review.booking.date)}
                      </div>
                    </div>
                    <div className="rr-review-rating">
                      <Stars rating={review.rating} size="1rem" />
                      <span className="rr-muted">{formatDateTime(review.createdAt)} <EditedTag at={review.editedAt} /></span>
                    </div>
                  </div>
                  {review.review
                    ? <p className="lh-review-quote">{review.review}</p>
                    : <p className="rr-muted rr-no-text">No written review.</p>}
                  <ReviewReply reply={review.reply} businessName={review.provider.businessName} />
                  <div className="rv-edit-row">
                    <Link to={`/resident/bookings/${review.booking.id}`} className="rr-booking-link">
                      View booking {review.booking.reference}
                    </Link>
                    {review.canEdit && (
                      <>
                        <button
                          type="button"
                          className="rv-btn-sm rv-btn-outline"
                          onClick={() => { setNotice(''); setEditing(review); }}
                          aria-label={`Edit your review of ${review.provider.businessName}`}
                        >
                          <i className="bi bi-pencil"></i> Edit
                        </button>
                        <span>Editable until {formatReviewDate(review.editableUntil)}</span>
                      </>
                    )}
                  </div>
                </article>
              ))
            )}
          </div>

          {lastPage > 1 && (
            <div className="rr-pager">
              <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                <i className="bi bi-chevron-left"></i> Previous
              </button>
              <span>Page {page} of {lastPage}</span>
              <button type="button" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
                Next <i className="bi bi-chevron-right"></i>
              </button>
            </div>
          )}
        </div>
      </div>

      {editing && (
        <ReviewModal
          review={editing}
          businessName={editing.provider.businessName}
          intro={`${editing.booking.service} on ${formatBookingDate(editing.booking.date)}`}
          onClose={() => setEditing(null)}
          onSaved={(review, message) => { setEditing(null); setNotice(message); replace(review); reload(); }}
        />
      )}
    </MarketplaceLayout>
  );
};

export default ResidentReviews;
