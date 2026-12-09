import { getUsersFromSupabase, createUserInSupabase } from '../server/userApi.js';
import { parseJsonBody } from '../server/parseBody.js';

export default async function handler(req, res) {
  res.setHeader('Content-Type', 'application/json');
  try {
    if (req.method === 'GET') {
      const result = await getUsersFromSupabase();
      return res.status(result.success ? 200 : 500).json(result);
    }

    if (req.method === 'POST') {
      const body = await parseJsonBody(req);
      const result = await createUserInSupabase(body);
      return res.status(result.success ? 201 : 400).json(result);
    }

    res.setHeader('Allow', 'GET, POST');
    return res.status(405).json({ success: false, message: `Method ${req.method} Not Allowed` });
  } catch (err) {
    console.error('Vercel /api/users error:', err);
    return res.status(500).json({ success: false, message: err?.message || 'Server error' });
  }
}
