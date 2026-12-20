import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderCard from '../../../components/marketplace/ProviderCard';
import { useServiceCategories } from '../../../hooks/useServiceCategories';
import { useProviderSearch } from '../../../hooks/useProviderSearch';
import { useBarangays } from '../../../hooks/useBarangays';
import './FindServices.css';

const PRICE_RANGES = [
  { id: 'under-500', label: 'Under ₱500', max: 499.99 },
  { id: '500-1000', label: '₱500 – ₱1,000', min: 500, max: 1000 },
  { id: '1000-2000', label: '₱1,000 – ₱2,000', min: 1000, max: 2000 },
  { id: 'over-2000', label: 'Over ₱2,000', min: 2000.01 },
];

const RATINGS = [
  { value: 4, label: '4 stars & up' },
  { value: 3, label: '3 stars & up' },
];

const SORTS = [
  { id: 'rating', label: 'Highest rated' },
  { id: 'reviews', label: 'Most reviews' },
  { id: 'price-low', label: 'Price: low to high' },
  { id: 'price-high', label: 'Price: high to low' },
  { id: 'newest', label: 'Newest' },
];

const PER_PAGE = 12;

/** One group of radio buttons in the filter panel, with "Any" first. */
const RadioGroup = ({ legend, name, options, value, onChange }) => (
  <fieldset className="rf-group">
    <legend>{legend}</legend>
    {[{ id: '', label: 'Any' }, ...options].map((option) => (
      <label key={option.id} className="rf-radio">
        <input type="radio" name={name} checked={value === option.id} onChange={() => onChange(option.id)} />
        <span>{option.label}</span>
      </label>
    ))}
  </fieldset>
);

/**
 * Find a provider: one page for searching and browsing (the old provider directory sends people here).
 * Every filter lives in the URL (?q=&category=&barangay=&price=&rating=&sort=&page=), so links from the
 * home page work and the browser's Back button restores the search.
 */
