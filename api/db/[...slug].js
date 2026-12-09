import {
  getTablesStatus,
  getTableRecords,
  insertTableRecord,
  updateTableRecord,
  deleteTableRecord,
} from '../../server/dbApi.js';
import { parseJsonBody } from '../../server/parseBody.js';

export default async function handler(req, res) {
  res.setHeader('Content-Type', 'application/json');
  try {
    const [pathWithoutQuery, queryString] = String(req.url || '').split('?');
    const urlParts = pathWithoutQuery.split('/').filter(Boolean); // ['api', 'db', table, id]

    if (urlParts.length === 3 && urlParts[2] === 'status') {
      const result = await getTablesStatus();
      return res.status(200).json(result);
    }

    const table = urlParts[2];
    const id = urlParts[3];

    if (!table) {
      return res.status(400).json({ success: false, message: 'Table name is required' });
    }

    if (req.method === 'GET') {
      const urlParams = new URLSearchParams(queryString || '');
      const options = {};
      if (urlParams.get('select')) options.select = urlParams.get('select');
      if (urlParams.get('orderBy')) options.orderBy = urlParams.get('orderBy');
      if (urlParams.get('ascending')) options.ascending = urlParams.get('ascending') === 'true';
      if (urlParams.get('limit')) options.limit = parseInt(urlParams.get('limit') || '100', 10);
      const eq = {};
      urlParams.forEach((val, key) => {
        if (key.startsWith('eq_')) eq[key.slice(3)] = val;
      });
      if (Object.keys(eq).length > 0) options.eq = eq;

      const result = await getTableRecords(table, options);
      return res.status(result.success ? 200 : 500).json(result);
    }

    if (req.method === 'POST') {
      const urlParams = new URLSearchParams(queryString || '');
      const onConflict = urlParams.get('onConflict') || '';
      const body = await parseJsonBody(req);
      const result = await insertTableRecord(table, body, onConflict);
      return res.status(result.success ? 201 : 400).json(result);
    }

    if (req.method === 'PUT') {
      if (!id) return res.status(400).json({ success: false, message: 'ID is required for update' });
      const body = await parseJsonBody(req);
      const result = await updateTableRecord(table, id, body);
      return res.status(result.success ? 200 : 400).json(result);
    }

    if (req.method === 'DELETE') {
      if (!id) return res.status(400).json({ success: false, message: 'ID is required for delete' });
      const result = await deleteTableRecord(table, id);
      return res.status(result.success ? 200 : 400).json(result);
    }

    res.setHeader('Allow', 'GET, POST, PUT, DELETE');
    return res.status(405).json({ success: false, message: `Method ${req.method} Not Allowed` });
  } catch (err) {
    console.error('Vercel /api/db error:', err);
    return res.status(500).json({ success: false, message: err?.message || 'Server error' });
  }
}
