import { useEffect, useState } from 'react';
import { useNavigate, useLocation, Link } from 'react-router-dom';
import MarketplaceLayout from '../../../layouts/MarketplaceLayout';
import ProviderAvatar from '../../../components/marketplace/ProviderAvatar';
import TimeSlotPicker from '../../../components/bookings/TimeSlotPicker';
import api, { getErrorMessage } from '../../../api/client';
import { useAuth } from '../../../hooks/useAuth';
import { useBarangays } from '../../../hooks/useBarangays';
import { DAVAO_CITY } from '../../../data/davaoCity';
import {
  PRICE_NOTE, QUOTE_NOTE, formatRating, isQuote, perUnit, peso, priceRange, priceSuffix, quantityText,
} from '../../../utils/providers';
import {
  PAYMENT_METHODS, formatBookingDate, formatBookingTime, formatMinutes, paymentLabel, todayInDavao,
} from '../../../utils/bookings';
import './BookService.css';

const MAX_IMAGES = 5;
const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

// Server field -> [form field, step it is on]
const SERVER_FIELDS = {
  provider_service_id: ['service', 1],
  quantity: ['quantity', 1],
  booking_date: ['preferredDate', 2],
  booking_time: ['preferredTime', 2],
  address: ['street', 2],
  barangay: ['barangay', 2],
  notes: ['problemDescription', 2],
  payment_method: ['paymentMethod', 2],
  images: ['images', 2],
};

const pricingLabelFor = (service) => {
  if (isQuote(service)) return 'Inspection First';
  const average = service.averagePrice ?? service.basePrice;
  if (service.price > service.maxPrice) return 'Above Market';
  if (service.price < average) return 'Budget Friendly';
  if (service.price > average) return 'Premium Pricing';
  return 'Fair Pricing';
};

const PRICING_BADGES = {
  'Fair Pricing': { color: '#2563eb', bg: 'rgba(37, 99, 235, 0.1)', icon: 'bi-check-circle-fill' },
  'Premium Pricing': { color: '#8b5cf6', bg: 'rgba(139, 92, 246, 0.1)', icon: 'bi-star-fill' },
  'Budget Friendly': { color: '#10b981', bg: 'rgba(16, 185, 129, 0.1)', icon: 'bi-piggy-bank-fill' },
  'Above Market': { color: '#d97706', bg: 'rgba(217, 119, 6, 0.1)', icon: 'bi-exclamation-triangle-fill' },
  'Inspection First': { color: '#0e7490', bg: 'rgba(8, 145, 178, 0.1)', icon: 'bi-search' },
};

