/** Photos with a problem report or the provider's answer (same limits as the server's BookingDispute::MAX_PHOTOS). */
export const MAX_REPORT_PHOTOS = 5;
export const MAX_REPORT_PHOTO_BYTES = 5 * 1024 * 1024;
export const REPORT_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

/** FormData for a report or an answer: text fields plus images[]. */
export const reportForm = (fields, files) => {
  const form = new FormData();
  Object.entries(fields).forEach(([key, value]) => form.append(key, value));
  files.forEach((file) => form.append('images[]', file));
  return form;
};
