import { describe, expect, it, vi } from "vitest";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import * as realRuntime from "react/jsx-runtime";
import * as realDevRuntime from "react/jsx-dev-runtime";
import { createJsxRuntime } from "../../vite/jsx-runtime-fallback.js";

const fallback = createJsxRuntime(React);

// The parts of an element that matter to React, independent of internals.
const shape = (el) => ({
  type: el.type,
  key: el.key,
  ref: el.ref,
  props: el.props,
});

describe("jsx-runtime fallback", () => {
  it("re-uses React.Fragment", () => {
    expect(fallback.Fragment).toBe(React.Fragment);
    expect(fallback.Fragment).toBe(realRuntime.Fragment);
  });

  it("matches jsx() for plain props and a single child", () => {
    const props = { className: "a", id: "x", children: "hello" };
    expect(shape(fallback.jsx("div", props))).toEqual(
      shape(realRuntime.jsx("div", props))
    );
  });

  it("matches jsx() without children", () => {
    const props = { className: "a" };
    expect(shape(fallback.jsx("span", props))).toEqual(
      shape(realRuntime.jsx("span", props))
    );
  });

  it("passes the key argument through (stringified)", () => {
    const props = { children: "x" };
    const mine = fallback.jsx("li", props, 7);
    expect(mine.key).toBe("7");
    expect(shape(mine)).toEqual(shape(realRuntime.jsx("li", props, 7)));
    expect(fallback.jsx("li", props).key).toBeNull();
  });

  it("keeps ref and does not leak key into props", () => {
    const ref = React.createRef();
    const props = { ref, children: "x" };
    const mine = fallback.jsx("div", props, "k");
    expect(mine.ref).toBe(ref);
    expect(mine.key).toBe("k");
    expect(shape(mine)).toEqual(shape(realRuntime.jsx("div", props, "k")));
  });

  it("matches jsxs() with an array of static children", () => {
    const props = { children: [fallback.jsx("b", { children: "1" }), "two"] };
    const mine = fallback.jsxs("p", props);
    const real = realRuntime.jsxs("p", props);
    expect(shape(mine)).toEqual(shape(real));
    expect(Array.isArray(mine.props.children)).toBe(true);
  });

  it("does not warn about missing keys for jsxs() static children", () => {
    const spy = vi.spyOn(console, "error").mockImplementation(() => {});
    const children = [
      fallback.jsx("i", { children: "a" }),
      fallback.jsx("i", { children: "b" }),
    ];
    renderToStaticMarkup(fallback.jsxs("div", { children }));
    expect(spy).not.toHaveBeenCalled();
    spy.mockRestore();
  });

  it("matches the dev runtime jsxDEV()", () => {
    const props = { children: ["a", "b"] };
    expect(shape(fallback.jsxDEV("div", props, "k", true))).toEqual(
      shape(realDevRuntime.jsxDEV("div", props, "k", true))
    );
    expect(
      shape(fallback.jsxDEV("div", { children: "a" }, undefined, false))
    ).toEqual(
      shape(realDevRuntime.jsxDEV("div", { children: "a" }, undefined, false))
    );
  });

  it("supports Fragment and components", () => {
    function Greeting({ name }) {
      return fallback.jsxs(fallback.Fragment, {
        children: [
          fallback.jsx("h1", { children: ["Hi ", name] }),
          fallback.jsx("p", { children: "bye" }),
        ],
      });
    }
    function RealGreeting({ name }) {
      return realRuntime.jsxs(realRuntime.Fragment, {
        children: [
          realRuntime.jsx("h1", { children: ["Hi ", name] }),
          realRuntime.jsx("p", { children: "bye" }),
        ],
      });
    }
    expect(renderToStaticMarkup(fallback.jsx(Greeting, { name: "Ada" }))).toBe(
      renderToStaticMarkup(realRuntime.jsx(RealGreeting, { name: "Ada" }))
    );
  });

  it("applies defaultProps like the real runtime", () => {
    function Comp(props) {
      return realRuntime.jsx("i", { children: props.label });
    }
    Comp.defaultProps = { label: "default" };
    expect(shape(fallback.jsx(Comp, {}))).toEqual(
      shape(realRuntime.jsx(Comp, {}))
    );
  });
});
