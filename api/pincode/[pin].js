import { lookupIndianPincode } from '../../server/pincodeApi.js';

export default async function handler(req, res) {
  res.setHeader('Content-Type', 'application/json');
  if (req.method !== 'GET') {
    res.setHeader('Allow', 'GET');
    return res.status(405).json({ success: false, message: `Method ${req.method} Not Allowed` });
  }

  try {
    const urlParts = String(req.url || '').split('?')[0].split('/').filter(Boolean);
    const pin = req.query?.pin || urlParts[urlParts.length - 1] || '';
    const result = await lookupIndianPincode(pin);
    return res.status(result.success ? 200 : 404).json(result);
  } catch (err) {
    return res.status(500).json({ success: false, message: err?.message || 'Postal lookup failed' });
  }
}
