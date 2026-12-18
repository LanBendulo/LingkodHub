import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderAvatar from '../../../components/marketplace/ProviderAvatar';
import { useProviderSearch } from '../../../hooks/useProviderSearch';
import { useBarangays } from '../../../hooks/useBarangays';
import { formatRating, peso } from '../../../utils/providers';
import '../../../styles/page-base.css'; // kpi-card styles
import './ResidentPages.css';
import '../../../styles/resident-account.css';

const ProviderDirectory = () => {
  const [searchTerm, setSearchTerm] = useState('');
  const [sortBy, setSortBy] = useState('rating');

  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [barangay, setBarangay] = useState('');
  const [page, setPage] = useState(1);
  const barangays = useBarangays();

  useEffect(() => {
    const timer = setTimeout(() => { setDebouncedSearch(searchTerm.trim()); setPage(1); }, 350);
    return () => clearTimeout(timer);
  }, [searchTerm]);

  const { providers: sortedProviders, meta, summary, loading, error } = useProviderSearch({
    q: debouncedSearch, barangay, sort: sortBy, page, per_page: 12,
  });
  const lastPage = meta?.last_page ?? 1;

  return (
    <MarketplaceLayout>
      <div className="ra-page"><div className="marketplace-container">
      {/* Page Header */}
      <div className="page-header">
        <div>
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <span>Services</span>
            <i className="bi bi-chevron-right"></i>
            <span>Providers</span>
          </div>
          <h1 className="page-title">Provider Directory</h1>
          <p className="page-subtitle">Browse all verified service providers in your area</p>
        </div>
      </div>

      {/* KPI Cards */}
      <div className="kpi-grid" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))' }}>
        <div className="kpi-card">
          <div className="kpi-header">
            <div className="kpi-icon bg-primary-soft">
              <i className="bi bi-people-fill text-primary"></i>
            </div>
          </div>
          <div className="kpi-body">
            <div className="kpi-value">{summary?.totalProviders ?? '—'}</div>
            <div className="kpi-label">Total Providers</div>
            <div className="kpi-meta">
              <span className="meta-item">
                <i className="bi bi-check-circle"></i>
                All approved by LingkodHub
              </span>
            </div>
          </div>
        </div>

        <div className="kpi-card">
          <div className="kpi-header">
            <div className="kpi-icon bg-success-soft">
              <i className="bi bi-patch-check-fill text-success"></i>
            </div>
          </div>
          <div className="kpi-body">
            <div className="kpi-value">{summary?.barangaysCovered ?? '—'}</div>
            <div className="kpi-label">Barangays Covered</div>
            <div className="kpi-meta">
              <span className="meta-item">
                <i className="bi bi-geo-alt"></i>
                Across Davao City
              </span>
            </div>
          </div>
        </div>

        <div className="kpi-card">
          <div className="kpi-header">
            <div className="kpi-icon bg-warning-soft">
              <i className="bi bi-star-fill text-warning"></i>
            </div>
          </div>
          <div className="kpi-body">
            <div className="kpi-value">{summary?.averageRating ? summary.averageRating.toFixed(1) : '—'}</div>
            <div className="kpi-label">Average Rating</div>
            <div className="kpi-meta">
              <span className="meta-item">
                <i className="bi bi-star"></i>
                Out of 5.0
              </span>
            </div>
          </div>
        </div>

      </div>

      {/* Filter Bar */}
      <div className="filter-bar">
        <div className="filter-row">
          <div className="search-input-wrapper">
            <i className="bi bi-search"></i>
            <input
              type="text"
              placeholder="Search providers by name, service or category..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
            />
          </div>

          <select
            className="filter-select"
            value={sortBy}
            onChange={(e) => { setSortBy(e.target.value); setPage(1); }}
          >
            <option value="rating">Highest Rated</option>
            <option value="reviews">Most Reviews</option>
            <option value="name">Name (A-Z)</option>
          </select>

          <select
            className="filter-select"
            aria-label="Barangay"
            value={barangay}
            onChange={(e) => { setBarangay(e.target.value); setPage(1); }}
          >
            <option value="">All barangays</option>
            {barangays.map((b) => (
              <option key={b.id} value={b.id}>{b.name}</option>
            ))}
          </select>
        </div>
      </div>

      {/* Results Header */}
      <div className="section-header">
        <h2 className="section-title">
          <i className="bi bi-people"></i>
          All Providers
        </h2>
        <span style={{ fontSize: '0.9375rem', color: '#64748b', fontWeight: '500' }}>
          {loading ? 'Loading…' : <>Showing <strong style={{ color: '#0f172a' }}>{meta?.total ?? 0}</strong> providers</>}
        </span>
      </div>

      {/* Providers Grid */}
      {error && <p style={{ color: '#dc2626' }}>{error}</p>}
      {sortedProviders.length > 0 ? (
        <div className="provider-grid">
          {sortedProviders.map((provider) => (
            <Link key={provider.id} to={`/resident/provider/${provider.id}`} style={{ textDecoration: 'none' }}>
              <div className="provider-card">
                <div className="provider-header">
                  <ProviderAvatar provider={provider} className="provider-avatar-large" style={{ fontSize: '1.125rem' }} />
                  <div className="provider-info">
                    <h4 className="provider-name">{provider.businessName}</h4>
                    <div className="provider-rating">
                      <i className="bi bi-star-fill" style={{ color: '#fbbf24', fontSize: '0.875rem' }}></i>
                      <span className="provider-rating-value">{formatRating(provider.averageRating)}</span>
                      <span className="provider-rating-count">({provider.totalReviews} reviews)</span>
                    </div>
                    {provider.isVerified && (
                      <div style={{ marginTop: '0.375rem' }}>
                        <span className="status-badge status-active" style={{ fontSize: '0.6875rem' }}>
                          <i className="bi bi-patch-check-fill me-1"></i>
                          Verified
                        </span>
                      </div>
                    )}
                  </div>
                </div>

                <div className="provider-services">
                  <div className="provider-services-label">Services Offered</div>
                  <div className="service-tags">
                    {provider.services.map((service) => (
                      <span key={service.id} className="service-tag">
                        {service.name}
                      </span>
                    ))}
                  </div>
                </div>

                <div className="provider-meta">
                  <div className="provider-stats">
                    <div style={{ marginBottom: '0.375rem' }}>
                      <i className="bi bi-geo-alt me-1"></i>
                      {provider.barangay}, Davao City
                    </div>
                    <div style={{ color: '#64748b', fontSize: '0.75rem' }}>
                      <i className="bi bi-check-circle me-1"></i>
                      {provider.completedJobs} jobs completed
                    </div>
                  </div>
                  <div style={{ textAlign: 'right' }}>
                    <div style={{ fontWeight: '700', color: '#2563eb', fontSize: provider.startingPrice === null ? '0.8125rem' : '0.9375rem' }}>
                      {provider.startingPrice === null ? 'Quoted on site' : peso(provider.startingPrice)}
                    </div>
                    <div style={{ fontSize: '0.6875rem', color: '#64748b', marginTop: '0.125rem' }}>
                      {provider.startingPrice === null ? 'After inspection' : 'Starting rate'}
                    </div>
                  </div>
                </div>
              </div>
            </Link>
          ))}
        </div>
      ) : !loading && (
        <div className="settings-card">
          <div className="settings-card-body text-center py-5">
            <i className="bi bi-search" style={{ fontSize: '4rem', color: '#cbd5e1', marginBottom: '1.5rem', display: 'block' }}></i>
            <h3 style={{ fontSize: '1.25rem', fontWeight: '700', color: '#0f172a', marginBottom: '0.5rem' }}>No providers found</h3>
            <p style={{ color: '#64748b', marginBottom: '1.25rem', fontSize: '0.9375rem' }}>
              Try a different search term
            </p>
            <button
              className="action-btn action-btn-primary"
              onClick={() => { setSearchTerm(''); setBarangay(''); }}
              style={{ width: 'auto', padding: '0.625rem 1.5rem', height: 'auto' }}
            >
              Clear Search
            </button>
          </div>
        </div>
      )}
      {lastPage > 1 && (
        <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '1rem', marginTop: '1.5rem' }}>
          <button type="button" className="filter-select" style={{ width: 'auto' }} disabled={page <= 1} onClick={() => setPage(page - 1)}>
            <i className="bi bi-chevron-left"></i> Previous
          </button>
          <span style={{ color: '#64748b' }}>Page {page} of {lastPage}</span>
          <button type="button" className="filter-select" style={{ width: 'auto' }} disabled={page >= lastPage} onClick={() => setPage(page + 1)}>
            Next <i className="bi bi-chevron-right"></i>
          </button>
        </div>
      )}
    </div></div>
    </MarketplaceLayout>
  );
};

export default ProviderDirectory;
