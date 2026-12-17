import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import FilterPanel from '../../../components/marketplace/FilterPanel';
import ProviderCard from '../../../components/marketplace/ProviderCard';
import { useServiceCategories } from '../../../hooks/useServiceCategories';
import { useProviderSearch } from '../../../hooks/useProviderSearch';
import { useBarangays } from '../../../hooks/useBarangays';
import './FindServices.css';

const PRICE_RANGES = [
  { id: 'under-500', label: 'Under ₱500', max: 499.99 },
  { id: '500-1000', label: '₱500 - ₱1,000', min: 500, max: 1000 },
  { id: '1000-2000', label: '₱1,000 - ₱2,000', min: 1000, max: 2000 },
  { id: 'over-2000', label: 'Over ₱2,000', min: 2000.01 },
];

const PER_PAGE = 12;

/**
 * Search for providers. Every filter lives in the URL (?q=&category=&barangay=&price=&rating=&sort=&page=),
 * so links from the home page work and the browser's Back button restores the search.
 */
const FindServices = () => {
  const [searchParams, setSearchParams] = useSearchParams();
  const q = searchParams.get('q') || '';
  const category = searchParams.get('category') || '';
  const barangay = searchParams.get('barangay') || '';
  const priceRange = searchParams.get('price') || '';
  const ratings = (searchParams.get('rating') || '').split(',').filter(Boolean).map(Number);
  const sortBy = searchParams.get('sort') || 'rating';
  const page = Number(searchParams.get('page')) || 1;

  const [searchInput, setSearchInput] = useState(q);
  const { categories } = useServiceCategories();
  const barangays = useBarangays();

  /** Changes some filters; any change other than the page goes back to page 1. */
  const updateParams = (changes) => {
    setSearchParams((current) => {
      const next = new URLSearchParams(current);
      Object.entries(changes).forEach(([key, value]) => {
        if (value === '' || value === null || value === undefined) next.delete(key);
        else next.set(key, value);
      });
      if (!('page' in changes)) next.delete('page');
      return next;
    }, { replace: !('page' in changes) && 'q' in changes });
  };

  // Search while typing, once the resident pauses.
  useEffect(() => {
    const timer = setTimeout(() => {
      if (searchInput.trim() !== q) updateParams({ q: searchInput.trim() });
    }, 350);
    return () => clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchInput]);

  const price = PRICE_RANGES.find((range) => range.id === priceRange);
  const { providers, meta, loading, error } = useProviderSearch({
    q,
    category,
    barangay,
    min_price: price?.min,
    max_price: price?.max,
    min_rating: ratings.length ? Math.min(...ratings) : '',
    sort: sortBy,
    page,
    per_page: PER_PAGE,
  });

  const filters = {
    categories: categories.map((cat) => ({ id: cat.slug, name: cat.name, selected: category === cat.slug })),
    priceRanges: PRICE_RANGES.map((range) => ({ ...range, selected: priceRange === range.id })),
    rating: ratings,
  };

  const handleFilterChange = (type, value) => {
    switch (type) {
      case 'category':
        updateParams({ category: category === value ? '' : value });
        break;
      case 'price':
        updateParams({ price: priceRange === value ? '' : value });
        break;
      case 'rating': {
        const next = ratings.includes(value) ? ratings.filter((r) => r !== value) : [...ratings, value];
        updateParams({ rating: next.join(',') });
        break;
      }
      default:
        break;
    }
  };

  const handleResetFilters = () => {
    setSearchInput('');
    setSearchParams({});
  };

  const total = meta?.total ?? 0;
  const lastPage = meta?.last_page ?? 1;

  return (
    <MarketplaceLayout showSearch={false}>
      <div className="find-services-page">
        <div className="marketplace-container">
          <div className="page-header-marketplace">
            <h1>Find Services</h1>
            <p>Browse and book trusted service providers in your community</p>
          </div>

          {/* Search, area and sort */}
          <div className="search-sort-bar">
            <div className="search-box-large">
              <i className="bi bi-search"></i>
              <input
                type="text"
                placeholder="Search for services or providers..."
                value={searchInput}
                onChange={(e) => setSearchInput(e.target.value)}
              />
            </div>
            <select
              className="sort-select"
              aria-label="Barangay"
              value={barangay}
              onChange={(e) => updateParams({ barangay: e.target.value })}
            >
              <option value="">All barangays</option>
              {barangays.map((b) => (
                <option key={b.id} value={b.id}>{b.name}</option>
              ))}
            </select>
            <select
              className="sort-select"
              aria-label="Sort by"
              value={sortBy}
              onChange={(e) => updateParams({ sort: e.target.value === 'rating' ? '' : e.target.value })}
            >
              <option value="rating">Highest Rated</option>
              <option value="reviews">Most Reviews</option>
              <option value="price-low">Price: Low to High</option>
              <option value="price-high">Price: High to Low</option>
              <option value="newest">Newest</option>
            </select>
          </div>

          {/* Category Chips */}
          <div className="category-chips">
            {categories.map((cat) => (
              <button
                key={cat.id}
                type="button"
                className={`category-chip ${category === cat.slug ? 'active' : ''}`}
                onClick={() => handleFilterChange('category', cat.slug)}
              >
                <i className={`bi ${cat.icon}`}></i>
                <span>{cat.name}</span>
              </button>
            ))}
          </div>

          <div className="two-column-layout">
            <aside className="filter-sidebar">
              <FilterPanel filters={filters} onFilterChange={handleFilterChange} onReset={handleResetFilters} />
            </aside>

            <div className="results-area">
              <div className="results-header">
                <h2>Available Providers</h2>
                <span className="results-count">
                  {loading ? 'Searching…' : `${total} ${total === 1 ? 'provider' : 'providers'}`}
                </span>
              </div>

              {error ? (
                <div className="no-results">
                  <i className="bi bi-exclamation-triangle"></i>
                  <h3>Could not load providers</h3>
                  <p>{error}</p>
                </div>
              ) : providers.length > 0 ? (
                <>
                  <div className="providers-grid-marketplace" style={{ opacity: loading ? 0.6 : 1 }}>
                    {providers.map((provider) => (
                      <ProviderCard key={provider.id} provider={provider} />
                    ))}
                  </div>
                  {lastPage > 1 && (
                    <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '1rem', marginTop: '1.5rem' }}>
                      <button type="button" className="btn-reset-all" disabled={page <= 1} onClick={() => updateParams({ page: page - 1 })}>
                        <i className="bi bi-chevron-left"></i> Previous
                      </button>
                      <span style={{ color: '#64748b' }}>Page {page} of {lastPage}</span>
                      <button type="button" className="btn-reset-all" disabled={page >= lastPage} onClick={() => updateParams({ page: page + 1 })}>
                        Next <i className="bi bi-chevron-right"></i>
                      </button>
                    </div>
                  )}
                </>
              ) : !loading && (
                <div className="no-results">
                  <i className="bi bi-search"></i>
                  <h3>No providers found</h3>
                  <p>Try adjusting your search or filter criteria</p>
                  <button type="button" className="btn-reset-all" onClick={handleResetFilters}>
                    Clear All Filters
                  </button>
                </div>
              )}
            </div>
          </div>
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default FindServices;
