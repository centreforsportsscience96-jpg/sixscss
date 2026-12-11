import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';

// Vite plugin to handle /api/users and /api/db operations backed by Supabase
function backendApiPlugin() {
  return {
    name: 'backend-api-plugin',
    configureServer(server: any) {
      server.middlewares.use(async (req: any, res: any, next: any) => {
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

        // 1. /api/users endpoints
        if (req.url?.startsWith('/api/users')) {
          const { getUsersFromSupabase, createUserInSupabase, updateUserInSupabase, deleteUserFromSupabase } = await import('./server/userApi.js');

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
        }

        // 2. /api/db endpoints
        if (req.url?.startsWith('/api/db')) {
          const { getTablesStatus, getTableRecords, insertTableRecord, updateTableRecord, deleteTableRecord } = await import('./server/dbApi.js');

          try {
            const [pathWithoutQuery, queryString] = (req.url || '').split('?');
            const urlParts = pathWithoutQuery.split('/').filter(Boolean); // ['api', 'db', ...table, ...id]

            if (urlParts.length === 3 && urlParts[2] === 'status') {
              const result = await getTablesStatus();
              return sendJson(200, result);
            }

            const table = urlParts[2];
            const id = urlParts[3];

            if (!table) {
              return sendJson(400, { success: false, message: 'Table name is required' });
            }

            if (req.method === 'GET') {
              const urlParams = new URLSearchParams(queryString || '');
              const options: any = {};
              if (urlParams.get('select')) options.select = urlParams.get('select');
              if (urlParams.get('orderBy')) options.orderBy = urlParams.get('orderBy');
              if (urlParams.get('ascending')) options.ascending = urlParams.get('ascending') === 'true';
              if (urlParams.get('limit')) options.limit = parseInt(urlParams.get('limit') || '100', 10);
              const eq: Record<string, string> = {};
              urlParams.forEach((val, key) => {
                if (key.startsWith('eq_')) eq[key.slice(3)] = val;
              });
              if (Object.keys(eq).length > 0) options.eq = eq;

              const result = await getTableRecords(table, options);
              return sendJson(result.success ? 200 : 500, result);
            }

            if (req.method === 'POST') {
              const urlParams = new URLSearchParams(queryString || '');
              const onConflict = urlParams.get('onConflict') || '';
              const body = await readBody();
              const result = await insertTableRecord(table, body, onConflict);
              return sendJson(result.success ? 201 : 400, result);
            }

            if (req.method === 'PUT') {
              if (!id) return sendJson(400, { success: false, message: 'ID is required for update' });
              const body = await readBody();
              const result = await updateTableRecord(table, id, body);
              return sendJson(result.success ? 200 : 400, result);
            }

            if (req.method === 'DELETE') {
              if (!id) return sendJson(400, { success: false, message: 'ID is required for delete' });
              const result = await deleteTableRecord(table, id);
              return sendJson(result.success ? 200 : 400, result);
            }

            return next();
          } catch (err: any) {
            console.error('API /api/db error:', err);
            return sendJson(500, { success: false, message: err?.message || 'Server error' });
          }
        }

        // 3. /api/pincode/:pin lookup proxy (avoids browser CORS issues with India Post API)
        if (req.url?.startsWith('/api/pincode/')) {
          try {
            const { lookupIndianPincode } = await import('./server/pincodeApi.js');
            const urlParts = req.url.split('?')[0].split('/').filter(Boolean);
            const pin = urlParts[2] || '';
            const result = await lookupIndianPincode(pin);
            return sendJson(result.success ? 200 : 404, result);
          } catch (err: any) {
            return sendJson(500, { success: false, message: err?.message || 'Postal lookup failed' });
          }
        }

        return next();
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
