import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import MarketplaceLayout from '../../layouts/MarketplaceLayout';
import FilterPanel from '../../components/marketplace/FilterPanel';
import ProviderCard from '../../components/marketplace/ProviderCard';
import { serviceCategories, mockProviders, barangays } from '../../data/mockData';
import './FindServices.css';

const FindServices = () => {
  const [searchParams] = useSearchParams();
  const [searchTerm, setSearchTerm] = useState(searchParams.get('q') || '');
  const [selectedCategory, setSelectedCategory] = useState(searchParams.get('category') || '');
  const [selectedBarangay, setSelectedBarangay] = useState('');
  const [sortBy, setSortBy] = useState('rating');
  const [selectedRatings, setSelectedRatings] = useState([]);
  const [verifiedOnly, setVerifiedOnly] = useState(false);
  const [availableToday, setAvailableToday] = useState(false);
  const [priceRange, setPriceRange] = useState('');

  // Transform providers to match ProviderCard expected format
  const transformedProviders = mockProviders.map(provider => ({
    ...provider,
    completedJobs: Math.floor(Math.random() * 300) + 50,
    reviewCount: provider.reviews,
    startingPrice: provider.hourlyRate,
    responseTime: '~15 min',
  }));

  const filteredProviders = transformedProviders.filter(provider => {
    const matchesSearch = provider.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
                         provider.services.some(s => s.toLowerCase().includes(searchTerm.toLowerCase()));
    const matchesCategory = !selectedCategory || provider.services.some(s => 
      s.toLowerCase().includes(selectedCategory.toLowerCase())
    );
    const matchesBarangay = !selectedBarangay || provider.location.includes(selectedBarangay);
    const matchesVerified = !verifiedOnly || provider.verified;
    const matchesRating = selectedRatings.length === 0 || 
      selectedRatings.some(rating => provider.rating >= rating);
    const matchesPrice = !priceRange || checkPriceRange(provider.startingPrice, priceRange);
    
    return matchesSearch && matchesCategory && matchesBarangay && matchesVerified && matchesRating && matchesPrice;
  });

  const checkPriceRange = (price, range) => {
    switch(range) {
      case 'under-500': return price < 500;
      case '500-1000': return price >= 500 && price <= 1000;
      case '1000-2000': return price >= 1000 && price <= 2000;
      case 'over-2000': return price > 2000;
      default: return true;
    }
  };

  const sortedProviders = [...filteredProviders].sort((a, b) => {
    switch (sortBy) {
      case 'rating':
        return b.rating - a.rating;
      case 'price-low':
        return a.startingPrice - b.startingPrice;
      case 'price-high':
        return b.startingPrice - a.startingPrice;
      case 'reviews':
        return b.reviewCount - a.reviewCount;
      default:
        return 0;
    }
  });

  // Filter configuration for FilterPanel
  const filters = {
    categories: serviceCategories.map(cat => ({
      id: cat.id,
      name: cat.name,
      selected: selectedCategory === cat.name,
      count: transformedProviders.filter(p => 
        p.services.some(s => s.toLowerCase().includes(cat.name.toLowerCase()))
      ).length
    })),
    priceRanges: [
      { id: 'under-500', label: 'Under ₱500', selected: priceRange === 'under-500' },
      { id: '500-1000', label: '₱500 - ₱1,000', selected: priceRange === '500-1000' },
      { id: '1000-2000', label: '₱1,000 - ₱2,000', selected: priceRange === '1000-2000' },
      { id: 'over-2000', label: 'Over ₱2,000', selected: priceRange === 'over-2000' },
    ],
    rating: selectedRatings,
    verifiedOnly,
    availableToday,
  };

  const handleFilterChange = (type, value) => {
    switch(type) {
      case 'category':
        const category = serviceCategories.find(c => c.id === value);
        setSelectedCategory(selectedCategory === category?.name ? '' : category?.name || '');
        break;
      case 'price':
        setPriceRange(priceRange === value ? '' : value);
        break;
      case 'rating':
        setSelectedRatings(prev => 
          prev.includes(value) ? prev.filter(r => r !== value) : [...prev, value]
        );
        break;
      case 'verified':
        setVerifiedOnly(value);
        break;
      case 'availability':
        setAvailableToday(value);
        break;
      default:
        break;
    }
  };

  const handleResetFilters = () => {
    setSelectedCategory('');
    setSelectedBarangay('');
    setSearchTerm('');
    setSelectedRatings([]);
    setVerifiedOnly(false);
    setAvailableToday(false);
    setPriceRange('');
  };

  return (
    <MarketplaceLayout showSearch={false}>
      <div className="find-services-page">
        <div className="marketplace-container">
          {/* Page Header */}
          <div className="page-header-marketplace">
            <h1>Find Services</h1>
            <p>Browse and book trusted service providers in your community</p>
          </div>

          {/* Search and Sort Bar */}
          <div className="search-sort-bar">
            <div className="search-box-large">
              <i className="bi bi-search"></i>
              <input
                type="text"
                placeholder="Search for services or providers..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
              />
            </div>
            <select
              className="sort-select"
              value={sortBy}
              onChange={(e) => setSortBy(e.target.value)}
            >
              <option value="rating">Highest Rated</option>
              <option value="reviews">Most Reviews</option>
              <option value="price-low">Price: Low to High</option>
              <option value="price-high">Price: High to Low</option>
            </select>
          </div>

          {/* Category Chips */}
          <div className="category-chips">
            {serviceCategories.map((category) => (
              <button
                key={category.id}
                className={`category-chip ${selectedCategory === category.name ? 'active' : ''}`}
                onClick={() => handleFilterChange('category', category.id)}
              >
                <i className={category.icon}></i>
                <span>{category.name}</span>
              </button>
            ))}
          </div>

          {/* Two Column Layout */}
          <div className="two-column-layout">
            {/* Left: Filter Panel */}
            <aside className="filter-sidebar">
              <FilterPanel
                filters={filters}
                onFilterChange={handleFilterChange}
                onReset={handleResetFilters}
              />
            </aside>

            {/* Right: Results */}
            <div className="results-area">
              <div className="results-header">
                <h2>Available Providers</h2>
                <span className="results-count">
                  {sortedProviders.length} {sortedProviders.length === 1 ? 'provider' : 'providers'}
                </span>
              </div>

              {sortedProviders.length > 0 ? (
                <div className="providers-grid-marketplace">
                  {sortedProviders.map((provider) => (
                    <ProviderCard key={provider.id} provider={provider} />
                  ))}
                </div>
              ) : (
                <div className="no-results">
                  <i className="bi bi-search"></i>
                  <h3>No providers found</h3>
                  <p>Try adjusting your search or filter criteria</p>
                  <button className="btn-reset-all" onClick={handleResetFilters}>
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
