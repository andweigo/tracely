const API_URL = import.meta.env.VITE_API_URL || 'https://tracely-api.vercel.app';

export const SITE_CONFIG = {
  webAppUrl: import.meta.env.VITE_WEB_APP_URL || 'https://tracely-web-two.vercel.app',
  downloadUrl: `${API_URL}/download`,
  androidVersion: '1.0.13',
} as const;
