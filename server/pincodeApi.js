export async function lookupIndianPincode(rawPin) {
  const pin = String(rawPin || '').replace(/[^0-9]/g, '').slice(0, 6);
  if (!/^\d{6}$/.test(pin)) {
    return { success: false, message: 'Valid 6-digit postal code is required.' };
  }

  // 1. Primary: India Post API (server-side, returns exact District & State)
  try {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 5000);
    const res = await fetch(`https://api.postalpincode.in/pincode/${pin}`, {
      signal: controller.signal,
    });
    clearTimeout(timer);

    if (res.ok) {
      const json = await res.json().catch(() => null);
      const entry = Array.isArray(json) ? json[0] : null;
      const postOffice =
        entry?.Status === 'Success' && Array.isArray(entry.PostOffice) ? entry.PostOffice[0] : null;
      if (postOffice) {
        const city = String(
          postOffice.District || postOffice.Block || postOffice.Division || postOffice.Name || ''
        ).trim();
        const state = String(postOffice.State || '').trim();
        if (city || state) {
          return {
            success: true,
            postalCode: pin,
            city,
            state,
            locality: String(postOffice.Name || '').trim(),
          };
        }
      }
      if (entry?.Status === 'Error') {
        return { success: false, message: entry.Message || 'Postal code not found.' };
      }
    }
  } catch {
    // Fall through to secondary lookup
  }

  // 2. Secondary: Zippopotam India
  try {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 5000);
    const res = await fetch(`https://api.zippopotam.us/IN/${pin}`, {
      signal: controller.signal,
    });
    clearTimeout(timer);

    if (res.ok) {
      const json = await res.json().catch(() => null);
      const place = Array.isArray(json?.places) ? json.places[0] : null;
      if (place) {
        return {
          success: true,
          postalCode: pin,
          city: String(place['place name'] || '').trim(),
          state: String(place.state || '').trim(),
        };
      }
    }
  } catch {
    // Fall through
  }

  return { success: false, message: 'Could not resolve postal code.' };
}
