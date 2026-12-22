import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';

// Vite plugin serving the backend API in development through the same router
// used by server.js and the Vercel functions (server/apiRouter.js).
function backendApiPlugin() {
  return {
    name: 'backend-api-plugin',
    configureServer(server: any) {
      server.middlewares.use(async (req: any, res: any, next: any) => {
        if (!req.url?.startsWith('/api/')) return next();

        const readBody = () =>
          new Promise<any>((resolve) => {
            let body = '';
            req.on('data', (chunk: any) => (body += chunk));
            req.on('end', () => {
              try {
                resolve(body ? JSON.parse(body) : {});
              } catch {
                resolve({});
              }
            });
          });

        try {
          const { handleApiRequest } = await import('./server/apiRouter.js');
          const { getClientIp } = await import('./server/authGuard.js');
          const body = ['POST', 'PUT', 'PATCH'].includes(req.method) ? await readBody() : undefined;
          const result = await handleApiRequest({
            method: req.method,
            url: req.url,
            headers: req.headers,
            body,
            ip: getClientIp(req),
          });
          if (!result) return next();
          res.statusCode = result.status;
          res.setHeader('Content-Type', 'application/json');
          res.end(JSON.stringify(result.json));
        } catch (err: any) {
          res.statusCode = 500;
          res.setHeader('Content-Type', 'application/json');
          res.end(JSON.stringify({ success: false, message: err?.message || 'Server error' }));
        }
      });
    },
  };
}

// https://vitejs.dev/config/
export default defineConfig({
  plugins: [react(), backendApiPlugin()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './src'),
    },
    dedupe: ['react', 'react-dom'],
  },
  build: {
    rollupOptions: {
      output: {
        manualChunks(id) {
          if (!id.includes('node_modules')) return;
          if (id.includes('recharts') || id.includes('d3-') || id.includes('victory-vendor') || id.includes('decimal.js')) {
            return 'charts';
          }
          if (id.includes('@supabase')) {
            return 'supabase';
          }
          if (id.includes('lucide-react')) {
            return 'icons';
          }
          if (id.includes('qrcode.react')) {
            return 'qr';
          }
          if (id.includes('react-dom') || id.includes('react') || id.includes('scheduler')) {
            return 'react-vendor';
          }
        },
      },
    },
  },
  server: {
    port: 5173,
    host: true,
  },
});
