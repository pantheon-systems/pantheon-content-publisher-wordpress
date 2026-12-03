import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import autoprefixer from "autoprefixer";
import tailwindcss from "tailwindcss";
import postcssPrefixSelector from "postcss-prefix-selector";
import wpReactExternals from "./vite/wp-react-externals";

const plugins = [
  // eslint-disable-next-line @typescript-eslint/no-unsafe-call -- @vitejs/plugin-react types do not resolve in Codacy's environment (no node_modules); false positive
  react(),
  wpReactExternals(),
];

export default defineConfig(({ mode }) => ({
  plugins,
  build: {
    manifest: true,
    sourcemap: mode !== "production",
    outDir: "assets/dist/build",
    assetsDir: "",
    rollupOptions: {
      input: { "admin-app": "src/admin/main.tsx" },
    },
  },
  server: {
    port: 5173,
    strictPort: true,
    hmr: { host: "localhost" },
    cors: {
      origin: /^(https?:\/\/).+/, // allow any http(s) origin (local WP)
      methods: ["GET", "POST", "PUT", "DELETE", "PATCH", "OPTIONS"],
      allowedHeaders: ["Content-Type"],
      credentials: true,
    },
  },
  css: {
    postcss: {
      plugins: [
        tailwindcss(),
        autoprefixer(),
        postcssPrefixSelector({
          prefix: "#content-pub-root",
          transform: (prefix: string, selector: string) => {
            if (selector.startsWith("#content-pub-root")) return selector;

            if (
              selector === "html" ||
              selector === "body" ||
              selector === ":root"
            ) {
              return "#content-pub-root";
            }

            let cleaned = selector
              .replace(/^html\s+/, "")
              .replace(/^body\s+/, "")
              .replace(/^:root\s+/, "");

            if (cleaned.length === 0) {
              return "#content-pub-root";
            }

            return `${prefix} ${cleaned}`;
          },
        }),
      ],
    },
  },
}));
