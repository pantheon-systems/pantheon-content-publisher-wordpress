/**
 * Minimal replacement for `react/jsx-runtime`, built on React.createElement.
 *
 * WordPress only registers the `react-jsx-runtime` script (window.ReactJSXRuntime)
 * from 6.6. On WordPress 6.5 the bundle falls back to this implementation. It
 * deliberately never writes to a window global: the WordPress.org plugin check
 * treats an assignment to window.ReactJSXRuntime as an inlined React copy.
 *
 * Semantics follow React's jsx runtime: `key` is passed separately, children
 * come from `props.children`, and `jsxs` marks children as static so an array
 * of children is spread (no "unique key" warnings), while `jsx` passes children
 * through untouched.
 *
 * @param {import("react")} React The React object provided by WordPress.
 * @returns {{
 *   Fragment: unknown,
 *   jsx: (type: unknown, props: Record<string, unknown>, key?: unknown) => unknown,
 *   jsxs: (type: unknown, props: Record<string, unknown>, key?: unknown) => unknown,
 *   jsxDEV: (type: unknown, props: Record<string, unknown>, key?: unknown, isStatic?: boolean) => unknown,
 * }}
 */
export function createJsxRuntime(React) {
  /**
   * @param {unknown} type
   * @param {Record<string, unknown>} props
   * @param {unknown} key
   * @param {boolean} isStatic
   * @returns {unknown}
   */
  function create(type, props, key, isStatic) {
    /** @type {Record<string, unknown>} */
    const config = {};
    for (const name of Object.keys(props)) {
      if (name !== "children") {
        config[name] = props[name];
      }
    }
    if (key !== undefined) {
      config.key = key;
    }

    const children = props.children;
    if (children === undefined) {
      return React.createElement(type, config);
    }
    if (isStatic && Array.isArray(children)) {
      return React.createElement(type, config, ...children);
    }
    return React.createElement(type, config, children);
  }

  return {
    Fragment: React.Fragment,
    jsx: (type, props, key) => create(type, props, key, false),
    jsxs: (type, props, key) => create(type, props, key, true),
    jsxDEV: (type, props, key, isStatic) =>
      create(type, props, key, Boolean(isStatic)),
  };
}
