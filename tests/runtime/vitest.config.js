// Runs only the runtime tests, every file in happy-dom: `npx vitest run --config tests/runtime/vitest.config.js`.
// The root vitest.config.ts runs them too, together with the editor tests.
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  root: fileURLToPath(new URL('../..', import.meta.url)),
  test: {
    include: ['tests/runtime/**/*.test.js'],
    environment: 'happy-dom',
  },
});
