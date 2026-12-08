import { describe, expect, it } from "vitest";
import React from "react";
import * as ReactDOMBase from "react-dom";
import * as ReactDOMClient from "react-dom/client";
import * as jsxRuntime from "react/jsx-runtime";
import { generateShim } from "../../vite/wp-react-externals.ts";

// Evaluate a generated ES module body against a fake `window`.
function runShim(source, fakeWindow) {
  const code = generateShim(source);
  const body = code
    .replace(/^export default g;$/m, "exports.default = g;")
    .replace(/^export const (\w+) = (.*);$/gm, "exports.$1 = $2;");
  const exports = {};
  new Function("window", "exports", body)(fakeWindow, exports);
  return exports;
}

const wp = () => ({
  React,
  ReactDOM: { ...ReactDOMBase, ...ReactDOMClient },
  ReactJSXRuntime: jsxRuntime,
});

describe("generated WordPress React shims", () => {
  it("re-export from the WordPress globals", () => {
    const win = wp();
    expect(runShim("react", win).default).toBe(React);
    expect(runShim("react", win).useState).toBe(React.useState);
    expect(runShim("react-dom/client", win).createRoot).toBe(
      ReactDOMClient.createRoot
    );
    expect(runShim("react/jsx-runtime", win).jsx).toBe(jsxRuntime.jsx);
  });

  it("returns null for modules that are not externalized", () => {
    expect(generateShim("lodash")).toBeNull();
    expect(generateShim("constructor")).toBeNull();
  });

  it.each([
    ["react", "React"],
    ["react-dom", "ReactDOM"],
    ["react/jsx-runtime", "ReactJSXRuntime"],
  ])(
    "throws a clear error when window.%s global is missing",
    (source, name) => {
      const win = wp();
      delete win[name];
      expect(() => runShim(source, win)).toThrow(
        new RegExp(`window\\.${name} is not available.*WordPress 6\\.6`)
      );
    }
  );

  it("throws listing exports that WordPress's React lacks", () => {
    const win = wp();
    win.React = { ...React, useState: undefined, useReducer: undefined };
    expect(() => runShim("react", win)).toThrow(
      /window\.React is missing: (?=.*useState)(?=.*useReducer)/
    );
  });

  it("does not require test-only or legacy exports", () => {
    const win = wp();
    const { act, unstable_act, createFactory, ...rest } = React;
    win.React = rest;
    expect(() => runShim("react", win)).not.toThrow();
    expect(runShim("react", win).createFactory).toBeUndefined();
  });
});
