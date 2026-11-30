import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
  base: './',
  plugins: [tailwindcss()],
  build: {
    outDir: 'assets/css',
    emptyOutDir: true,
    rollupOptions: {
      input: 'resources/css/app.css',
      output: {
        assetFileNames: '[name][extname]',
      },
    },
  },
});
