import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import { publishedAssets } from '__FL_PLUGIN__/resources/build/published-assets.js';
import { fieldsLibraryDev } from '__FL_PLUGIN__/resources/build/dev-presets.js';

export default defineConfig({
  base: '/dist/',
  // publishedAssets() stops the build if its CSS would publish a file that is not an image or a font.
  // fieldsLibraryDev() runs with `npm run dev` only: it exports the presets and the Brand again whenever they change,
  // so a value saved in the editor shows on the site without a build.
  plugins: [tailwindcss(), publishedAssets(), fieldsLibraryDev()],
  build: {
    manifest: 'manifest.json',
    outDir: 'web/dist',
    rollupOptions: { input: { app: 'src/js/app.js' } },
  },
});
