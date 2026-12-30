import { handleApiRequest } from './apiRouter.js';
import { getClientIp } from './authGuard.js';
import { parseJsonBody } from './parseBody.js';

/** Adapts a Vercel Node request to the shared API router. */
export async function vercelApiHandler(req, res) {
  res.setHeader('Content-Type', 'application/json');
  try {
    const body = ['POST', 'PUT', 'PATCH'].includes(String(req.method).toUpperCase())
      ? await parseJsonBody(req)
      : undefined;
    const result = await handleApiRequest({
      method: req.method,
      url: req.url,
      headers: req.headers,
      body,
      ip: getClientIp(req),
    });
    if (!result) return res.status(404).json({ success: false, message: 'Not found' });
    return res.status(result.status).json(result.json);
  } catch (err) {
    console.error('Vercel API error:', err);
    return res.status(500).json({ success: false, message: err?.message || 'Server error' });
  }
}
