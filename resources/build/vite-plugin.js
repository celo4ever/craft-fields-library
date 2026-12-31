// Combined Vite helper for Fields Library sites: wraps the build guard (publishedAssets) and the dev-server exporter
// (fieldsLibraryDev), plus the default dev-server port/CORS config (fieldsLibraryServer). Both lower-level modules
// remain exported from published-assets.js and dev-presets.js for existing sites. Plain ES module with no extra packages.

import { fieldsLibraryDev } from './dev-presets.js';
import { publishedAssets } from './published-assets.js';

/**
 * @pre Used inside a site's Vite config plugins array.
 * @post Returns both the production build guard and the dev-server preset/Brand exporter as a plugin array.
 * @param {Parameters<typeof fieldsLibraryDev>[0]} [options] Options forwarded to fieldsLibraryDev().
 * @returns {import('vite').Plugin[]}
 */
export function fieldsLibrary(options = {}) {
  return [publishedAssets(), fieldsLibraryDev(options)];
}

/**
 * @pre Used as the `server` block of a site's Vite config alongside config/vite.php.
 * @post Serves on port 3000 (strictPort), and under DDEV exposes the dev server on the site's scheme port
 *       (3001 for HTTPS, 3000 for HTTP) with CORS restricted to DDEV_PRIMARY_URL.
 * @param {{site?: string | undefined, port?: number}} [options]
 * @returns {import('vite').ServerOptions}
 */
export function fieldsLibraryServer({ site = process.env.DDEV_PRIMARY_URL, port = 3000 } = {}) {
  return {
    port,
    strictPort: true,
    ...(site && {
      host: '0.0.0.0',
      origin: `${site}:${site.startsWith('https:') ? 3001 : port}`,
      cors: { origin: [site] },
    }),
  };
}
