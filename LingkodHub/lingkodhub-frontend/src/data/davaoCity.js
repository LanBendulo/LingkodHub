// Fixed address parts for Davao City. The barangays themselves come from the API (hooks/useBarangays).
export const DAVAO_CITY = 'Davao City';
export const DAVAO_PROVINCE = 'Davao del Sur';

// Davao City's main postal code. Some areas use 8016 to 8026, so address forms let people change it.
export const DEFAULT_POSTAL_CODE = '8000';
export const isPostalCode = (value) => /^\d{4}$/.test(value ?? '');
