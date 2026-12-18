// Helpers for showing providers from the /api/providers endpoints.

export const peso = (value) =>
  value === null || value === undefined
    ? '—'
    : `₱${Number(value).toLocaleString('en-PH', { maximumFractionDigits: 2 })}`;

/** " / aircon" after a price for services priced per unit; '' for a job priced as a whole. */
export const perUnit = (item) => (item?.priceUnit ? ` / ${item.priceUnit}` : '');

/** "1 aircon", "3 aircons" (item has priceUnit and priceUnitPlural, from a service or a booking). */
export const quantityText = (quantity, item) =>
  `${quantity} ${Number(quantity) === 1 ? item.priceUnit : item.priceUnitPlural}`;

/** Prices are for the work; parts and materials are agreed during the job (see components/bookings/PriceChange). */
export const PRICE_NOTE =
  'Prices cover the work only. If parts or materials are needed, the provider asks you to approve the added cost first.';
export const PROVIDER_PRICE_NOTE =
  'Set the price for your work only. If a job needs parts or materials, propose the added cost during the job; the resident approves it before paying.';

export const initials = (name = '') =>
  name.split(' ').filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();

export const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

/** "13:30" -> "1:30 PM" */
export const formatTime = (time) => {
  const [hours, minutes] = time.split(':').map(Number);
  const suffix = hours >= 12 ? 'PM' : 'AM';
  return `${((hours + 11) % 12) + 1}:${String(minutes).padStart(2, '0')} ${suffix}`;
};

export const formatRating = (rating) => (rating > 0 ? Number(rating).toFixed(1) : 'New');

/**
 * The state the Book Service page expects (it still uses its own sample data until bookings are built).
 * `service` is one of the provider's services from the profile endpoint, or null to choose later.
 */
export const toBookingState = (provider, service = null) => ({
  provider: {
    id: provider.id,
    name: provider.businessName,
    owner: provider.ownerName,
    avatar: provider.photo,
    verified: provider.isVerified,
    rating: provider.averageRating,
    reviews: provider.totalReviews,
    completedJobs: provider.completedJobs,
  },
  service: service && {
    id: service.id,
    name: service.name,
    category: service.category,
    icon: service.categoryIcon ? `bi ${service.categoryIcon}` : 'bi bi-tools',
    providerPrice: service.price,
    averagePrice: service.averagePrice ?? service.basePrice,
    minimumPrice: service.minPrice,
    maximumPrice: service.maxPrice,
    estimatedDuration: service.estimatedDuration,
    description: service.description,
    pricingLabel: service.price > service.maxPrice
      ? 'Above Market'
      : service.price > (service.averagePrice ?? service.basePrice) ? 'Premium Pricing' : 'Fair Pricing',
  },
});
