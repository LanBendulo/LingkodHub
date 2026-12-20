import { useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import api, { getErrorMessage } from '../../../api/client';
import ProviderReviewModal from '../../../components/admin/ProviderReviewModal';
import { IdCheckChip } from '../../../components/admin/IdCheck';
import { STATUS_LABELS } from '../../../components/admin/providerStatus';
import { formatRating } from '../../../utils/providers';
import '../../../styles/data-tables.css';

const STATUS_FILTERS = [
  { value: '', label: 'All Status' },
  { value: 'pending', label: 'Pending review' },
  { value: 'approved', label: 'Approved' },
  { value: 'rejected', label: 'Rejected' },
];

const initials = (name) => name.split(' ').filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();

const ProviderAvatar = ({ provider }) => {
  const src = provider.logo || provider.owner.profilePhoto;
  return src ? (
    <img src={src} alt={provider.businessName} className="provider-avatar-large" />
  ) : (
    <div className="provider-avatar-large" style={{
      display: 'flex', alignItems: 'center', justifyContent: 'center',
      background: '#e0e7ff', color: '#3730a3', fontWeight: 700,
    }}>
      {initials(provider.businessName)}
    </div>
  );
};

const ProviderManagement = () => {
  const [params] = useSearchParams();
  // ?q= comes from the top bar search.
  const [searchTerm, setSearchTerm] = useState(() => params.get('q') ?? '');
  const [debouncedSearch, setDebouncedSearch] = useState(() => (params.get('q') ?? '').trim());
  const [statusFilter, setStatusFilter] = useState('');
  const [providers, setProviders] = useState([]);
  const [counts, setCounts] = useState({ all: 0, pending: 0, approved: 0, rejected: 0 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [reviewingId, setReviewingId] = useState(null);
  const [refreshKey, setRefreshKey] = useState(0);

  // Wait until the admin stops typing before searching.
  useEffect(() => {
    const timer = setTimeout(() => setDebouncedSearch(searchTerm.trim()), 300);
    return () => clearTimeout(timer);
  }, [searchTerm]);

  useEffect(() => {
    let cancelled = false;
    const params = {};
    if (statusFilter) params.status = statusFilter;
    if (debouncedSearch) params.search = debouncedSearch;

    api.get('/admin/providers', { params })
      .then(({ data }) => {
        if (cancelled) return;
        setProviders(data.data);
        setCounts(data.meta.counts);
        setError('');
      })
      .catch((err) => { if (!cancelled) setError(getErrorMessage(err, 'Could not load providers.')); })
      .finally(() => { if (!cancelled) setLoading(false); });
    return () => { cancelled = true; };
  }, [statusFilter, debouncedSearch, refreshKey]);

  const handleDecided = useCallback((message) => {
    setNotice(message);
    setRefreshKey((key) => key + 1);
  }, []);

  const closeReview = useCallback(() => setReviewingId(null), []);

  const statCards = [
    { label: 'Total Providers', value: counts.all, filter: '' },
    { label: 'Pending Review', value: counts.pending, filter: 'pending' },
    { label: 'Approved', value: counts.approved, filter: 'approved' },
    { label: 'Rejected', value: counts.rejected, filter: 'rejected' },
  ];

  return (
    <AdminLayout>
      {/* Page Header */}
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Operations</span>
            <i className="bi bi-chevron-right" style={{ fontSize: '0.7rem', margin: '0 0.25rem' }}></i>
            <span>Provider Management</span>
          </div>
          <h1 className="page-title">Provider Management</h1>
          <p className="page-subtitle">Review provider applications, check their IDs, and approve who can offer services</p>
        </div>
      </div>

      {/* Stats Grid (click a card to filter) */}
      <div className="stats-grid-small">
        {statCards.map((card) => (
          <button
            key={card.label}
            type="button"
            className="stat-card-small"
            onClick={() => setStatusFilter(card.filter)}
            style={{
              textAlign: 'left', cursor: 'pointer', font: 'inherit',
              outline: statusFilter === card.filter ? '2px solid #2563eb' : 'none',
            }}
          >
            <div className="stat-label-small">{card.label}</div>
            <div className="stat-value-small">{card.value}</div>
          </button>
        ))}
      </div>

      {/* Filter Bar */}
      <div className="filter-bar">
        <div className="filter-row">
          <div className="search-input-wrapper">
            <i className="bi bi-search"></i>
            <input
              type="text"
              placeholder="Search by business, owner name or email..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
            />
          </div>
          <select className="filter-select" value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)}>
            {STATUS_FILTERS.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </select>
        </div>
      </div>

      {notice && (
        <div className="prm-alert prm-alert-success" style={{ marginBottom: '1rem', display: 'flex', justifyContent: 'space-between' }}>
          <span>{notice}</span>
          <button type="button" className="prm-link-button" onClick={() => setNotice('')}>Dismiss</button>
        </div>
      )}
      {error && <div className="prm-alert prm-alert-error" style={{ marginBottom: '1rem' }}>{error}</div>}

      {loading ? (
        <p style={{ color: '#64748b' }}>Loading providers…</p>
      ) : providers.length === 0 && !error ? (
        <p style={{ color: '#64748b' }}>No providers match these filters.</p>
      ) : (
        <div className="provider-grid">
          {providers.map((provider) => (
            <div key={provider.id} className="provider-card">
              <div className="provider-header">
                <ProviderAvatar provider={provider} />
                <div className="provider-info">
                  <div className="provider-name">{provider.businessName}</div>
                  <div style={{ color: '#64748b', fontSize: '0.8125rem', marginBottom: '0.5rem' }}>
                    {provider.owner.name}{provider.barangay ? ` · ${provider.barangay}` : ''}
                  </div>
                  <span className={`status-badge status-${provider.verificationStatus}`}>
                    {provider.verificationStatus === 'approved' && <i className="bi bi-patch-check-fill" style={{ marginRight: '0.25rem' }}></i>}
                    {STATUS_LABELS[provider.verificationStatus] ?? provider.verificationStatus}
                  </span>
                  {provider.verificationStatus === 'pending' && <IdCheckChip check={provider.idCheck} />}
                </div>
              </div>

              <div className="provider-services">
                <div className="provider-services-label">Services Offered</div>
                <div className="service-tags">
                  {provider.services.map((service) => (
                    <span key={service.id} className="service-tag">{service.name}</span>
                  ))}
                </div>
              </div>

              <div className="provider-meta">
                <div className="provider-stats">
                  {provider.verificationStatus === 'pending' ? (
                    <>
                      <i className="bi bi-clock" style={{ marginRight: '0.25rem' }}></i>
                      Applied {provider.application?.submittedAt
                        ? new Date(provider.application.submittedAt).toLocaleDateString('en-PH', { dateStyle: 'medium' })
                        : '—'}
                    </>
                  ) : (
                    <>
                      <i className="bi bi-star-fill" style={{ color: '#fbbf24', marginRight: '0.25rem' }}></i>
                      {provider.totalReviews > 0
                        ? `${formatRating(provider.averageRating)} (${provider.totalReviews} ${provider.totalReviews === 1 ? 'review' : 'reviews'})`
                        : 'No reviews yet'}
                    </>
                  )}
                </div>
                <div className="action-btn-group">
                  <button
                    type="button"
                    className="action-btn"
                    title={provider.verificationStatus === 'pending' ? 'Review application' : 'View details'}
                    onClick={() => setReviewingId(provider.id)}
                  >
                    <i className={`bi ${provider.verificationStatus === 'pending' ? 'bi-clipboard-check' : 'bi-eye'}`}></i>
                  </button>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {reviewingId && (
        <ProviderReviewModal providerId={reviewingId} onClose={closeReview} onDecided={handleDecided} />
      )}
    </AdminLayout>
  );
};

export default ProviderManagement;
