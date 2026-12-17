import { useState } from 'react';
import { RATING_LABELS } from '../../utils/reviews';
import './Stars.css';

/** Read-only row of five stars. */
export const Stars = ({ rating, size = '0.875rem' }) => (
  <span className="lh-stars" role="img" aria-label={`${rating} out of 5 stars`} style={{ fontSize: size }}>
    {[1, 2, 3, 4, 5].map((star) => (
      <i key={star} className={`bi ${star <= rating ? 'bi-star-fill' : 'bi-star lh-star-empty'}`}></i>
    ))}
  </span>
);

/** Star rating input (1-5); works with mouse and keyboard as a radio group. */
export const StarPicker = ({ value, onChange, disabled = false }) => {
  const [hover, setHover] = useState(0);
  const shown = hover || value;

  return (
    <div className="lh-star-picker">
      <div role="radiogroup" aria-label="Rating" className="lh-star-picker-stars" onMouseLeave={() => setHover(0)}>
        {[1, 2, 3, 4, 5].map((star) => (
          <button
            key={star}
            type="button"
            role="radio"
            aria-checked={value === star}
            aria-label={`${star} star${star > 1 ? 's' : ''} – ${RATING_LABELS[star - 1]}`}
            className={star <= shown ? 'is-on' : ''}
            disabled={disabled}
            onMouseEnter={() => setHover(star)}
            onClick={() => onChange(star)}
          >
            <i className={`bi ${star <= shown ? 'bi-star-fill' : 'bi-star'}`}></i>
          </button>
        ))}
      </div>
      <span className="lh-star-picker-label">{shown ? RATING_LABELS[shown - 1] : 'Tap a star to rate'}</span>
    </div>
  );
};
