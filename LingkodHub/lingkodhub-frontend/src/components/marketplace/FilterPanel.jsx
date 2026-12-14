import { useState } from 'react';
import './FilterPanel.css';

const FilterPanel = ({ filters, onFilterChange, onReset }) => {
  const [expandedSections, setExpandedSections] = useState(['categories']);

  const toggleSection = (section) => {
    setExpandedSections(prev =>
      prev.includes(section)
        ? prev.filter(s => s !== section)
        : [...prev, section]
    );
  };

  return (
    <div className="filter-panel">
      <div className="filter-header">
        <h3>Filters</h3>
        <button onClick={onReset} className="btn-reset">
          Reset
        </button>
      </div>

      {/* Service Categories */}
      <div className="filter-section">
        <button
          className="filter-section-header"
          onClick={() => toggleSection('categories')}
        >
          <span>Service Categories</span>
          <i className={`bi bi-chevron-${expandedSections.includes('categories') ? 'up' : 'down'}`}></i>
        </button>
        {expandedSections.includes('categories') && (
          <div className="filter-section-body">
            {filters.categories?.map((category) => (
              <label key={category.id} className="filter-checkbox">
                <input
                  type="checkbox"
                  checked={category.selected}
                  onChange={() => onFilterChange('category', category.id)}
                />
                <span>{category.name}</span>
                {category.count > 0 && <span className="filter-count">{category.count}</span>}
              </label>
            ))}
          </div>
        )}
      </div>

      {/* Price Range */}
      <div className="filter-section">
        <button
          className="filter-section-header"
          onClick={() => toggleSection('price')}
        >
          <span>Price Range</span>
          <i className={`bi bi-chevron-${expandedSections.includes('price') ? 'up' : 'down'}`}></i>
        </button>
        {expandedSections.includes('price') && (
          <div className="filter-section-body">
            {filters.priceRanges?.map((range) => (
              <label key={range.id} className="filter-checkbox">
                <input
                  type="radio"
                  name="priceRange"
                  checked={range.selected}
                  onChange={() => onFilterChange('price', range.id)}
                />
                <span>{range.label}</span>
              </label>
            ))}
          </div>
        )}
      </div>

      {/* Rating */}
      <div className="filter-section">
        <button
          className="filter-section-header"
          onClick={() => toggleSection('rating')}
        >
          <span>Rating</span>
          <i className={`bi bi-chevron-${expandedSections.includes('rating') ? 'up' : 'down'}`}></i>
        </button>
        {expandedSections.includes('rating') && (
          <div className="filter-section-body">
            {[5, 4, 3].map((rating) => (
              <label key={rating} className="filter-checkbox">
                <input
                  type="checkbox"
                  checked={filters.rating?.includes(rating)}
                  onChange={() => onFilterChange('rating', rating)}
                />
                <span className="rating-label">
                  {[...Array(rating)].map((_, i) => (
                    <i key={i} className="bi bi-star-fill"></i>
                  ))}
                  <span className="rating-text">& Up</span>
                </span>
              </label>
            ))}
          </div>
        )}
      </div>

      {/* Verified Providers (only shown when the page supports it) */}
      {filters.verifiedOnly !== undefined && (
      <div className="filter-section">
        <label className="filter-checkbox">
          <input
            type="checkbox"
            checked={filters.verifiedOnly}
            onChange={() => onFilterChange('verified', !filters.verifiedOnly)}
          />
          <span className="verified-label">
            <i className="bi bi-patch-check-fill"></i>
            Verified Providers Only
          </span>
        </label>
      </div>
      )}

      {/* Availability (only shown when the page supports it) */}
      {filters.availableToday !== undefined && (
      <div className="filter-section">
        <label className="filter-checkbox">
          <input
            type="checkbox"
            checked={filters.availableToday}
            onChange={() => onFilterChange('availability', !filters.availableToday)}
          />
          <span className="available-label">
            <i className="bi bi-calendar-check"></i>
            Available Today
          </span>
        </label>
      </div>
      )}
    </div>
  );
};

export default FilterPanel;
