import { useState } from 'react';
import { Link } from 'react-router-dom';
import ProviderLayout from '../../../layouts/ProviderLayout';
import { Stars } from '../../../components/reviews/Stars';
import ReplyEditor from '../../../components/reviews/ReplyEditor';
import { EditedTag } from '../../../components/reviews/ReviewReply';
import { useReviewList } from '../../../hooks/useReviewList';
import { formatRating } from '../../../utils/providers';
import { formatBookingDate, formatDateTime } from '../../../utils/bookings';
import '../../../styles/page-base.css'; // kpi-card styles
import '../ProviderPages.css';
import '../../../styles/cards-and-charts.css'; // pv-alert

const BAR_COLORS = {
  5: 'linear-gradient(90deg, #10b981 0%, #34d399 100%)',
  4: 'linear-gradient(90deg, #2563eb 0%, #3b82f6 100%)',
  3: 'linear-gradient(90deg, #fbbf24 0%, #f59e0b 100%)',
  2: 'linear-gradient(90deg, #dc2626 0%, #ef4444 100%)',
  1: 'linear-gradient(90deg, #dc2626 0%, #ef4444 100%)',
};

const filterStyle = (active) => ({
  padding: '0.4375rem 0.875rem',
  borderRadius: '999px',
  border: active ? '1px solid #2563eb' : '1px solid #e2e8f0',
  background: active ? 'rgba(37, 99, 235, 0.08)' : 'white',
  color: active ? '#2563eb' : '#475569',
  fontWeight: 600,
  fontSize: '0.8125rem',
  cursor: 'pointer',
});

