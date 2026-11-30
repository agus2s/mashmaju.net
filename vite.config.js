import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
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
