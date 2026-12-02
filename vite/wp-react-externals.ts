import { createRequire } from "node:module";
import type { Plugin } from "vite";

/**
 * Externalize React so the copy shipped with WordPress is used instead of a
 * bundled one (WordPress.org Plugin Check: "inlines the react package").
 *
 * WordPress exposes React through classic scripts that set browser globals:
 *   react             -> window.React
 *   react-dom         -> window.ReactDOM (includes createRoot / hydrateRoot)
 *   react-jsx-runtime -> window.ReactJSXRuntime
 *
 * Our entry is an ES module, so Rollup `external` + `output.globals` (IIFE/UMD
 * only) does not apply. Instead each import is resolved to a tiny virtual
 * module that re-exports from the global. The named exports are derived from
 * the installed packages so every `import { useState } from "react"` in our
 * code and in bundled dependencies (react-router, react-query, ...) keeps
 * working. The PHP side must enqueue the matching script handles (see
 * Admin::enqueueProdAssets).
 *
 * Build only; the dev server keeps serving its own React for fast refresh.
 */
const require = createRequire(import.meta.url);

// Literal require() calls only: the module list is fixed, never derived from
// an import specifier.
const MODULES: Record<string, { global: string; load: () => object }> = {
  react: { global: "React", load: () => require("react") },
  "react-dom": { global: "ReactDOM", load: () => require("react-dom") },
  "react-dom/client": {
    global: "ReactDOM",
    load: () => require("react-dom/client"),
  },
  "react/jsx-runtime": {
    global: "ReactJSXRuntime",
    load: () => require("react/jsx-runtime"),
  },
};

const PREFIX = "\0wp-global:";

export default function wpReactExternals(): Plugin {
  return {
    name: "wp-react-externals",
    apply: "build",
    enforce: "pre",
    resolveId(source) {
      return Object.hasOwn(MODULES, source) ? PREFIX + source : null;
    },
    load(id) {
      if (!id.startsWith(PREFIX)) return null;
      const source = id.slice(PREFIX.length);
      if (!Object.hasOwn(MODULES, source)) return null;
      const { global, load } = MODULES[source];

      const names = Object.keys(load()).filter(
        (name) =>
          name !== "default" &&
          !name.startsWith("__") &&
          /^[A-Za-z_$][\w$]*$/.test(name),
      );

      return [
        `const g = window.${global};`,
        `export default g;`,
        ...names.map((name) => `export const ${name} = g.${name};`),
      ].join("\n");
    },
  };
}
