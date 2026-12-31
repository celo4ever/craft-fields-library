import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import { fieldsLibrary, fieldsLibraryServer } from '__FL_PLUGIN__/resources/build/vite-plugin.js';

export default defineConfig(({ command }) => ({
  base: command === 'serve' ? '' : '/dist/',
  // fieldsLibrary() guards production CSS assets and auto-exports Brand/presets on save during `npm run dev`.
  plugins: [tailwindcss(), ...fieldsLibrary()],
  build: {
    manifest: 'manifest.json',
    outDir: 'web/dist',
    rollupOptions: { input: { app: 'src/js/app.js' } },
  },
  server: fieldsLibraryServer(),
}));
