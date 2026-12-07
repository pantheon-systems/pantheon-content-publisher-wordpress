import { defineConfig } from "vitest/config";

// Production-bundle smoke test only (runs `vite build`). Run with
// `npm run test:bundle`; the default `npm test` excludes it.
export default defineConfig({
  test: {
    environment: "jsdom",
    include: ["tests/js/bundle-smoke.test.js"],
  },
});
