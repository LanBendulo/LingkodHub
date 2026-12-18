/**
 * After a form step fails validation, bring the first problem into view and focus it.
 * Call it right after setting the errors: React has rendered them by the next frame.
 */
export const focusFirstError = (root = document) => {
  requestAnimationFrame(() => {
    const el = root.querySelector('.is-invalid, .invalid-feedback, .alert-danger');
    if (!el) return;
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (el.matches('input, select, textarea')) el.focus({ preventScroll: true });
  });
};
