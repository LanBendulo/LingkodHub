import { useEffect } from 'react';
import { Link, useLocation } from 'react-router-dom';
import PublicLayout from '../../layouts/PublicLayout';
import { useHighlights } from '../../hooks/useHighlights';
import { usePlatform } from '../../hooks/usePlatform';
import { useServiceCategories } from '../../hooks/useServiceCategories';
import './LandingPage.css';

const count = (n) => n.toLocaleString('en-PH');
const plural = (n, word) => `${count(n)} ${word}${n === 1 ? '' : 's'}`;
const peso = (n) => `₱${Math.round(n).toLocaleString('en-PH')}`;
const initials = (name) => name.split(/\s+/).map((part) => part[0]).join('').slice(0, 2).toUpperCase();
const reviewDate = (iso) => new Date(iso).toLocaleDateString('en-PH', { month: 'long', year: 'numeric' });

// Only figures that exist are shown; nothing is rounded up or invented.
const statsFrom = (h) => {
  if (!h) return [];
  return [
    h.providers > 0 && { value: count(h.providers), label: h.providers === 1 ? 'Approved provider' : 'Approved providers', icon: 'bi-patch-check' },
    h.completedJobs > 0 && { value: count(h.completedJobs), label: h.completedJobs === 1 ? 'Job completed' : 'Jobs completed', icon: 'bi-check2-circle' },
    h.rating.count > 0 && { value: h.rating.average.toFixed(1), label: `Average rating, ${plural(h.rating.count, 'review')}`, icon: 'bi-star' },
    h.barangaysServed > 0 && { value: count(h.barangaysServed), label: h.barangaysServed === 1 ? 'Barangay served' : 'Barangays served', icon: 'bi-geo-alt' },
  ].filter(Boolean);
};

const STEPS = [
  { icon: 'bi-search', title: 'Find a provider', text: 'Compare approved providers near you by service, price and reviews.' },
  { icon: 'bi-calendar2-check', title: 'Pick a time', text: 'Choose an open slot within the provider\'s working hours and send your request.' },
  { icon: 'bi-chat-dots', title: 'Get it done', text: 'Chat about the job. If the price needs to change, it only changes when you approve.' },
  { icon: 'bi-hand-thumbs-up', title: 'Confirm and review', text: 'Confirm the work is done, pay in cash or by e-wallet, and rate the provider.' },
];

const PROMISES = [
  {
    icon: 'bi-shield-check',
    title: 'Checked before listing',
    text: 'Every provider sends a government ID and a selfie holding it. An admin reviews both by hand before anyone can book them.',
    points: ['Government ID reviewed by an admin', 'Selfie compared with the ID', 'Unapproved providers stay hidden'],
  },
  {
    icon: 'bi-receipt',
    title: 'Clear bookings',
    text: 'See the price before you book and follow every step of the job. Nothing changes without your say.',
    points: ['Price changes need your approval', 'You confirm when the job is done', 'Report a problem if something goes wrong'],
  },
  {
    icon: 'bi-star',
    title: 'Reviews from real jobs',
    text: 'Only residents who booked a provider and had the job completed can rate them.',
    points: ['One review per completed booking', 'Ratings shown on every profile', 'Sort providers by rating'],
  },
];

/** The example booking card in the hero: an illustration of the app, not real data. */
const HeroIllustration = () => (
  <div className="lp-visual" aria-hidden="true">
    <div className="lp-visual-glow"></div>
    <div className="lp-mock">
      <div className="lp-mock-top">
        <span className="lp-mock-tag">Example booking</span>
        <span className="lp-mock-status"><span className="lp-dot"></span> In progress</span>
      </div>
      <div className="lp-mock-service">
        <span className="lp-mock-icon"><i className="bi bi-droplet-fill"></i></span>
        <div>
          <strong>Faucet Repair</strong>
          <span>Tomorrow · 10:00 AM</span>
        </div>
        <span className="lp-mock-price">₱350</span>
      </div>
      <ol className="lp-mock-steps">
        <li className="done"><i className="bi bi-check-lg"></i> Request sent</li>
        <li className="done"><i className="bi bi-check-lg"></i> Accepted by the provider</li>
        <li className="now"><i className="bi bi-tools"></i> Work in progress</li>
        <li><i className="bi bi-star"></i> Confirm and review</li>
      </ol>
    </div>
    <div className="lp-float lp-float-approved">
      <span className="lp-float-icon"><i className="bi bi-patch-check-fill"></i></span>
      <div>
        <strong>Approved by LingkodHub</strong>
        <span>ID checked by an admin</span>
      </div>
    </div>
    <div className="lp-float lp-float-chat">
      <i className="bi bi-chat-dots-fill"></i>
      <span>“On my way, I'll be there by 10.”</span>
    </div>
  </div>
);

