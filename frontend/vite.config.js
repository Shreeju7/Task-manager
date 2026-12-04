import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// The proxy keeps the SPA and API on one origin in dev, so the httpOnly refresh cookie
// works without CORS gymnastics. Start the API with: php -S localhost:8000 -t backend/public backend/public/index.php
export default defineConfig({
  plugins: [react()],
  // server: { port: 5173, proxy: { '/api': 'http://localhost:8000' } },
  server: { port: 5173, proxy: { '/api': 'http://127.0.0.1:8000' } },
});
