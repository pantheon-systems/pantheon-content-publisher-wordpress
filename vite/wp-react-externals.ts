import { createRequire } from "node:module";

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
 * Admin::enqueueWordPressReact; WordPress 6.6+ is required because
 * window.ReactJSXRuntime only exists from 6.6). Each generated module throws a
 * clear error at load if a global, or an export the bundle was built against,
 * is missing from the React WordPress provides.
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

// Exports that are still re-exported but not required at load: test/dev-only
// helpers and legacy APIs that React 19 removes. WordPress may legitimately
// lack them (older production builds, or React 19), and the app does not call
// them.
const OPTIONAL_EXPORTS = new Set([
  "act",
  "unstable_act",
  "createFactory",
  "render",
  "hydrate",
  "unmountComponentAtNode",
  "findDOMNode",
  "unstable_renderSubtreeIntoContainer",
]);

/**
 * The subset of a Vite plugin used here, declared locally so this file does not
 * depend on type resolution of the `vite` package (structurally compatible
 * with Vite's `Plugin`).
 */
export interface WpReactExternalsPlugin {
  name: string;
  apply: "build";
  enforce: "pre";
  resolveId: (...args: [string]) => string | null;
  load: (...args: [string]) => string | null;
}

/**
 * Source of the virtual module that re-exports a WordPress-provided global.
 * Throws at load (in the browser) if the global or any export the build saw is
 * missing, instead of leaving an `undefined` import to fail later. Names in
 * OPTIONAL_EXPORTS are exported but not required.
 */
export function generateShim(source: string): string | null {
  const entry = MODULES.get(source);
  if (!entry) return null;
  const { global, load } = entry;

  const names = Object.keys(load()).filter(
    (name) =>
      name !== "default" &&
      !name.startsWith("__") &&
      /^[A-Za-z_$][\w$]*$/.test(name)
  );
  const required = names.filter((name) => !OPTIONAL_EXPORTS.has(name));
  const hint =
    "This plugin needs the React provided by WordPress 6.6 or later.";
  const prefix = "Pantheon Content Publisher: ";

  return [
    `const g = window.${global};`,
    `if (!g) throw new Error(${JSON.stringify(`${prefix}window.${global} is not available. ${hint}`)});`,
    `const missing = ${JSON.stringify(required)}.filter((n) => typeof g[n] === "undefined");`,
    `if (missing.length) throw new Error(${JSON.stringify(`${prefix}window.${global} is missing: `)} + missing.join(", ") + ${JSON.stringify(`. ${hint}`)});`,
    `export default g;`,
    ...names.map((name) => `export const ${name} = g.${name};`),
  ].join("\n");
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
      return generateShim(id.slice(PREFIX.length));
    },
  };
}
