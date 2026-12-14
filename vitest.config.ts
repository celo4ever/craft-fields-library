import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

// Node is the default environment; DOM and Vue component tests opt in with a
// `// @vitest-environment happy-dom` docblock (docs/specs/P4-CONTRACTS.md §9).
export default defineConfig({
  plugins: [vue()],
  test: {
    include: ['resources/editor/tests/**/*.test.ts', 'tests/runtime/**/*.test.js', 'tests/build/**/*.test.js', 'tests/Figma/**/*.test.mjs'],
    globals: true,
    // A cancelled animation's finished promise is handled, as the Web Animations spec has it (tests/setup/animation.ts).
    setupFiles: ['resources/editor/tests/setup/animation.ts'],
    // Component tests never reach a server: the preview iframe gets a window of its own that only takes its URL
    // (iframe loading on, child frame navigation off), and a font stylesheet the page links is not fetched, its
    // disabled load counted as done.
    environmentOptions: {
      happyDOM: { settings: { enableIframePageLoading: true, handleDisabledFileLoadingAsSuccess: true, navigation: { disableChildFrameNavigation: true } } },
    },
  },
});
