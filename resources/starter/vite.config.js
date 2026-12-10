import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import { publishedAssets } from '__FL_PLUGIN__/resources/build/published-assets.js';
import { fieldsLibraryDev } from '__FL_PLUGIN__/resources/build/dev-presets.js';

// The site's URL under DDEV, whose router serves the dev server on the site's host: http on 3000, https on 3001
// (.ddev/config.vite.yaml).
const site = process.env.DDEV_PRIMARY_URL;

export default defineConfig(({ command }) => ({
  base: command === 'serve' ? '' : '/dist/',
  // publishedAssets() stops the build if its CSS would publish a file that is not an image or a font.
  // fieldsLibraryDev() runs with `npm run dev` only: it exports the presets and the Brand again whenever they change,
  // so a value saved in the editor shows on the site without a build.
  plugins: [tailwindcss(), publishedAssets(), fieldsLibraryDev()],
  build: {
    manifest: 'manifest.json',
    outDir: 'web/dist',
    rollupOptions: { input: { app: 'src/js/app.js' } },
  },
  // On 3000, where config/vite.php reaches it. Under DDEV it listens beyond its container, writes the URLs of the assets
  // it serves on the port of the site's scheme, and lets only the site's own pages read them.
  server: {
    port: 3000,
    strictPort: true,
    ...(site && {
      host: '0.0.0.0',
      origin: `${site}:${site.startsWith('https:') ? 3001 : 3000}`,
      cors: { origin: [site] },
    }),
  },
}));
