import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import { publishedAssets } from '__FL_PLUGIN__/resources/build/published-assets.js';

export default defineConfig({
  base: '/dist/',
  // publishedAssets() stops the build if its CSS would publish a file that is not an image or a font.
  plugins: [tailwindcss(), publishedAssets()],
  build: {
    manifest: 'manifest.json',
    outDir: 'web/dist',
    rollupOptions: { input: { app: 'src/js/app.js' } },
  },
});
