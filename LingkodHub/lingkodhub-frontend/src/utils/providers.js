// Helpers for showing providers from the /api/providers endpoints.

export const peso = (value) =>
  value === null || value === undefined
    ? '—'
    : `₱${Number(value).toLocaleString('en-PH', { maximumFractionDigits: 2 })}`;

/** " / aircon" after a price for services priced per unit; '' for a job priced as a whole. */
export const perUnit = (item) => (item?.priceUnit ? ` / ${item.priceUnit}` : '');

/**
 * Repairs whose cause is unknown until someone looks (pricing 'quote'): the provider's price is an inspection
 * fee, and the repair is quoted on site. The fee counts toward the repair if the resident accepts the quote.
 */
export const isQuote = (item) => item?.pricing === 'quote';

/** What follows a price: " / aircon", " inspection", or ''. */
export const priceSuffix = (item) => (isQuote(item) ? ' inspection' : perUnit(item));

/** The range a provider's price must be in: the inspection fee range for quoted repairs. */
export const priceRange = (item) =>
  isQuote(item) ? [item.inspectionMinPrice, item.inspectionMaxPrice] : [item.minPrice, item.maxPrice];

export const QUOTE_NOTE =
  'You pay the inspection fee for the visit. After checking, the provider quotes the repair, and nothing more is charged unless you accept it. If you accept, the fee counts toward the repair.';
export const PROVIDER_QUOTE_NOTE =
  'Repairs marked "inspection" are quoted on site: set your inspection fee, then send a quote for the whole repair after checking (the fee counts toward it). If the resident declines, they pay the fee only.';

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
    pricing: service.pricing,
    inspectionMinPrice: service.inspectionMinPrice,
    inspectionMaxPrice: service.inspectionMaxPrice,
    pricingLabel: service.price > priceRange(service)[1]
      ? 'Above Market'
      : service.price > (service.averagePrice ?? service.basePrice) ? 'Premium Pricing' : 'Fair Pricing',
  },
});
