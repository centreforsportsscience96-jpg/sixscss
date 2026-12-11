export interface PostalLookupResult {
  success: boolean;
  postalCode: string;
  city: string;
  state: string;
  message?: string;
}

const PIN_PREFIX_METRO_CITY: Array<[RegExp, string, string]> = [
  [/^110/, 'New Delhi', 'Delhi'],
  [/^121/, 'Faridabad', 'Haryana'],
  [/^122/, 'Gurugram', 'Haryana'],
  [/^160/, 'Chandigarh', 'Chandigarh'],
  [/^2013/, 'Noida', 'Uttar Pradesh'],
  [/^226/, 'Lucknow', 'Uttar Pradesh'],
  [/^302/, 'Jaipur', 'Rajasthan'],
  [/^380/, 'Ahmedabad', 'Gujarat'],
  [/^400/, 'Mumbai', 'Maharashtra'],
  [/^411/, 'Pune', 'Maharashtra'],
  [/^440/, 'Nagpur', 'Maharashtra'],
  [/^500/, 'Hyderabad', 'Telangana'],
  [/^560/, 'Bengaluru', 'Karnataka'],
  [/^570/, 'Mysuru', 'Karnataka'],
  [/^575/, 'Mangaluru', 'Karnataka'],
  [/^600/, 'Chennai', 'Tamil Nadu'],
  [/^620/, 'Tiruchirappalli', 'Tamil Nadu'],
  [/^625/, 'Madurai', 'Tamil Nadu'],
  [/^641/, 'Coimbatore', 'Tamil Nadu'],
  [/^682/, 'Kochi', 'Kerala'],
  [/^695/, 'Thiruvananthapuram', 'Kerala'],
  [/^700/, 'Kolkata', 'West Bengal'],
  [/^751/, 'Bhubaneswar', 'Odisha'],
  [/^781/, 'Guwahati', 'Assam'],
  [/^800/, 'Patna', 'Bihar'],
];

const PIN_2DIGIT_STATE: Record<string, string> = {
  '11': 'Delhi',
  '12': 'Haryana',
  '13': 'Haryana',
  '14': 'Punjab',
  '15': 'Punjab',
  '16': 'Chandigarh',
  '17': 'Himachal Pradesh',
  '18': 'Jammu and Kashmir',
  '19': 'Jammu and Kashmir',
  '20': 'Uttar Pradesh',
  '21': 'Uttar Pradesh',
  '22': 'Uttar Pradesh',
  '23': 'Uttar Pradesh',
  '24': 'Uttar Pradesh',
  '25': 'Uttar Pradesh',
  '26': 'Uttarakhand',
  '27': 'Uttar Pradesh',
  '28': 'Uttar Pradesh',
  '30': 'Rajasthan',
  '31': 'Rajasthan',
  '32': 'Rajasthan',
  '33': 'Rajasthan',
  '34': 'Rajasthan',
  '36': 'Gujarat',
  '37': 'Gujarat',
  '38': 'Gujarat',
  '39': 'Gujarat',
  '40': 'Maharashtra',
  '41': 'Maharashtra',
  '42': 'Maharashtra',
  '43': 'Maharashtra',
  '44': 'Maharashtra',
  '45': 'Madhya Pradesh',
  '46': 'Madhya Pradesh',
  '47': 'Madhya Pradesh',
  '48': 'Madhya Pradesh',
  '49': 'Chhattisgarh',
  '50': 'Telangana',
  '51': 'Andhra Pradesh',
  '52': 'Andhra Pradesh',
  '53': 'Andhra Pradesh',
  '56': 'Karnataka',
  '57': 'Karnataka',
  '58': 'Karnataka',
  '59': 'Karnataka',
  '60': 'Tamil Nadu',
  '61': 'Tamil Nadu',
  '62': 'Tamil Nadu',
  '63': 'Tamil Nadu',
  '64': 'Tamil Nadu',
  '67': 'Kerala',
  '68': 'Kerala',
  '69': 'Kerala',
  '70': 'West Bengal',
  '71': 'West Bengal',
  '72': 'West Bengal',
  '73': 'West Bengal',
  '74': 'West Bengal',
  '75': 'Odisha',
  '76': 'Odisha',
  '77': 'Odisha',
  '78': 'Assam',
  '79': 'North Eastern States',
  '80': 'Bihar',
  '81': 'Jharkhand',
  '82': 'Jharkhand',
  '83': 'Jharkhand',
  '84': 'Bihar',
  '85': 'Bihar',
};

const lookupCache = new Map<string, PostalLookupResult>();

function resolveFallbackFromPrefix(pin: string): { city: string; state: string } | null {
  for (const [re, city, state] of PIN_PREFIX_METRO_CITY) {
    if (re.test(pin)) return { city, state };
  }
  const state = PIN_2DIGIT_STATE[pin.slice(0, 2)];
  return state ? { city: '', state } : null;
}

export async function lookupPostalCode(
  rawPin: string,
  signal?: AbortSignal
): Promise<PostalLookupResult> {
  const pin = String(rawPin || '').replace(/[^0-9]/g, '').slice(0, 6);
  if (!/^\d{6}$/.test(pin)) {
    return { success: false, postalCode: pin, city: '', state: '', message: 'Enter a 6-digit PIN code' };
  }

  const cached = lookupCache.get(pin);
  if (cached) return cached;

  // 1. Server/Vercel API endpoint backed by India Post (CORS-free, exact District + State)
  try {
    const res = await fetch(`/api/pincode/${encodeURIComponent(pin)}`, { signal });
    const data = await res.json().catch(() => null);
    if (res.ok && data?.success && (data.city || data.state)) {
      const result: PostalLookupResult = {
        success: true,
        postalCode: pin,
        city: String(data.city || '').trim(),
        state: String(data.state || '').trim(),
      };
      lookupCache.set(pin, result);
      return result;
    }
    if (res.status === 404 && data?.message && !/not allowed/i.test(data.message)) {
      return { success: false, postalCode: pin, city: '', state: '', message: data.message };
    }
  } catch (err: any) {
    if (err?.name === 'AbortError') throw err;
  }

  // 2. Direct CORS-enabled fallback (Zippopotam.us + Indian metro/state prefix refinement)
  const prefixMatch = resolveFallbackFromPrefix(pin);
  try {
    const res = await fetch(`https://api.zippopotam.us/IN/${encodeURIComponent(pin)}`, { signal });
    if (res.ok) {
      const json = await res.json().catch(() => null);
      const place = Array.isArray(json?.places) ? json.places[0] : null;
      if (place) {
        const result: PostalLookupResult = {
          success: true,
          postalCode: pin,
          city: prefixMatch?.city || String(place['place name'] || '').trim(),
          state: String(place.state || prefixMatch?.state || '').trim(),
        };
        lookupCache.set(pin, result);
        return result;
      }
    }
  } catch (err: any) {
    if (err?.name === 'AbortError') throw err;
  }

  if (prefixMatch && (prefixMatch.city || prefixMatch.state)) {
    const result: PostalLookupResult = {
      success: true,
      postalCode: pin,
      city: prefixMatch.city,
      state: prefixMatch.state,
    };
    lookupCache.set(pin, result);
    return result;
  }

  return {
    success: false,
    postalCode: pin,
    city: '',
    state: '',
    message: 'Postal code not found — please enter City and State manually.',
  };
}
