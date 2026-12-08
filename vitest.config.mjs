import { configDefaults, defineConfig } from "vitest/config";

// The production-bundle smoke test runs a full `vite build`; it has its own
// config (vitest.bundle.config.mjs) and CI job, so keep it out of unit runs.
export default defineConfig({
  test: {
    environment: "jsdom",
    include: ["tests/js/**/*.test.js"],
    exclude: [...configDefaults.exclude, "tests/js/bundle-smoke.test.js"],
  },
});
