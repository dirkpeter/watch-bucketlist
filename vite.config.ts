import { execSync } from 'node:child_process';
import preact from '@preact/preset-vite';
import { defineConfig } from 'vite';

const buildId = process.env.GITHUB_SHA?.slice(0, 7)
  ?? execSync('git rev-parse --short HEAD').toString().trim();

// Frontend sources live in web/, the build goes to dist/. The deploy workflow
// combines dist/ with public/ (PHP entry points) into httpdocs/.
export default defineConfig({
  root: 'web',
  define: {
    __BUILD_ID__: JSON.stringify(buildId),
  },
  // Manifest, favicon and theme-init.js are copied as they are.
  publicDir: 'public',
  build: {
    outDir: '../dist',
    emptyOutDir: true,
    target: 'safari18',
  },
  plugins: [preact()],
  server: {
    // Local API: php -S localhost:8000 -t public tools/dev-router.php
    // Keep the browser's Host header, so the API's origin check (CSRF) sees
    // the same host as the Origin, like behind nginx on the server.
    proxy: {
      '/api': { target: 'http://localhost:8000', changeOrigin: false },
    },
  },
});