const BookService = () => {
  const navigate = useNavigate();
  // Booking waits for a confirmed email (the API refuses it before that; the yellow bar above offers a new link).
  const { user } = useAuth();
  const unconfirmed = user?.emailVerified === false;
  const location = useLocation();
  const providerId = location.state?.provider?.id;
  const initialServiceId = location.state?.service?.id ?? null;

  const [provider, setProvider] = useState(null);
  const [loadError, setLoadError] = useState('');
  const [selectedServiceId, setSelectedServiceId] = useState(initialServiceId);
  // How many units (aircons, outlets, ...) for services priced per unit; always 1 for a job priced as a whole.
  const [quantity, setQuantity] = useState(1);

  const [currentStep, setCurrentStep] = useState(1);
  const [loading, setLoading] = useState(false);
  const [errors, setErrors] = useState({});
  const [submitError, setSubmitError] = useState('');
  const [createdBooking, setCreatedBooking] = useState(null);
  const barangays = useBarangays();

  const [bookingData, setBookingData] = useState({
    preferredDate: '',
    preferredTime: '',
    houseNo: '',
    street: '',
    barangay: '',
    city: DAVAO_CITY,
    problemDescription: '',
    paymentMethod: 'cash',
    images: [],
    imagePreviews: [],
  });

  // Load the provider's current services and prices (never trust what was passed in the link).
  useEffect(() => {
    if (!providerId) return undefined;
    let cancelled = false;
    api.get(`/providers/${providerId}`)
      .then(({ data }) => {
        if (cancelled) return;
        setProvider(data.data);
        setSelectedServiceId((current) => (data.data.services.some((s) => s.id === current) ? current : data.data.services[0]?.id ?? null));
      })
      .catch((err) => {
        if (!cancelled) {
          setLoadError(err.response?.status === 404
            ? 'This provider is not accepting bookings right now.'
            : getErrorMessage(err, 'Could not load this provider.'));
        }
      });
    return () => { cancelled = true; };
  }, [providerId]);

  // Start the address from the resident's profile (only if nothing was typed yet). The barangay is only
  // filled in when this provider serves it.
  const [savedAddress, setSavedAddress] = useState(null);
  useEffect(() => {
    if (!provider) return undefined;
    let cancelled = false;
    api.get('/resident/profile')
      .then(({ data }) => {
        if (cancelled) return;
        const home = data.data;
        const served = (provider.serviceAreas ?? []).includes(home.barangay);
        setBookingData((prev) => (prev.houseNo || prev.street || prev.barangay ? prev : {
          ...prev,
          houseNo: home.houseNo ?? '',
          street: home.street ?? '',
          barangay: served ? home.barangay : '',
        }));
        setSavedAddress({ barangay: home.barangay, served });
      })
      .catch(() => {}); // the resident can still type the address
    return () => { cancelled = true; };
  }, [provider]);

  // Platform fee and which ways to pay are open (GCash/Maya only once LingkodHub's account is set up).
  const [paymentOptions, setPaymentOptions] = useState(null);
  useEffect(() => {
    let cancelled = false;
    api.get('/payment-options')
      .then(({ data }) => { if (!cancelled) setPaymentOptions(data.data); })
      .catch(() => {}); // the form still works with cash; the server checks the method anyway
    return () => { cancelled = true; };
  }, []);
  const platformFee = paymentOptions?.platformFee ?? 0;
  const methodEnabled = (id) => id === 'cash' || !!paymentOptions?.methods.find((m) => m.method === id)?.enabled;

  const selected = provider?.services.find((s) => s.id === selectedServiceId) ?? null;
  const service = selected && {
    ...selected,
    icon: selected.categoryIcon || 'bi-tools',
    providerPrice: selected.price,
    averagePrice: selected.averagePrice ?? (isQuote(selected) ? selected.inspectionMinPrice : selected.basePrice),
    pricingLabel: pricingLabelFor(selected),
  };
  // Quoted repairs: the price is an inspection fee; the repair is quoted on site.
  const quote = isQuote(service);
  const aboveRange = !!service && service.providerPrice > priceRange(service)[1];
  const perUnitService = !!service?.priceUnit;
  const units = perUnitService ? quantity : 1;
  const subtotal = service ? Math.round(service.providerPrice * units * 100) / 100 : 0;
  // How long the job can take (it blocks the provider that long): the provider's usual time if they set one,
  // otherwise the catalogue estimate; longer for more units.
  const per = perUnitService ? ` per ${service.priceUnit}` : '';
  const usualTime = service?.usualTime ? `About ${service.usualTime}${per} with this provider` : `${service?.estimatedDuration}${per}`;
  const durationText = !service ? '' : perUnitService && units > 1
    ? `Up to ${formatMinutes(service.durationMinutes * units)} (${service.usualTime ? `about ${service.usualTime}` : service.estimatedDuration}${per})`
    : usualTime;

  const changeQuantity = (value) => {
    const max = service?.maxQuantity ?? 1;
    const next = Math.min(max, Math.max(1, Math.floor(Number(value)) || 1));
    setQuantity(next);
    // More units take longer, so a time chosen before may no longer fit: choose again.
    if (next !== quantity) setBookingData((prev) => ({ ...prev, preferredTime: '' }));
    setErrors((prev) => ({ ...prev, quantity: '' }));
  };

  const handleChange = (e) => {
    const { name, value } = e.target;

    if (name === 'barangay') {
      setBookingData((prev) => ({ ...prev, barangay: value }));
    } else if (name === 'preferredDate') {
      // Times depend on the day: choose again.
      setBookingData((prev) => ({ ...prev, preferredDate: value, preferredTime: '' }));
    } else {
      setBookingData((prev) => ({ ...prev, [name]: value }));
    }

    if (errors[name]) {
      setErrors((prev) => ({ ...prev, [name]: '' }));
    }
  };

  const chooseTime = (time) => {
    setBookingData((prev) => ({ ...prev, preferredTime: time }));
    setErrors((prev) => ({ ...prev, preferredTime: '' }));
  };

  // Only the barangays this provider serves can be chosen (the server checks it too).
  const serviceAreas = provider?.serviceAreas ?? [];
  const barangayOptions = barangays.filter((b) => serviceAreas.includes(b.name));
  const district = barangays.find((b) => b.name === bookingData.barangay)?.district ?? '';

  const handleImageUpload = (e) => {
    const files = Array.from(e.target.files);
    e.target.value = '';

    if (bookingData.images.length + files.length > MAX_IMAGES) {
      setErrors((prev) => ({ ...prev, images: `You can attach up to ${MAX_IMAGES} photos.` }));
      return;
    }
    if (files.some((file) => file.size > MAX_IMAGE_BYTES)) {
      setErrors((prev) => ({ ...prev, images: 'Each photo must be 5 MB or smaller.' }));
      return;
    }

    setBookingData((prev) => ({
      ...prev,
      images: [...prev.images, ...files],
      imagePreviews: [...prev.imagePreviews, ...files.map((file) => URL.createObjectURL(file))],
    }));
    setErrors((prev) => ({ ...prev, images: '' }));
  };

  const removeImage = (index) => {
    URL.revokeObjectURL(bookingData.imagePreviews[index]);
    setBookingData((prev) => ({
      ...prev,
      images: prev.images.filter((_, i) => i !== index),
      imagePreviews: prev.imagePreviews.filter((_, i) => i !== index),
    }));
  };

  const validateStep2 = () => {
    const newErrors = {};

    if (!bookingData.preferredDate) newErrors.preferredDate = 'Preferred date is required';
    else if (bookingData.preferredDate < todayInDavao()) newErrors.preferredDate = 'Please choose today or a later date';
    if (!bookingData.preferredTime) newErrors.preferredTime = 'Preferred time is required';
    if (!bookingData.houseNo.trim()) newErrors.houseNo = 'House number is required';
    if (!bookingData.street.trim()) newErrors.street = 'Street is required';
    if (!bookingData.barangay) newErrors.barangay = 'Barangay is required';
    if (!bookingData.problemDescription.trim()) newErrors.problemDescription = 'Problem description is required';

    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const handleNext = () => {
    if (currentStep === 1 && !service) {
      setErrors({ service: 'Please choose a service' });
      return;
    }
    if (currentStep === 2 && !validateStep2()) {
      return;
    }
    setCurrentStep((prev) => prev + 1);
    window.scrollTo(0, 0);
  };

  const handleBack = () => {
    setCurrentStep((prev) => prev - 1);
    window.scrollTo(0, 0);
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (currentStep !== 3 || loading) return;

    const form = new FormData();
    form.append('provider_service_id', service.id);
    if (perUnitService) form.append('quantity', String(units));
    form.append('booking_date', bookingData.preferredDate);
    form.append('booking_time', bookingData.preferredTime);
    form.append('address', `${bookingData.houseNo.trim()} ${bookingData.street.trim()}`);
    form.append('barangay', bookingData.barangay);
    form.append('notes', bookingData.problemDescription.trim());
    form.append('payment_method', bookingData.paymentMethod);
    bookingData.images.forEach((file) => form.append('images[]', file));

    setLoading(true);
    setSubmitError('');
    try {
      const { data } = await api.post('/bookings', form);
      setCreatedBooking(data.data);
      window.scrollTo(0, 0);
    } catch (err) {
      const fieldErrors = err.response?.status === 422 ? err.response.data?.errors : null;
      if (fieldErrors) {
        const mapped = {};
        let firstStep = 3;
        Object.entries(fieldErrors).forEach(([key, messages]) => {
          const [field, step] = SERVER_FIELDS[key.split('.')[0]] ?? [null, 3];
          if (field && !mapped[field]) mapped[field] = messages[0];
          firstStep = Math.min(firstStep, step);
        });
        setErrors(mapped);
        setCurrentStep(firstStep);
        setSubmitError(firstStep === 3 ? getErrorMessage(err) : '');
      } else {
        setSubmitError(getErrorMessage(err, 'Could not send your booking. Please try again.'));
      }
    } finally {
      setLoading(false);
    }
  };

  if (!providerId || loadError || (provider && provider.services.length === 0)) {
    return (
      <MarketplaceLayout>
        <div className="booking-success-container">
          <div className="booking-success-card">
            <div className="success-icon-large" style={{ color: '#94a3b8' }}>
              <i className="bi bi-search"></i>
            </div>
            <h1 className="success-title">{loadError ? 'Provider unavailable' : 'Choose a provider first'}</h1>
            <p className="success-subtitle">
              {loadError || 'Find a provider and press "Book Now" on the service you need.'}
            </p>
            <div className="success-actions">
              <button type="button" className="btn btn-primary btn-lg" onClick={() => navigate('/resident/find-services')}>
                <i className="bi bi-search me-2"></i>
                Find Services
              </button>
            </div>
          </div>
        </div>
      </MarketplaceLayout>
    );
  }

  if (!provider) {
    return (
      <MarketplaceLayout>
        <div className="booking-page">
          <div className="marketplace-container">
            <p style={{ padding: '3rem 0', textAlign: 'center', color: '#64748b' }}>Loading booking form…</p>
          </div>
        </div>
      </MarketplaceLayout>
    );
  }

  if (createdBooking) {
    return (
      <MarketplaceLayout>
        <div className="booking-success-container">
          <div className="booking-success-card">
            <div className="success-icon-large">
              <i className="bi bi-check-circle-fill"></i>
            </div>

            <h1 className="success-title">Booking Request Sent</h1>
            <p className="success-subtitle">
              {createdBooking.reference} · {createdBooking.service.name}
              {createdBooking.quantityLabel && ` (${createdBooking.quantityLabel})`} with {createdBooking.provider.businessName}
              <br />
              {formatBookingDate(createdBooking.date)} at {formatBookingTime(createdBooking.time)} · {peso(createdBooking.totalAmount)}
            </p>

            <div className="status-badge-current">
              <i className="bi bi-clock-history"></i>
              Waiting for the provider to accept
            </div>

            <div className="booking-timeline-success">
              <div className="timeline-item-success completed">
                <div className="timeline-dot"></div>
                <div className="timeline-content">
                  <h4>Booking Submitted</h4>
                  <p>Your request has been sent</p>
                </div>
              </div>
              <div className="timeline-item-success active">
                <div className="timeline-dot"></div>
                <div className="timeline-content">
                  <h4>Waiting for Provider Response</h4>
                  <p>You&apos;ll see their phone number once they accept</p>
                </div>
              </div>
              <div className="timeline-item-success">
                <div className="timeline-dot"></div>
                <div className="timeline-content">
                  <h4>Booking Confirmed</h4>
                  <p>Provider accepts your request</p>
                </div>
              </div>
              <div className="timeline-item-success">
                <div className="timeline-dot"></div>
                <div className="timeline-content">
                  <h4>In Progress</h4>
                  <p>Service is being performed</p>
                </div>
              </div>
              <div className="timeline-item-success">
                <div className="timeline-dot"></div>
                <div className="timeline-content">
                  <h4>Completed</h4>
                  <p>Service finished successfully</p>
                </div>
              </div>
            </div>

            <div className="success-actions">
              <button type="button" className="btn btn-primary btn-lg" onClick={() => navigate(`/resident/bookings/${createdBooking.id}`)}>
                <i className="bi bi-receipt me-2"></i>
                View Booking
              </button>
              <button type="button" className="btn btn-secondary btn-lg" onClick={() => navigate('/resident/bookings')}>
                <i className="bi bi-calendar-check me-2"></i>
                My Bookings
              </button>
            </div>
          </div>
        </div>
      </MarketplaceLayout>
    );
  }

  const steps = [
    { number: 1, label: 'Service Details', icon: 'bi-info-circle' },
    { number: 2, label: 'Booking Details', icon: 'bi-calendar-check' },
    { number: 3, label: 'Review & Confirm', icon: 'bi-check-circle' },
  ];

  const pricingBadge = service ? PRICING_BADGES[service.pricingLabel] : PRICING_BADGES['Fair Pricing'];
  const providerCard = {
    name: provider.businessName,
    rating: formatRating(provider.averageRating),
    reviews: provider.totalReviews,
    verified: provider.isVerified,
    completedJobs: provider.completedJobs,
  };

  return (
    <MarketplaceLayout>
      <div className="booking-page">
        <div className="marketplace-container">
          {/* Breadcrumb */}
          <div className="breadcrumb-nav">
            <i className="bi bi-house-door"></i>
            <i className="bi bi-chevron-right"></i>
            <span className="breadcrumb-link" onClick={() => navigate('/resident/dashboard')}>Home</span>
            <i className="bi bi-chevron-right"></i>
            <Link className="breadcrumb-link" to={`/resident/provider/${provider.id}`}>{provider.businessName}</Link>
            <i className="bi bi-chevron-right"></i>
            <span>Book Service</span>
          </div>

          {/* Page Header */}
          <div className="booking-page-header">
            <button type="button" className="btn-back-header" onClick={() => navigate(-1)}>
              <i className="bi bi-arrow-left"></i>
            </button>
            <div>
              <h1 className="booking-title">Book Service</h1>
              <p className="booking-subtitle">Complete your booking in 3 easy steps</p>
            </div>
          </div>

          {unconfirmed && (
            <div className="bk-email-note" role="note">
              <i className="bi bi-envelope-exclamation" aria-hidden="true"></i>
              <span>You can fill this in now, but you can send the booking only after you confirm your email. Use the yellow bar above to get the link again.</span>
            </div>
          )}

          {/* Progress Steps */}
          <div className="booking-progress-steps">
            {steps.map((step, index) => (
              <div key={step.number}>
                <div className={`progress-step ${currentStep >= step.number ? 'active' : ''} ${currentStep > step.number ? 'completed' : ''}`}>
                  <div className="step-number">
                    {currentStep > step.number ? <i className="bi bi-check"></i> : <i className={step.icon}></i>}
                  </div>
                  <div className="step-label">{step.label}</div>
                </div>
                {index < steps.length - 1 && (
                  <div className={`progress-line ${currentStep > step.number ? 'completed' : ''}`}></div>
                )}
              </div>
            ))}
          </div>

          <div className="booking-layout-grid">
            {/* LEFT COLUMN - Booking Form */}
            <div className="booking-form-column">
              <form id="booking-form" onSubmit={handleSubmit} className="booking-form-card">
                {/* Step 1: Service Details */}
                {currentStep === 1 && (
                  <div className="booking-step">
                    <h3 className="step-title">Service Details</h3>
                    <p className="step-description">Choose the service you need from this provider</p>

                    <div className="provider-info-card-compact">
                      <ProviderAvatar provider={provider} className="provider-avatar-compact" style={{ fontSize: '1rem' }} />
                      <div className="provider-info-details">
                        <div className="provider-name-verified">
                          <h4>{providerCard.name}</h4>
                          {providerCard.verified && <i className="bi bi-patch-check-fill verified-icon-blue"></i>}
                        </div>
                        <div className="provider-meta-compact">
                          <span className="rating-compact">
                            <i className="bi bi-star-fill"></i> {providerCard.rating}
                          </span>
                          <span className="meta-dot">•</span>
                          <span className="jobs-compact">{providerCard.completedJobs} jobs</span>
                        </div>
                      </div>
                    </div>

                    <div style={{ display: 'flex', flexDirection: 'column', gap: '0.625rem', marginBottom: '1rem' }}>
                      {provider.services.map((option) => (
                        <label
                          key={option.id}
                          className="service-info-summary"
                          style={{
                            cursor: 'pointer',
                            margin: 0,
                            borderColor: option.id === selectedServiceId ? '#2563eb' : undefined,
                            boxShadow: option.id === selectedServiceId ? '0 0 0 2px rgba(37, 99, 235, 0.15)' : undefined,
                          }}
                        >
                          <div className="service-summary-row" style={{ justifyContent: 'space-between' }}>
                            <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem' }}>
                              <input
                                type="radio"
                                name="service"
                                checked={option.id === selectedServiceId}
                                onChange={() => {
                                  setSelectedServiceId(option.id);
                                  setQuantity(1);
                                  setBookingData((prev) => ({ ...prev, preferredTime: '' })); // a different job length
                                  setErrors({});
                                }}
                              />
                              <div className="service-icon-compact">
                                <i className={`bi ${option.categoryIcon || 'bi-tools'}`}></i>
                              </div>
                              <div>
                                <div className="service-category-small">{option.category}</div>
                                <h4 className="service-name-compact">{option.name}</h4>
                              </div>
                            </div>
                            <strong style={{ color: '#2563eb', whiteSpace: 'nowrap' }}>
                              {peso(option.price)}
                              {(option.priceUnit || isQuote(option)) && <span className="bk-per-unit">{priceSuffix(option)}</span>}
                            </strong>
                          </div>
                        </label>
                      ))}
                    </div>
                    {errors.service && <div className="invalid-feedback d-block mb-3">{errors.service}</div>}

                    {service && (
                      <div className="service-info-summary">
                        <p className="step-description" style={{ marginBottom: '0.75rem' }}>{service.description}</p>
                        <div className="service-meta-row">
                          <span className="duration-chip">
                            <i className="bi bi-clock"></i> {usualTime}
                          </span>
                          <span className="pricing-chip" style={{ color: pricingBadge.color, background: pricingBadge.bg }}>
                            <i className={`bi ${pricingBadge.icon}`}></i>
                            {service.pricingLabel}
                          </span>
                        </div>

                        {perUnitService && (
                          <div className="bk-qty">
                            <div>
                              <label className="form-label-enhanced" htmlFor="bk-qty-input" style={{ marginBottom: '0.15rem' }}>
                                How many {service.priceUnitPlural}?
                              </label>
                              <div className="bk-qty-hint">
                                {peso(service.providerPrice)} per {service.priceUnit} · up to {service.maxQuantity} per booking
                              </div>
                            </div>
                            <div className="bk-qty-control">
                              <button type="button" onClick={() => changeQuantity(units - 1)} disabled={units <= 1} aria-label={`One ${service.priceUnit} less`}>
                                <i className="bi bi-dash-lg"></i>
                              </button>
                              <input
                                id="bk-qty-input"
                                type="number"
                                inputMode="numeric"
                                min="1"
                                max={service.maxQuantity}
                                value={units}
                                onChange={(e) => changeQuantity(e.target.value)}
                              />
                              <button type="button" onClick={() => changeQuantity(units + 1)} disabled={units >= service.maxQuantity} aria-label={`One more ${service.priceUnit}`}>
                                <i className="bi bi-plus-lg"></i>
                              </button>
                            </div>
                          </div>
                        )}
                        {errors.quantity && <div className="invalid-feedback d-block">{errors.quantity}</div>}

                        <p className="bk-price-note">
                          <i className="bi bi-info-circle"></i> {quote ? QUOTE_NOTE : PRICE_NOTE}
                        </p>
                      </div>
                    )}
                  </div>
                )}

                {/* Step 2: Booking Details */}
                {currentStep === 2 && (
                  <div className="booking-step">
                    <h3 className="step-title">Booking Details</h3>
                    <p className="step-description">Provide booking information and service location</p>

                    <div className="row">
                      <div className="col-md-6 mb-3">
                        <label className="form-label-enhanced" htmlFor="preferredDate">
                          Preferred Date <span className="text-danger">*</span>
                        </label>
                        <input
                          id="preferredDate"
                          type="date"
                          className={`form-input-enhanced ${errors.preferredDate ? 'is-invalid' : ''}`}
                          name="preferredDate"
                          value={bookingData.preferredDate}
                          onChange={handleChange}
                          min={todayInDavao()}
                        />
                        {errors.preferredDate && <div className="invalid-feedback">{errors.preferredDate}</div>}
                      </div>
                      <div className="col-md-6 mb-3">
                        <span className="form-label-enhanced">
                          Preferred Time <span className="text-danger">*</span>
                        </span>
                        <TimeSlotPicker
                          providerId={provider?.id}
                          date={provider ? bookingData.preferredDate : ''}
                          serviceId={service?.id ?? null}
                          quantity={units}
                          value={bookingData.preferredTime}
                          onChange={chooseTime}
                          invalid={!!errors.preferredTime}
                        />
                        {errors.preferredTime && <div className="invalid-feedback d-block">{errors.preferredTime}</div>}
                      </div>
                    </div>

                    <h4 className="section-subtitle">Service Address</h4>
                    {savedAddress && (
                      <p style={{ fontSize: '0.8125rem', color: '#64748b', marginTop: '-0.25rem' }}>
                        <i className="bi bi-house-check me-1"></i>
                        {savedAddress.served
                          ? 'Filled in from your profile. Changes here are for this booking only.'
                          : `Your home barangay (${savedAddress.barangay}) is outside this provider's areas, so choose where the job is.`}
                        {' '}<Link to="/resident/profile">Edit your saved address</Link>
                      </p>
                    )}

                    <div className="row">
                      <div className="col-md-6 mb-3">
                        <label className="form-label-enhanced" htmlFor="houseNo">
                          House No. <span className="text-danger">*</span>
                        </label>
                        <input
                          id="houseNo"
                          type="text"
                          className={`form-input-enhanced ${errors.houseNo ? 'is-invalid' : ''}`}
                          name="houseNo"
                          value={bookingData.houseNo}
                          onChange={handleChange}
                          placeholder="e.g., 123"
                          maxLength={50}
                        />
                        {errors.houseNo && <div className="invalid-feedback">{errors.houseNo}</div>}
                      </div>
                      <div className="col-md-6 mb-3">
                        <label className="form-label-enhanced" htmlFor="street">
                          Street <span className="text-danger">*</span>
                        </label>
                        <input
                          id="street"
                          type="text"
                          className={`form-input-enhanced ${errors.street ? 'is-invalid' : ''}`}
                          name="street"
                          value={bookingData.street}
                          onChange={handleChange}
                          placeholder="e.g., JP Laurel Avenue"
                          maxLength={200}
                        />
                        {errors.street && <div className="invalid-feedback">{errors.street}</div>}
                      </div>
                    </div>

                    <div className="mb-3">
                      <label className="form-label-enhanced" htmlFor="barangay">
                        Barangay <span className="text-danger">*</span>
                      </label>
                      <select
                        id="barangay"
                        className={`form-input-enhanced ${errors.barangay ? 'is-invalid' : ''}`}
                        name="barangay"
                        value={bookingData.barangay}
                        onChange={handleChange}
                      >
                        <option value="">Select barangay</option>
                        {barangayOptions.map((barangay) => (
                          <option key={barangay.name} value={barangay.name}>{barangay.name}</option>
                        ))}
                      </select>
                      {errors.barangay && <div className="invalid-feedback">{errors.barangay}</div>}
                      {provider && (
                        <div style={{ fontSize: '0.8125rem', color: '#64748b', marginTop: '0.375rem' }}>
                          <i className="bi bi-geo-alt me-1"></i>
                          {provider.businessName} serves {serviceAreas.length === 1 ? serviceAreas[0] : `${serviceAreas.length} barangays`} only.
                          If your barangay isn&apos;t listed, please choose another provider.
                        </div>
                      )}
                    </div>

                    <div className="row">
                      <div className="col-md-6 mb-3">
                        <label className="form-label-enhanced">City</label>
                        <div className="form-input-readonly">
                          <i className="bi bi-geo-alt-fill"></i>
                          {bookingData.city}
                        </div>
                      </div>
                      <div className="col-md-6 mb-3">
                        <label className="form-label-enhanced">District</label>
                        <div className="form-input-readonly">
                          <i className="bi bi-building"></i>
                          {district || '----'}
                        </div>
                      </div>
                    </div>

                    <div className="mb-3">
                      <label className="form-label-enhanced" htmlFor="problemDescription">
                        Problem Description <span className="text-danger">*</span>
                      </label>
                      <textarea
                        id="problemDescription"
                        className={`form-input-enhanced ${errors.problemDescription ? 'is-invalid' : ''}`}
                        name="problemDescription"
                        value={bookingData.problemDescription}
                        onChange={handleChange}
                        placeholder="Describe the problem in detail. Example: My kitchen sink has been leaking since yesterday..."
                        rows="4"
                        maxLength={2000}
                      ></textarea>
                      {errors.problemDescription && <div className="invalid-feedback">{errors.problemDescription}</div>}
                      <small className="form-hint">Provide as much detail as possible to help the provider prepare</small>
                    </div>

                    <div className="mb-3">
                      <label className="form-label-enhanced">
                        Payment Method <span className="text-danger">*</span>
                      </label>
                      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: '0.625rem' }}>
                        {PAYMENT_METHODS.map((method) => {
                          const enabled = methodEnabled(method.id);
                          return (
                            <label
                              key={method.id}
                              className="form-input-enhanced"
                              style={{
                                display: 'flex', alignItems: 'center', gap: '0.5rem', margin: 0,
                                cursor: enabled ? 'pointer' : 'not-allowed', opacity: enabled ? 1 : 0.55,
                                borderColor: bookingData.paymentMethod === method.id ? '#2563eb' : undefined,
                              }}
                              title={enabled ? undefined : 'Not available yet'}
                            >
                              <input
                                type="radio"
                                name="paymentMethod"
                                value={method.id}
                                checked={bookingData.paymentMethod === method.id}
                                onChange={handleChange}
                                disabled={!enabled}
                              />
                              <i className={`bi ${method.icon}`}></i>
                              {method.label}
                              {!enabled && <small style={{ marginLeft: 'auto', color: '#94a3b8' }}>Soon</small>}
                            </label>
                          );
                        })}
                      </div>
                      {errors.paymentMethod && <div className="invalid-feedback d-block">{errors.paymentMethod}</div>}
                      <small className="form-hint">
                        {PAYMENT_METHODS.find((m) => m.id === bookingData.paymentMethod)?.hint}. You don&apos;t pay anything now.
                      </small>
                    </div>

                    <div className="mb-3">
                      <label className="form-label-enhanced">Upload Photos (Optional)</label>
                      <div className="image-upload-section">
                        {bookingData.imagePreviews.length < MAX_IMAGES && (
                          <label className="image-upload-area">
                            <input
                              type="file"
                              accept="image/jpeg,image/png,image/webp"
                              multiple
                              onChange={handleImageUpload}
                              style={{ display: 'none' }}
                            />
                            <i className="bi bi-cloud-upload"></i>
                            <p>Click to upload photos</p>
                            <small>Up to 5 images, 5MB each. Only you and your provider can see them.</small>
                          </label>
                        )}

                        {bookingData.imagePreviews.length > 0 && (
                          <div className="image-previews-grid">
                            {bookingData.imagePreviews.map((preview, index) => (
                              <div key={preview} className="image-preview-item">
                                <img src={preview} alt={`Preview ${index + 1}`} />
                                <button type="button" className="btn-remove-image" onClick={() => removeImage(index)}>
                                  <i className="bi bi-trash"></i>
                                </button>
                              </div>
                            ))}
                          </div>
                        )}
                      </div>
                      {errors.images && <div className="invalid-feedback d-block">{errors.images}</div>}
                    </div>
                  </div>
                )}

                {/* Step 3: Review & Confirm */}
                {currentStep === 3 && service && (
                  <div className="booking-step">
                    <h3 className="step-title">Review & Confirm</h3>
                    <p className="step-description">Review your booking details before confirming</p>

                    <div className="review-section">
                      <h4 className="review-section-title">
                        <i className="bi bi-person-circle"></i> Provider Information
                      </h4>
                      <div className="provider-review-card">
                        <ProviderAvatar provider={provider} className="provider-avatar-review" style={{ fontSize: '1rem' }} />
                        <div>
                          <h5>{providerCard.name}</h5>
                          <div className="provider-meta-review">
                            <span className="rating">
                              <i className="bi bi-star-fill"></i> {providerCard.rating}
                            </span>
                            {providerCard.verified && (
                              <span className="verified">
                                <i className="bi bi-patch-check-fill"></i> Verified
                              </span>
                            )}
                          </div>
                        </div>
                      </div>
                    </div>

                    <div className="review-section">
                      <h4 className="review-section-title">
                        <i className="bi bi-tools"></i> Service Information
                      </h4>
                      <div className="review-grid">
                        <div className="review-item">
                          <span className="review-label">Service:</span>
                          <span className="review-value">{service.name}</span>
                        </div>
                        <div className="review-item">
                          <span className="review-label">Category:</span>
                          <span className="review-value">{service.category}</span>
                        </div>
                        <div className="review-item">
                          <span className="review-label">Date:</span>
                          <span className="review-value">{formatBookingDate(bookingData.preferredDate)}</span>
                        </div>
                        <div className="review-item">
                          <span className="review-label">Time:</span>
                          <span className="review-value">{formatBookingTime(bookingData.preferredTime)}</span>
                        </div>
                        <div className="review-item">
                          <span className="review-label">Payment:</span>
                          <span className="review-value">{paymentLabel(bookingData.paymentMethod)}</span>
                        </div>
                      </div>
                    </div>

                    <div className="review-section">
                      <h4 className="review-section-title">
                        <i className="bi bi-geo-alt"></i> Service Address
                      </h4>
                      <div className="address-review">
                        {bookingData.houseNo} {bookingData.street}, {bookingData.barangay}<br />
                        {[district, bookingData.city].filter(Boolean).join(', ')}
                      </div>
                      <p style={{ fontSize: '0.8125rem', color: '#64748b', margin: '0.5rem 0 0' }}>
                        <i className="bi bi-shield-check me-1"></i>
                        The provider sees this address and your full name when you send the request, so they can check the distance.
                        Your phone number is shared only after they accept.
                      </p>
                    </div>

                    <div className="review-section">
                      <h4 className="review-section-title">
                        <i className="bi bi-chat-left-text"></i> Problem Description
                      </h4>
                      <p className="problem-description-review">{bookingData.problemDescription}</p>
                    </div>

                    {bookingData.imagePreviews.length > 0 && (
                      <div className="review-section">
                        <h4 className="review-section-title">
                          <i className="bi bi-images"></i> Uploaded Photos ({bookingData.imagePreviews.length})
                        </h4>
                        <div className="images-review-grid">
                          {bookingData.imagePreviews.map((preview, index) => (
                            <img key={preview} src={preview} alt={`Photo ${index + 1}`} className="review-image" />
                          ))}
                        </div>
                      </div>
                    )}

                    <div className="pricing-summary-card">
                      <h4 className="pricing-summary-title">Pricing Summary</h4>
                      <div className="pricing-comparison-grid">
                        <div className="pricing-row-large">
                          <span>{quote ? 'Inspection Fee' : 'Provider Price'}{perUnitService ? ` (per ${service.priceUnit})` : ''}:</span>
                          <span className="price-value-large">{peso(service.providerPrice)}</span>
                        </div>
                        {perUnitService && (
                          <>
                            <div className="pricing-row">
                              <span>Quantity:</span>
                              <span>{quantityText(units, service)}</span>
                            </div>
                            <div className="pricing-row">
                              <span>Service Subtotal:</span>
                              <span>{peso(service.providerPrice)} × {units} = {peso(subtotal)}</span>
                            </div>
                          </>
                        )}
                        <div className="pricing-row">
                          <span>{quote ? 'Average Inspection Fee' : 'Platform Average'}{perUnitService ? ` (per ${service.priceUnit})` : ''}:</span>
                          <span className="price-value">{peso(service.averagePrice)}</span>
                        </div>
                        <div className="pricing-row">
                          <span>{quote ? 'Typical Repair (quoted on site)' : 'Typical Price Range'}{perUnitService ? ` (per ${service.priceUnit})` : ''}:</span>
                          <span className="price-value-range">{peso(service.minPrice)}–{peso(service.maxPrice)}</span>
                        </div>
                        <div className="pricing-row">
                          <span>Estimated Duration:</span>
                          <span>{durationText}</span>
                        </div>
                        <div className="pricing-row">
                          <span>Platform Fee:</span>
                          <span>{peso(platformFee)}</span>
                        </div>
                        <div className="pricing-row-large">
                          <span>{quote ? 'Total for the Inspection:' : 'Total to Pay:'}</span>
                          <span className="price-value-large">{peso(subtotal + platformFee)}</span>
                        </div>
                      </div>

                      {aboveRange && (
                        <div className="pricing-warning">
                          <i className="bi bi-exclamation-triangle-fill"></i>
                          <div>
                            <strong>Price Alert</strong>
                            <p>This provider&apos;s price is above the typical market price for this service in Davao City. You can still proceed with booking.</p>
                          </div>
                        </div>
                      )}

                      <div className="pricing-notice-small">
                        <i className="bi bi-info-circle"></i>
                        {quote ? <>The inspection fee is locked in when you book. {QUOTE_NOTE}</> : <>The price is locked in when you book. {PRICE_NOTE}</>}
                      </div>
                    </div>

                    {submitError && (
                      <div className="pricing-warning" style={{ marginTop: '1rem' }}>
                        <i className="bi bi-exclamation-triangle-fill"></i>
                        <div><p style={{ margin: 0 }}>{submitError}</p></div>
                      </div>
                    )}
                  </div>
                )}
              </form>

              {/* Navigation Buttons */}
              <div className="booking-form-actions">
                {currentStep > 1 && (
                  <button type="button" className="btn btn-back" onClick={handleBack} disabled={loading}>
                    <i className="bi bi-arrow-left"></i> Back
                  </button>
                )}

                {currentStep < 3 ? (
                  <button key="next" type="button" className="btn btn-next" onClick={handleNext}>
                    Continue <i className="bi bi-arrow-right"></i>
                  </button>
                ) : (
                  <button key="submit" type="submit" form="booking-form" className="btn btn-submit" disabled={loading || unconfirmed}>
                    {loading ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2"></span>
                        Sending...
                      </>
                    ) : (
                      <>
                        <i className="bi bi-check-circle me-2"></i>
                        Confirm Booking
                      </>
                    )}
                  </button>
                )}
              </div>
            </div>

            {/* RIGHT COLUMN - Booking Summary */}
            <div className="booking-summary-column">
              <div className="booking-summary-card sticky-summary">
                <h3 className="summary-title">Booking Summary</h3>

                <div className="summary-section">
                  <div className="summary-provider">
                    <ProviderAvatar provider={provider} className="summary-provider-avatar" style={{ fontSize: '0.875rem' }} />
                    <div>
                      <div className="summary-provider-name">
                        {providerCard.name}
                        {providerCard.verified && <i className="bi bi-patch-check-fill verified-icon-blue"></i>}
                      </div>
                      <div className="summary-provider-rating">
                        <i className="bi bi-star-fill"></i> {providerCard.rating} ({providerCard.reviews})
                      </div>
                    </div>
                  </div>
                </div>

                {service && (
                  <>
                    <div className="summary-divider"></div>
                    <div className="summary-section">
                      <div className="summary-label">Service</div>
                      <div className="summary-value">{service.name}</div>
                      <div className="summary-meta">
                        {service.category}{perUnitService && ` · ${quantityText(units, service)}`}{quote && ' · Inspection visit'}
                      </div>
                    </div>
                  </>
                )}

                {bookingData.preferredDate && (
                  <>
                    <div className="summary-divider"></div>
                    <div className="summary-section">
                      <div className="summary-label">Date & Time</div>
                      <div className="summary-value">{formatBookingDate(bookingData.preferredDate)}</div>
                      {bookingData.preferredTime && <div className="summary-meta">{formatBookingTime(bookingData.preferredTime)}</div>}
                    </div>
                  </>
                )}

                {bookingData.barangay && (
                  <>
                    <div className="summary-divider"></div>
                    <div className="summary-section">
                      <div className="summary-label">Service Location</div>
                      <div className="summary-value-small">
                        {bookingData.houseNo && `${bookingData.houseNo} `}
                        {bookingData.street && `${bookingData.street}, `}
                        {bookingData.barangay}
                      </div>
                    </div>
                  </>
                )}

                {service && (
                  <>
                    <div className="summary-divider"></div>
                    <div className="summary-section">
                      <div className="summary-pricing-header">
                        <i className="bi bi-tag-fill"></i>
                        <span className="summary-label">Pricing Details</span>
                      </div>
                      <div className="summary-price-comparison">
                        <div className="summary-price-row-main">
                          <span className="summary-label-bold">{quote ? 'Inspection Fee' : 'Provider Price'}</span>
                          <span className="summary-price-large">
                            {peso(service.providerPrice)}
                            {perUnitService && <span className="bk-per-unit">{perUnit(service)}</span>}
                          </span>
                        </div>
                        {perUnitService && (
                          <div className="summary-price-row-secondary">
                            <span className="summary-label-small">× {quantityText(units, service)}</span>
                            <span className="summary-price-small">{peso(subtotal)}</span>
                          </div>
                        )}
                        <div className="summary-price-row-secondary">
                          <span className="summary-label-small">{quote ? 'Average Fee' : 'Platform Average'}</span>
                          <span className="summary-price-small">{peso(service.averagePrice)}</span>
                        </div>
                        <div className="summary-price-row-secondary">
                          <span className="summary-label-small">{quote ? 'Typical Repair' : 'Typical Range'}</span>
                          <span className="summary-price-small">{peso(service.minPrice)}–{peso(service.maxPrice)}</span>
                        </div>
                        <div className="summary-price-row-secondary">
                          <span className="summary-label-small">Est. Duration</span>
                          <span className="summary-value-small">{durationText}</span>
                        </div>
                      </div>
                      {aboveRange && (
                        <div className="summary-price-alert">
                          <i className="bi bi-exclamation-triangle-fill"></i>
                          <span>Price above market average</span>
                        </div>
                      )}
                    </div>

                    <div className="summary-divider-thick"></div>
                    {platformFee > 0 && (
                      <div className="summary-price-row-secondary" style={{ marginBottom: '0.5rem' }}>
                        <span className="summary-label-small">Platform Fee</span>
                        <span className="summary-price-small">{peso(platformFee)}</span>
                      </div>
                    )}
                    <div className="summary-total">
                      <span>Total</span>
                      <span className="total-amount">{peso(subtotal + platformFee)}</span>
                    </div>
                  </>
                )}

                <div className="summary-notice">
                  <i className="bi bi-info-circle"></i>
                  <span>Nothing is charged now. The provider must accept your request first.</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </MarketplaceLayout>
  );
};

export default BookService;