const FindServices = () => {
  const [searchParams, setSearchParams] = useSearchParams();
  const q = searchParams.get('q') || '';
  const category = searchParams.get('category') || '';
  const barangay = searchParams.get('barangay') || '';
  const priceRange = searchParams.get('price') || '';
  // Older links may carry several ratings ("4,5"): the lowest one is the floor.
  const ratingValues = (searchParams.get('rating') || '').split(',').filter(Boolean).map(Number).filter(Boolean);
  const rating = ratingValues.length ? Math.min(...ratingValues) : '';
  const sortBy = searchParams.get('sort') || 'rating';
  const page = Number(searchParams.get('page')) || 1;

  const [searchInput, setSearchInput] = useState(q);
  const [filtersOpen, setFiltersOpen] = useState(false);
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
  const { providers, meta, summary, loading, error } = useProviderSearch({
    q,
    category,
    barangay,
    min_price: price?.min,
    max_price: price?.max,
    min_rating: rating,
    sort: sortBy,
    page,
    per_page: PER_PAGE,
  });

  const clearAll = () => {
    setSearchInput('');
    setSearchParams({});
  };

  // What's narrowing the results, each removable on its own.
  const active = [
    q && { key: 'q', label: `“${q}”`, clear: () => { setSearchInput(''); updateParams({ q: '' }); } },
    category && { key: 'category', label: categories.find((c) => c.slug === category)?.name ?? category, clear: () => updateParams({ category: '' }) },
    barangay && { key: 'barangay', label: barangays.find((b) => String(b.id) === barangay)?.name ?? 'Barangay', clear: () => updateParams({ barangay: '' }) },
    price && { key: 'price', label: price.label, clear: () => updateParams({ price: '' }) },
    rating && { key: 'rating', label: `${rating}+ stars`, clear: () => updateParams({ rating: '' }) },
  ].filter(Boolean);
  const panelFilters = (price ? 1 : 0) + (rating ? 1 : 0);

  const total = meta?.total ?? 0;
  const lastPage = meta?.last_page ?? 1;

  return (
    <MarketplaceLayout>
      <div className="rx-page rf-page">
        <div className="marketplace-container">
          <div className="rx-head">
            <div>
              <h1>Find Services</h1>
              <p>
                Every provider here was approved by LingkodHub after an ID check
                {summary?.totalProviders ? ` · ${summary.totalProviders} provider${summary.totalProviders === 1 ? '' : 's'} in ${summary.barangaysCovered} barangay${summary.barangaysCovered === 1 ? '' : 's'}` : ''}.
              </p>
            </div>
          </div>

          <div className="rf-toolbar" role="search">
            <div className="rx-search">
              <i className="bi bi-search" aria-hidden="true"></i>
              <input
                type="search"
                aria-label="Search services or providers"
                placeholder="Search a service or provider, e.g. “faucet”"
                value={searchInput}
                onChange={(e) => setSearchInput(e.target.value)}
              />
            </div>
            <select className="rx-select rf-barangay" aria-label="Barangay" value={barangay} onChange={(e) => updateParams({ barangay: e.target.value })}>
              <option value="">All barangays</option>
              {barangays.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </select>
            <select className="rx-select rf-sort" aria-label="Sort by" value={sortBy} onChange={(e) => updateParams({ sort: e.target.value === 'rating' ? '' : e.target.value })}>
              {SORTS.map((s) => <option key={s.id} value={s.id}>Sort: {s.label}</option>)}
            </select>
          </div>

          <div className="rf-cats" role="group" aria-label="Category">
            <button type="button" className={`rf-cat ${!category ? 'is-active' : ''}`} aria-pressed={!category} onClick={() => updateParams({ category: '' })}>
              <i className="bi bi-grid" aria-hidden="true"></i>All services
            </button>
            {categories.map((cat) => (
              <button
                key={cat.id}
                type="button"
                className={`rf-cat ${category === cat.slug ? 'is-active' : ''}`}
                aria-pressed={category === cat.slug}
                onClick={() => updateParams({ category: category === cat.slug ? '' : cat.slug })}
              >
                <i className={`bi ${cat.icon}`} aria-hidden="true"></i>{cat.name}
              </button>
            ))}
          </div>

          <div className="rf-layout">
            <aside className={`rx-card rf-filters ${filtersOpen ? 'is-open' : ''}`} aria-label="Filters">
              <div className="rf-filters-head">
                <h2>Filters</h2>
                {panelFilters > 0 && (
                  <button type="button" className="rf-text-btn" onClick={() => updateParams({ price: '', rating: '' })}>Reset</button>
                )}
              </div>
              <RadioGroup legend="Price" name="price" options={PRICE_RANGES} value={priceRange} onChange={(id) => updateParams({ price: id })} />
              <RadioGroup
                legend="Rating" name="rating"
                options={RATINGS.map((r) => ({ id: String(r.value), label: r.label }))}
                value={rating ? String(rating) : ''}
                onChange={(id) => updateParams({ rating: id })}
              />
              <p className="rf-filters-note"><i className="bi bi-info-circle" aria-hidden="true"></i>Prices are each provider's starting price for the work. Inspection-first repairs are quoted on site.</p>
            </aside>

            <div className="rf-results" aria-busy={loading}>
              <div className="rf-results-head">
                <h2 id="rf-results-title" aria-live="polite">
                  {loading && !providers.length ? 'Searching…' : `${total} provider${total === 1 ? '' : 's'}`}
                </h2>
                <button type="button" className="rx-btn rx-btn-secondary rx-btn-sm rf-filter-toggle" aria-expanded={filtersOpen} onClick={() => setFiltersOpen((v) => !v)}>
                  <i className="bi bi-sliders" aria-hidden="true"></i>Filters{panelFilters > 0 && <span className="rx-count">{panelFilters}</span>}
                </button>
              </div>

              {active.length > 0 && (
                <ul className="rf-active" aria-label="Active filters">
                  {active.map((f) => (
                    <li key={f.key}>
                      <button type="button" onClick={f.clear} aria-label={`Remove filter ${f.label}`}>
                        {f.label}<i className="bi bi-x" aria-hidden="true"></i>
                      </button>
                    </li>
                  ))}
                  {active.length > 1 && <li><button type="button" className="rf-text-btn" onClick={clearAll}>Clear all</button></li>}
                </ul>
              )}

              {error ? (
                <div className="rx-card rx-empty">
                  <div className="rx-empty-icon"><i className="bi bi-exclamation-triangle" aria-hidden="true"></i></div>
                  <h3>Couldn't load providers</h3>
                  <p>{error}</p>
                </div>
              ) : providers.length > 0 ? (
                <>
                  <div className="rf-grid" style={{ opacity: loading ? 0.6 : 1 }}>
                    {providers.map((provider) => <ProviderCard key={provider.id} provider={provider} />)}
                  </div>
                  {lastPage > 1 && (
                    <nav className="rx-pager" aria-label="Pages">
                      <button type="button" className="rx-btn rx-btn-secondary rx-btn-sm" disabled={page <= 1} onClick={() => updateParams({ page: page - 1 })}>
                        <i className="bi bi-chevron-left" aria-hidden="true"></i>Previous
                      </button>
                      <span>Page {page} of {lastPage}</span>
                      <button type="button" className="rx-btn rx-btn-secondary rx-btn-sm" disabled={page >= lastPage} onClick={() => updateParams({ page: page + 1 })}>
                        Next<i className="bi bi-chevron-right" aria-hidden="true"></i>
                      </button>
                    </nav>
                  )}
                </>
              ) : !loading && (
                <div className="rx-card rx-empty">
                  <div className="rx-empty-icon"><i className="bi bi-search" aria-hidden="true"></i></div>
                  <h3>No providers match</h3>
                  <p>{active.length ? 'Try removing a filter or searching another word.' : 'No providers are available yet. Check back soon.'}</p>
                  {active.length > 0 && <button type="button" className="rx-btn rx-btn-secondary" onClick={clearAll}>Clear all filters</button>}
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
