import axios from 'axios';

const TOKEN_KEY = 'lingkodhub_token';

export const tokenStorage = {
  get: () => localStorage.getItem(TOKEN_KEY),
  set: (token) => localStorage.setItem(TOKEN_KEY, token),
  clear: () => localStorage.removeItem(TOKEN_KEY),
};

// All requests go to /api, which the Vite dev server forwards to Laravel.
const api = axios.create({
  baseURL: '/api',
  headers: { Accept: 'application/json' },
});

api.interceptors.request.use((config) => {
  const token = tokenStorage.get();
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

/** Fired on window after anything is saved, so counts elsewhere on the page (sidebar badges) can load again. */
export const DATA_CHANGED = 'lingkodhub:data-changed';
const WRITES = ['post', 'put', 'patch', 'delete'];

// Portal pages need a login; when it has expired (30 days) or was revoked, the API answers 401.
const PORTAL = /^\/(resident|provider|admin)\//;

/**
 * A 401 on a request that carried a login means the session ended: forget the token and, on a portal page,
 * go to Sign in with a notice (and come back to this page afterwards). Public pages just continue signed out.
 */
api.interceptors.response.use((response) => {
  if (WRITES.includes(response.config?.method)) window.dispatchEvent(new Event(DATA_CHANGED));
  return response;
}, (error) => {
  const sentToken = !!error.config?.headers?.Authorization;
  if (error.response?.status === 401 && sentToken && tokenStorage.get()) {
    tokenStorage.clear();
    const { pathname, search } = window.location;
    if (PORTAL.test(pathname)) {
      window.location.assign(`/login?session=expired&next=${encodeURIComponent(pathname + search)}`);
    }
  }
  return Promise.reject(error);
});

/** Turns an axios error into a message that can be shown to the user. */
export const getErrorMessage = (error, fallback = 'Something went wrong. Please try again.') => {
  if (!error.response) {
    return 'Cannot reach the LingkodHub server. Is the backend running?';
  }
  const { data } = error.response;
  const firstFieldError = data?.errors && Object.values(data.errors)[0]?.[0];
  return firstFieldError || data?.message || fallback;
};

export default api;
