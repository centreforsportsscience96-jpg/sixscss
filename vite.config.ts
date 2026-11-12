import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';

// Vite plugin to handle /api/users operations backed by Supabase
function usersApiPlugin() {
  return {
    name: 'users-api-plugin',
    configureServer(server: any) {
      server.middlewares.use(async (req: any, res: any, next: any) => {
        if (!req.url?.startsWith('/api/users')) {
          return next();
        }

        const { getUsersFromSupabase, createUserInSupabase, updateUserInSupabase, deleteUserFromSupabase } = await import('./server/userApi.js');

        const sendJson = (statusCode: number, data: any) => {
          res.statusCode = statusCode;
          res.setHeader('Content-Type', 'application/json');
          res.end(JSON.stringify(data));
        };

        const readBody = () => new Promise<any>((resolve) => {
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
          const urlParts = req.url.split('?')[0].split('/').filter(Boolean);
          const userId = urlParts[2];

          if (req.method === 'GET') {
            const result = await getUsersFromSupabase();
            return sendJson(result.success ? 200 : 500, result);
          }

          if (req.method === 'POST') {
            const body = await readBody();
            const result = await createUserInSupabase(body);
            return sendJson(result.success ? 201 : 400, result);
          }

          if (req.method === 'PUT') {
            const body = await readBody();
            const result = await updateUserInSupabase(userId, body);
            return sendJson(result.success ? 200 : 400, result);
          }

          if (req.method === 'DELETE') {
            const result = await deleteUserFromSupabase(userId);
            return sendJson(result.success ? 200 : 400, result);
          }

          return next();
        } catch (err: any) {
          console.error('API /api/users error:', err);
          return sendJson(500, { success: false, message: err?.message || 'Server error' });
        }
      });
    },
  };
}

// https://vitejs.dev/config/
export default defineConfig({
  plugins: [react(), usersApiPlugin()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './src'),
    },
  },
  server: {
    port: 5173,
    host: true,
  },
});
