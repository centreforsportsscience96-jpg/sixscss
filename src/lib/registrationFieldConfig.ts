import { apiLoadAppSetting } from './db';

/**
 * IT-calibrated public registration field overrides (IT Forms → "Registration Form Fields").
 *
 * Mirrors legacy api_get_registration_config.php: the public form keeps its own layout and only takes the
 * label and option list for each `field_key` from the saved configuration. The "level" options are fixed by
 * legacy and always forced to LEVEL_OF_PLAY_OPTIONS regardless of what is saved.
 */
export const REGISTRATION_FIELDS_SETTING_KEY = 'it_reg_fields';

export const LEVEL_OF_PLAY_OPTIONS = [
  'International',
  'National',
  'State',
  'District',
  'Institutional (School / College / Club)',
];

export interface RegistrationFieldOverride {
  label?: string;
  options?: string[];
}

export type RegistrationFieldOverrides = Record<string, RegistrationFieldOverride>;

export function buildRegistrationFieldOverrides(rows: unknown): RegistrationFieldOverrides {
  const out: RegistrationFieldOverrides = {};
  if (!Array.isArray(rows)) return out;
  for (const row of rows as any[]) {
    const key = typeof row?.field_key === 'string' ? row.field_key.trim() : '';
    if (!key) continue;
    const label = typeof row.field_label === 'string' && row.field_label.trim() ? row.field_label.trim() : undefined;
    let options = Array.isArray(row.field_options)
      ? row.field_options.map((o: unknown) => String(o ?? '').trim()).filter(Boolean)
      : undefined;
    if (key === 'level') {
      options = [...LEVEL_OF_PLAY_OPTIONS];
    }
    out[key] = {
      label: key === 'level' ? 'Level of Play' : label,
      options: options && options.length ? options : undefined,
    };
  }
  return out;
}

export async function loadRegistrationFieldOverrides(): Promise<RegistrationFieldOverrides> {
  const res = await apiLoadAppSetting<unknown>(REGISTRATION_FIELDS_SETTING_KEY);
  if (!res.success || !res.found) return {};
  return buildRegistrationFieldOverrides(res.value);
}

export function overrideLabel(map: RegistrationFieldOverrides, key: string, fallback: string): string {
  return map[key]?.label || fallback;
}

export function overrideOptions(map: RegistrationFieldOverrides, key: string, fallback: string[]): string[] {
  return map[key]?.options || fallback;
}
