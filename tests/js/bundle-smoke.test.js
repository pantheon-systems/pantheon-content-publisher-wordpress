// Smoke test of the production bundle with React externalized: the built
// admin app is evaluated in jsdom with React provided as window globals, the
// way WordPress provides it. Covers WordPress >= 6.6 (window.ReactJSXRuntime
// defined) and 6.5 (undefined, bundle falls back to its own jsx runtime).
// This does not replace testing in a real WordPress install.
import { execFileSync } from "node:child_process";
import { mkdtempSync, readdirSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { afterAll, beforeAll, beforeEach, describe, expect, it } from "vitest";
import React from "react";
import * as ReactDOMBase from "react-dom";
import * as ReactDOMClient from "react-dom/client";
import * as realRuntime from "react/jsx-runtime";

let outDir;
let code;

beforeAll(() => {
  outDir = mkdtempSync(join(tmpdir(), "cpub-bundle-"));
  execFileSync(
    "npx",
    [
      "vite",
      "build",
      "--outDir",
      outDir,
      "--emptyOutDir",
      "--logLevel",
      "error",
    ],
    {
      cwd: process.cwd(),
      stdio: "pipe",
      env: { ...process.env, NODE_ENV: "production" },
    }
  );
  const file = readdirSync(outDir).find((f) => f.endsWith(".js"));
  code = readFileSync(join(outDir, file), "utf8");
}, 180000);

afterAll(() => {
  if (outDir) rmSync(outDir, { recursive: true, force: true });
});

beforeEach(() => {
  document.body.innerHTML = '<div id="content-pub-root"></div>';
  window.location.hash = "";
  window.React = React;
  window.ReactDOM = { ...ReactDOMBase, ...ReactDOMClient };
  window.CPUB_BOOTSTRAP = {
    rest_url: "http://localhost/wp-json/pantheon-content-publisher/v1",
    nonce: "x",
    site_url: "http://localhost",
    assets_url: "http://localhost/assets",
    plugin_main_page:
      "http://localhost/wp-admin/admin.php?page=pantheon-content-publisher",
    is_pcc_configured: false,
    acf_active: false,
    available_post_types: [],
    configured: {
      collection_url: "",
      collection_id: "",
      publish_as: "post",
      webhook: { url: "", notice_dismissed: false },
    },
  };
});

async function renderBundle() {
  // Indirect eval runs the bundle as a classic script in the global scope.
  (0, eval)(code);
  await expect
    .poll(() => document.getElementById("content-pub-root").textContent, {
      timeout: 5000,
    })
    .toContain("Content Publisher");
}

describe("production bundle with externalized React", () => {
  it("does not inline React", () => {
    expect(code).not.toContain("react.element");
    expect(code).not.toContain("__reactFiber");
    expect(code).toContain("window.React");
    expect(code).toContain("window.ReactJSXRuntime");
  });

  it("renders with window.ReactJSXRuntime provided (WordPress 6.6+)", async () => {
    window.ReactJSXRuntime = realRuntime;
    await renderBundle();
  });

  it("renders with window.ReactJSXRuntime undefined (WordPress 6.5)", async () => {
    delete window.ReactJSXRuntime;
    expect(window.ReactJSXRuntime).toBeUndefined();
    await renderBundle();
    // The fallback must not publish a global.
    expect(window.ReactJSXRuntime).toBeUndefined();
  });
});