const LandingPage = () => {
  const location = useLocation();
  const highlights = useHighlights();
  const platform = usePlatform();
  const { categories, loading: categoriesLoading } = useServiceCategories();
  const stats = statsFrom(highlights);
  const reviews = highlights?.reviews ?? [];
  const signupsClosed = platform && !platform.providerSignupsOpen;

  // Header links like "/#services" land here: scroll to that section.
  useEffect(() => {
    if (!location.hash) return;
    const target = document.getElementById(location.hash.slice(1));
    target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }, [location.hash, categoriesLoading]);

  return (
    <PublicLayout>
      {/* Hero */}
      <section className="lp-hero">
        <div className="pl-container lp-hero-grid">
          <div className="lp-hero-copy">
            <span className="lp-eyebrow">
              <i className="bi bi-geo-alt-fill"></i> Davao City
              {highlights?.providers > 0 && <span className="lp-eyebrow-note">{plural(highlights.providers, 'approved provider')}</span>}
            </span>
            <h1 className="lp-title">
              Trusted help for your home, <span>right here in Davao City.</span>
            </h1>
            <p className="lp-lead">
              Book plumbers, electricians, house cleaners and aircon technicians whose ID has been
              checked by a LingkodHub admin, and read reviews from real jobs before you choose.
            </p>
            <div className="lp-hero-actions">
              <Link to="/register/resident" className="pl-btn pl-btn-primary pl-btn-lg">
                Create a free account <i className="bi bi-arrow-right"></i>
              </Link>
              <Link to="/login" className="pl-btn pl-btn-ghost pl-btn-lg">Log in</Link>
            </div>
            <ul className="lp-checks">
              <li><i className="bi bi-shield-check"></i> ID checked by an admin</li>
              <li><i className="bi bi-star"></i> Reviews only from completed jobs</li>
              <li><i className="bi bi-tag"></i> Prices shown before you book</li>
            </ul>
          </div>
          <HeroIllustration />
        </div>

        {stats.length > 0 && (
          <div className="pl-container">
            <dl className="lp-stats" style={{ '--lp-cols': stats.length }}>
              {stats.map((stat) => (
                <div key={stat.label} className="lp-stat">
                  <i className={`bi ${stat.icon}`} aria-hidden="true"></i>
                  <dt>{stat.label}</dt>
                  <dd>{stat.value}</dd>
                </div>
              ))}
            </dl>
          </div>
        )}
      </section>

      {/* Services, straight from the catalog */}
      <section id="services" className="lp-section">
        <div className="pl-container">
          <div className="lp-head">
            <span className="lp-kicker">Services</span>
            <h2>What you can book</h2>
            <p>Every service has a typical price range, so you know what to expect before you book.</p>
          </div>

          <div className="lp-services">
            {categoriesLoading && [0, 1, 2, 3].map((i) => <div key={i} className="lp-service lp-skeleton" aria-hidden="true"></div>)}
            {!categoriesLoading && categories.map((category) => {
              const prices = category.services.map((service) => service.basePrice).filter((price) => price > 0);
              return (
                <article key={category.id} className="lp-service" style={{ '--lp-accent': category.color || '#2563eb' }}>
                  <span className="lp-service-icon"><i className={`bi ${category.icon || 'bi-tools'}`}></i></span>
                  <h3>{category.name}</h3>
                  {category.description && <p>{category.description}</p>}
                  <ul className="lp-service-list">
                    {category.services.slice(0, 3).map((service) => <li key={service.id}>{service.name}</li>)}
                    {category.services.length > 3 && <li className="lp-more">+{category.services.length - 3} more</li>}
                  </ul>
                  {prices.length > 0 && (
                    <div className="lp-service-price">From <strong>{peso(Math.min(...prices))}</strong></div>
                  )}
                </article>
              );
            })}
          </div>
        </div>
      </section>

      {/* How it works */}
      <section id="how" className="lp-section lp-section-soft">
        <div className="pl-container">
          <div className="lp-head">
            <span className="lp-kicker">How it works</span>
            <h2>From request to review in four steps</h2>
            <p>Everything happens in one place, from the first message to the final rating.</p>
          </div>
          <ol className="lp-steps">
            {STEPS.map((step, index) => (
              <li key={step.title} className="lp-step">
                <span className="lp-step-number">{index + 1}</span>
                <span className="lp-step-icon"><i className={`bi ${step.icon}`}></i></span>
                <h3>{step.title}</h3>
                <p>{step.text}</p>
              </li>
            ))}
          </ol>
        </div>
      </section>

      {/* Why LingkodHub */}
      <section className="lp-section">
        <div className="pl-container">
          <div className="lp-head">
            <span className="lp-kicker">Why LingkodHub</span>
            <h2>Built so you know who is coming to your home</h2>
            <p>What LingkodHub does before and during every booking.</p>
          </div>
          <div className="lp-promises">
            {PROMISES.map((promise) => (
              <article key={promise.title} className="lp-promise">
                <span className="lp-promise-icon"><i className={`bi ${promise.icon}`}></i></span>
                <h3>{promise.title}</h3>
                <p>{promise.text}</p>
                <ul>
                  {promise.points.map((point) => (
                    <li key={point}><i className="bi bi-check-circle-fill"></i> {point}</li>
                  ))}
                </ul>
              </article>
            ))}
          </div>
        </div>
      </section>

      {/* Latest written reviews from real bookings (hidden until there are some) */}
      {reviews.length > 0 && (
        <section className="lp-section lp-section-soft">
          <div className="pl-container">
            <div className="lp-head">
              <span className="lp-kicker">Latest reviews</span>
              <h2>From residents who booked</h2>
              <p>The most recent written reviews on LingkodHub, as residents posted them.</p>
            </div>
            <div className="lp-reviews">
              {reviews.map((review) => (
                <figure key={review.id} className="lp-review">
                  <div className="lp-stars" aria-label={`${review.rating} out of 5 stars`}>
                    {[1, 2, 3, 4, 5].map((star) => (
                      <i key={star} className={`bi ${star <= review.rating ? 'bi-star-fill' : 'bi-star'}`}></i>
                    ))}
                  </div>
                  <blockquote>&ldquo;{review.review}&rdquo;</blockquote>
                  <figcaption>
                    <span className="lp-avatar" aria-hidden="true">{initials(review.reviewer)}</span>
                    <span>
                      <strong>{review.reviewer}</strong>
                      <small>
                        {[review.service, review.provider && `by ${review.provider}`].filter(Boolean).join(' ')}
                        {review.createdAt && ` · ${reviewDate(review.createdAt)}`}
                      </small>
                    </span>
                  </figcaption>
                </figure>
              ))}
            </div>
          </div>
        </section>
      )}

      {/* Two ways in */}
      <section className="lp-section">
        <div className="pl-container lp-cta-grid">
          <div className="lp-cta lp-cta-resident">
            <span className="lp-kicker lp-kicker-light">For residents</span>
            <h2>Need something fixed or cleaned?</h2>
            <p>Create a free account, compare approved providers and their reviews, and book in a few steps.</p>
            <Link to="/register/resident" className="pl-btn pl-btn-white pl-btn-lg">
              Create a free account <i className="bi bi-arrow-right"></i>
            </Link>
          </div>
          <div className="lp-cta lp-cta-provider">
            <span className="lp-kicker">For service providers</span>
            <h2>Offer your services on LingkodHub</h2>
            <ul>
              <li><i className="bi bi-check-circle-fill"></i> Get booking requests from residents near you</li>
              <li><i className="bi bi-check-circle-fill"></i> Set your prices within the usual range</li>
              <li><i className="bi bi-check-circle-fill"></i> Choose your working hours and areas</li>
              <li><i className="bi bi-check-circle-fill"></i> Track your jobs, earnings and reviews</li>
            </ul>
            {signupsClosed ? (
              <p className="lp-closed"><i className="bi bi-info-circle"></i> Provider sign-ups are closed for now. Please check back later.</p>
            ) : (
              <Link to="/register/provider" className="pl-btn pl-btn-primary pl-btn-lg">
                Apply as a provider <i className="bi bi-arrow-right"></i>
              </Link>
            )}
          </div>
        </div>
      </section>
    </PublicLayout>
  );
};

export default LandingPage;
