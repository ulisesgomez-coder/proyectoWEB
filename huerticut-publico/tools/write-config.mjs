import { writeFileSync } from 'node:fs';

const produccion = process.env.PRODUCTION_DEPLOY === '1';
const apiBase = process.env.PUBLIC_API_BASE || 'http://127.0.0.1:8000/api/v1/client';
const config = {
  apiBase,
  googleEnabled: process.env.PUBLIC_GOOGLE_ENABLED === 'true',
  recaptchaSiteKey: process.env.PUBLIC_RECAPTCHA_SITE_KEY || '',
  cloudinaryEnabled: process.env.PUBLIC_CLOUDINARY_ENABLED === 'true',
  stripeEnabled: process.env.PUBLIC_STRIPE_ENABLED === 'true',
};
if (produccion && (!apiBase.startsWith('https://') || !apiBase.endsWith('/api/v1/client') ||
    !config.googleEnabled || !config.recaptchaSiteKey || !config.cloudinaryEnabled || !config.stripeEnabled)) {
  throw new Error('Configura PUBLIC_API_BASE con HTTPS y las cuatro integraciones antes de publicar el proyecto final.');
}
writeFileSync('public/config.js', `window.HUERTICUT_CONFIG = ${JSON.stringify(config)};\n`);
