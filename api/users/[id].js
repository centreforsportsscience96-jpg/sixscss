import { updateUserInSupabase, deleteUserFromSupabase } from '../../server/userApi.js';
import { parseJsonBody } from '../../server/parseBody.js';

export default async function handler(req, res) {
  res.setHeader('Content-Type', 'application/json');
  try {
    const urlParts = String(req.url || '').split('?')[0].split('/').filter(Boolean);
    const userId = req.query?.id || urlParts[urlParts.length - 1];

    if (!userId) {
      return res.status(400).json({ success: false, message: 'User ID is required' });
    }

    if (req.method === 'PUT') {
      const body = await parseJsonBody(req);
      const result = await updateUserInSupabase(userId, body);
      return res.status(result.success ? 200 : 400).json(result);
    }

    if (req.method === 'DELETE') {
      const result = await deleteUserFromSupabase(userId);
      return res.status(result.success ? 200 : 400).json(result);
    }

    res.setHeader('Allow', 'PUT, DELETE');
    return res.status(405).json({ success: false, message: `Method ${req.method} Not Allowed` });
  } catch (err) {
    console.error('Vercel /api/users/[id] error:', err);
    return res.status(500).json({ success: false, message: err?.message || 'Server error' });
  }
}
