import { useEffect, useState } from 'react';
import api from '../api/client';

/** Davao City barangays from the backend: [{ id, name, district }]. */
export const useBarangays = () => {
  const [barangays, setBarangays] = useState([]);

  useEffect(() => {
    let cancelled = false;
    api.get('/barangays')
      .then(({ data }) => { if (!cancelled) setBarangays(data.data); })
      .catch(() => { /* the barangay filter just stays empty */ });
    return () => { cancelled = true; };
  }, []);

  return barangays;
};