const ProviderReviews = () => {
  const [rating, setRating] = useState('');
  const [replied, setReplied] = useState('');
  const [sort, setSort] = useState('newest');
  const [page, setPage] = useState(1);
  const [notice, setNotice] = useState('');
  const { reviews, meta, summary, loading, error, reload, replace } = useReviewList('/provider/reviews', { rating, replied, sort, page });
  const awaitingReply = meta?.awaitingReplyCount ?? 0;

  const total = summary?.totalReviews ?? 0;
  const breakdown = summary?.breakdown ?? {};
  const fiveStar = breakdown[5] ?? 0;
  const percent = (count) => (total ? Math.round((count / total) * 100) : 0);
  const lastPage = meta?.last_page ?? 1;

  const chooseRating = (value) => { setRating(value); setReplied(''); setPage(1); };
  const showNeedsReply = () => { setReplied(replied === 'no' ? '' : 'no'); setRating(''); setPage(1); };
  const replySaved = (review, message) => { setNotice(message); replace(review); reload(); };

  return (
    <ProviderLayout>
      {/* Page Header */}
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Performance</span>
            <i className="bi bi-chevron-right"></i>
            <span>Reviews & Ratings</span>
          </div>
          <h1 className="page-title">Reviews & Ratings</h1>
          <p className="page-subtitle">What residents said after their completed jobs</p>
        </div>
      </div>

      {/* KPI Cards */}
      <div className="kpi-grid">
        <div className="kpi-card">
          <div className="kpi-header">
            <div className="kpi-icon bg-warning-soft">
              <i className="bi bi-star-fill text-warning"></i>
            </div>
          </div>
          <div className="kpi-body">
            <div className="kpi-value">{total ? formatRating(summary.averageRating) : '–'}</div>
            <div className="kpi-label">Average Rating</div>
            <div className="kpi-meta">
              <span className="meta-item">
                <i className="bi bi-star"></i>
                Out of 5.0
              </span>
            </div>
          </div>
        </div>

        <div className="kpi-card">
          <div className="kpi-header">
            <div className="kpi-icon bg-primary-soft">
              <i className="bi bi-chat-square-text-fill text-primary"></i>
            </div>
          </div>
          <div className="kpi-body">
            <div className="kpi-value">{total}</div>
            <div className="kpi-label">Total Reviews</div>
            <div className="kpi-meta">
              <span className="meta-item">
                <i className="bi bi-check-circle"></i>
                All from completed bookings
              </span>
            </div>
          </div>
        </div>

        <div className="kpi-card">
          <div className="kpi-header">
            <div className="kpi-icon bg-success-soft">
              <i className="bi bi-hand-thumbs-up-fill text-success"></i>
            </div>
          </div>
          <div className="kpi-body">
            <div className="kpi-value">{percent(fiveStar)}%</div>
            <div className="kpi-label">5-Star Reviews</div>
            <div className="kpi-meta">
              <span className="meta-item">
                <i className="bi bi-star-fill"></i>
                {fiveStar} review{fiveStar === 1 ? '' : 's'}
              </span>
            </div>
          </div>
        </div>

        <div className="kpi-card">
          <div className="kpi-header">
            <div className="kpi-icon bg-info-soft">
              <i className="bi bi-calendar3 text-info"></i>
            </div>
          </div>
          <div className="kpi-body">
            <div className="kpi-value">{summary?.last30Days ?? 0}</div>
            <div className="kpi-label">Last 30 Days</div>
            <div className="kpi-meta">
              <span className="meta-item">
                <i className="bi bi-clock-history"></i>
                New reviews
              </span>
            </div>
          </div>
        </div>
      </div>

      {/* Rating Distribution */}
      <div className="analytics-row">
        <div className="analytics-card">
          <div className="card-header">
            <div>
              <h3 className="card-title">Rating Distribution</h3>
              <p className="card-subtitle">Breakdown of customer ratings</p>
            </div>
          </div>
          <div className="card-body">
            <div style={{ display: 'flex', flexDirection: 'column', gap: '1rem' }}>
              {[5, 4, 3, 2, 1].map((stars) => {
                const count = breakdown[stars] ?? 0;
                return (
                  <div key={stars} className="service-bar-item">
                    <div className="service-info" style={{ minWidth: '100px' }}>
                      <span className="service-name" style={{ display: 'flex', alignItems: 'center', gap: '0.375rem' }}>
                        {stars} <i className="bi bi-star-fill" style={{ color: '#fbbf24', fontSize: '0.75rem' }}></i>
                      </span>
                    </div>
                    <div className="service-bar-container">
                      {count > 0 && (
                        <div className="service-bar" style={{ width: `${percent(count)}%`, minWidth: '2rem', background: BAR_COLORS[stars] }}>
                          <span className="service-value">{count}</span>
                        </div>
                      )}
                    </div>
                    <div className="service-change" style={{ color: '#64748b', minWidth: '60px' }}>
                      {percent(count)}%
                    </div>
                  </div>
                );
              })}
            </div>
          </div>
        </div>
      </div>

      {/* Reviews */}
      <div className="section-header" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '0.75rem' }}>
        <h2 className="section-title">
          <i className="bi bi-chat-square-text"></i>
          Reviews
        </h2>
        <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap', alignItems: 'center' }}>
          <div role="group" aria-label="Filter by rating" style={{ display: 'flex', gap: '0.375rem', flexWrap: 'wrap' }}>
            <button type="button" style={filterStyle(rating === '' && replied === '')} onClick={() => chooseRating('')}>All ({total})</button>
            <button type="button" style={filterStyle(replied === 'no')} onClick={showNeedsReply} aria-pressed={replied === 'no'}>
              <i className="bi bi-reply"></i> Needs a reply ({awaitingReply})
            </button>
            {[5, 4, 3, 2, 1].map((stars) => (
              <button key={stars} type="button" style={filterStyle(rating === stars)} onClick={() => chooseRating(stars)}>
                {stars} <i className="bi bi-star-fill" style={{ color: '#fbbf24' }}></i>
              </button>
            ))}
          </div>
          <select
            value={sort}
            onChange={(e) => { setSort(e.target.value); setPage(1); }}
            aria-label="Sort reviews"
            style={{ padding: '0.4375rem 0.75rem', border: '1px solid #e2e8f0', borderRadius: '0.5rem', fontSize: '0.8125rem' }}
          >
            <option value="newest">Newest</option>
            <option value="oldest">Oldest</option>
            <option value="highest">Highest rating</option>
            <option value="lowest">Lowest rating</option>
          </select>
        </div>
      </div>

      {notice && (
        <div className="pv-alert pv-alert-success" role="status">
          <i className="bi bi-check-circle me-1"></i>{notice}
        </div>
      )}

      <div className="notification-timeline" style={{ opacity: loading && reviews.length ? 0.6 : 1 }}>
        {error ? (
          <p style={{ color: '#dc2626', padding: '1.5rem' }}>{error}</p>
        ) : loading && reviews.length === 0 ? (
          <p style={{ color: '#64748b', padding: '1.5rem', textAlign: 'center' }}>Loading reviews…</p>
        ) : reviews.length === 0 ? (
          <div style={{ padding: '2.5rem 1.5rem', textAlign: 'center', color: '#64748b' }}>
            <i className="bi bi-star" style={{ fontSize: '2rem', color: '#cbd5e1' }}></i>
            <p style={{ margin: '0.5rem 0 0' }}>
              {!total
                ? 'No reviews yet. Residents can rate you after you complete a job.'
                : replied === 'no' ? 'You have replied to every review.' : 'No reviews with this rating.'}
            </p>
          </div>
        ) : (
          reviews.map((review) => (
            <div key={review.id} className="notification-item">
              <div className="notification-icon-wrapper icon-primary">
                <i className="bi bi-person-circle"></i>
              </div>
              <div className="notification-content">
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: '0.5rem', gap: '1rem' }}>
                  <div>
                    <div className="notification-title">{review.reviewer}</div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem', marginTop: '0.25rem', flexWrap: 'wrap' }}>
                      <Stars rating={review.rating} size="0.8125rem" />
                      <span className="service-tag" style={{ padding: '0.1875rem 0.5rem', fontSize: '0.6875rem' }}>
                        {review.booking.service}
                      </span>
                      <Link to={`/provider/booking/${review.booking.id}`} style={{ fontSize: '0.75rem' }}>
                        {review.booking.reference} · {formatBookingDate(review.booking.date)}
                      </Link>
                    </div>
                  </div>
                  <span className="notification-time">{formatDateTime(review.createdAt)} <EditedTag at={review.editedAt} /></span>
                </div>
                <div className="notification-message">
                  {review.review ? `“${review.review}”` : <em style={{ color: '#94a3b8' }}>No written review.</em>}
                </div>
                <ReplyEditor review={review} businessName={review.provider.businessName} onSaved={replySaved} />
              </div>
            </div>
          ))
        )}
      </div>

      {lastPage > 1 && (
        <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '1rem', margin: '1.5rem 0' }}>
          <button type="button" className="btn btn-outline-secondary btn-sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>
            <i className="bi bi-chevron-left"></i> Previous
          </button>
          <span style={{ color: '#64748b' }}>Page {page} of {lastPage}</span>
          <button type="button" className="btn btn-outline-secondary btn-sm" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
            Next <i className="bi bi-chevron-right"></i>
          </button>
        </div>
      )}
    </ProviderLayout>
  );
};

export default ProviderReviews;
