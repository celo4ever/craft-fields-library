import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { resolve } from 'node:path';
import vue from '@vitejs/plugin-vue';
import { defineConfig, type Plugin } from 'vite';

// The editor build (docs/specs/P4-CONTRACTS.md §0.2.5): one ES module per CP page, plus the in-frame bridge,
// written to src/assetbundles/editor/ and served by EditorAsset. The output is committed, so a site
// installs the plugin without Node.
const root = resolve(import.meta.dirname, 'resources/editor/src');

const entries: Record<string, string> = {
  editor: 'pages/editor/main.ts',
  index: 'pages/index/main.ts',
  brand: 'pages/brand/main.ts',
  picker: 'pages/picker/main.ts',
  animation: 'pages/animation/main.ts',
  templates: 'pages/templates/main.ts',
  frame: 'frame/main.ts',
};

const input = Object.fromEntries(Object.entries(entries).map(([name, path]) => [name, resolve(root, path)]));

// Every preview frame compiles the classes of unsaved editor settings with Tailwind's browser build, which frame.twig
// loads from the control panel (PreviewController::TAILWIND_BROWSER), so a preview needs no CDN. The build copies the
// package's one file whole, its bytes and licence the package's own (THIRD-PARTY-NOTICES.md).
const tailwindBrowser: Plugin = {
  name: 'fl-tailwind-browser',
  generateBundle() {
    this.emitFile({
      type: 'asset',
      fileName: 'assets/tailwindcss-browser.js',
      source: readFileSync(createRequire(import.meta.url).resolve('@tailwindcss/browser')),
    });
  },
};

export default defineConfig({
  plugins: [vue(), tailwindBrowser],
  root,
  // Relative, so a file the code links to (axe-core, loaded into a frame by the Brand page's contrast check) is
  // found next to the module, wherever Craft publishes the bundle.
  base: './',
  define: {
    __VUE_OPTIONS_API__: 'false',
    __VUE_PROD_DEVTOOLS__: 'false',
    __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: 'false',
  },
  build: {
    outDir: resolve(import.meta.dirname, 'src/assetbundles/editor'),
    emptyOutDir: true,
    target: 'es2022',
    cssCodeSplit: true,
    manifest: true,
    // The bundle carries Vue and Pinia, whose MIT licences ask for their notices in every copy: the build writes
    // each bundled package's licence next to it (THIRD-PARTY-NOTICES.md).
    license: { fileName: 'LICENSES.md' },
    rolldownOptions: {
      input,
      output: {
        entryFileNames: '[name].js',
        chunkFileNames: 'chunks/[name]-[hash].js',
        assetFileNames: 'assets/[name][extname]',
      },
    },
  },
});
