/** Words shown next to each star rating (index 0 = 1 star). */
export const RATING_LABELS = ['Poor', 'Fair', 'Good', 'Very good', 'Excellent'];

/** Residents can change a review for this many days after posting it (same as the server). */
export const REVIEW_EDIT_DAYS = 30;

export const REVIEW_MAX_LENGTH = 1000;

/** "Dec 14, 2026". */
export const formatReviewDate = (iso) =>
  new Date(iso).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' });
