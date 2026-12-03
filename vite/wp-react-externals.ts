import { createRequire } from "node:module";
import { fileURLToPath } from "node:url";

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
 * Admin::enqueueWordPressReact). react/jsx-runtime falls back to a small
 * createElement based implementation when WordPress (< 6.6) does not provide
 * window.ReactJSXRuntime.
 *
 * Build only; the dev server keeps serving its own React for fast refresh.
 */
const require = createRequire(import.meta.url);

// Literal require() calls only: the module list is fixed, never derived from
// an import specifier.
const MODULES = new Map<string, { global: string; load: () => object }>([
  ["react", { global: "React", load: () => require("react") as object }],
  [
    "react-dom",
    { global: "ReactDOM", load: () => require("react-dom") as object },
  ],
  [
    "react-dom/client",
    { global: "ReactDOM", load: () => require("react-dom/client") as object },
  ],
  [
    "react/jsx-runtime",
    {
      global: "ReactJSXRuntime",
      load: () => require("react/jsx-runtime") as object,
    },
  ],
]);

const PREFIX = "\0wp-global:";

// WordPress 6.5 has no react-jsx-runtime script (window.ReactJSXRuntime is new
// in 6.6), so the generated jsx-runtime module falls back to this
// createElement based implementation when the global is missing.
const JSX_FALLBACK_PATH = fileURLToPath(
  new URL("./jsx-runtime-fallback.js", import.meta.url)
);

/**
 * The subset of a Vite plugin used here, declared locally so this file does not
 * depend on type resolution of the `vite` package (structurally compatible
 * with Vite's `Plugin`).
 */
export interface WpReactExternalsPlugin {
  name: string;
  apply: "build";
  enforce: "pre";
  resolveId: (source: string) => string | null;
  load: (id: string) => string | null;
}

export default function wpReactExternals(): WpReactExternalsPlugin {
  return {
    name: "wp-react-externals",
    apply: "build",
    enforce: "pre",
    resolveId(source) {
      return MODULES.has(source) ? PREFIX + source : null;
    },
    load(id) {
      if (!id.startsWith(PREFIX)) return null;
      const source = id.slice(PREFIX.length);
      const entry = MODULES.get(source);
      if (!entry) return null;
      const { global, load } = entry;

      const names = Object.keys(load()).filter(
        (name) =>
          name !== "default" &&
          !name.startsWith("__") &&
          /^[A-Za-z_$][\w$]*$/.test(name)
      );

      const header =
        source === "react/jsx-runtime"
          ? [
              `import { createJsxRuntime } from ${JSON.stringify(JSX_FALLBACK_PATH)};`,
              `const g = window.${global} ?? createJsxRuntime(window.React);`,
            ]
          : [`const g = window.${global};`];

      return [
        ...header,
        `export default g;`,
        ...names.map((name) => `export const ${name} = g.${name};`),
      ].join("\n");
    },
  };
}
