interface ConfigPublica {
  apiBase?: string;
  googleEnabled?: boolean;
  recaptchaSiteKey?: string;
  cloudinaryEnabled?: boolean;
  stripeEnabled?: boolean;
}
declare global {
  interface Window {
    HUERTICUT_CONFIG?: ConfigPublica;
  }
}
export const INTEGRACIONES = window.HUERTICUT_CONFIG ?? {};
export const API_BASE = (INTEGRACIONES.apiBase ?? 'http://127.0.0.1:8000/api/v1/client').replace(
  /\/$/,
  '',
);
export const BACKEND_BASE = API_BASE.replace(/\/api\/v1\/client$/, '');
