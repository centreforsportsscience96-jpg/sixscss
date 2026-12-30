/**
 * Mentor-schedule import (legacy ajax_import_mentor_allocation.php): finds the header row (Intern Name +
 * Week 1–4 / date-block columns, optional College), matches each row to an active cohort intern and each
 * week cell to a mentor, and returns a preview. Nothing is saved here; the coordinator reviews the preview
 * and saves through the bulk mentor save. Pure functions, ported with the legacy scores and thresholds.
 */

/** PHP similar_text() percentage. */
export function similarTextPercent(a, b) {
  const sim = (s1, s2) => {
    if (!s1.length || !s2.length) return 0;
    let max = 0;
    let p1 = 0;
    let p2 = 0;
    for (let i = 0; i < s1.length; i += 1) {
      for (let j = 0; j < s2.length; j += 1) {
        let k = 0;
        while (i + k < s1.length && j + k < s2.length && s1[i + k] === s2[j + k]) k += 1;
        if (k > max) {
          max = k;
          p1 = i;
          p2 = j;
        }
      }
    }
    if (!max) return 0;
    return max + sim(s1.slice(0, p1), s2.slice(0, p2)) + sim(s1.slice(p1 + max), s2.slice(p2 + max));
  };
  const total = a.length + b.length;
  return total ? (sim(a, b) * 2 * 100) / total : 0;
}

export function nameKey(value) {
  return String(value ?? '').trim().toLowerCase().replace(/\s+/g, ' ').replace(/[^a-z0-9]+/g, '');
}

function nameTokens(value) {
  const skip = new Set(['mr', 'mrs', 'ms', 'miss', 'dr', 'prof']);
  const out = new Set();
  for (const part of String(value ?? '').trim().toLowerCase().split(/[^a-z0-9]+/)) {
    if (part.length <= 1 || skip.has(part)) continue;
    out.add(part);
  }
  return [...out];
}

export function collegeMatchScore(excelCollege, systemCollege) {
  const a = nameKey(excelCollege);
  const b = nameKey(systemCollege);
  if (!a || !b) return 0;
  if (a === b) return 100;
  if (a.includes(b) || b.includes(a)) return 80;
  const pct = similarTextPercent(a, b);
  return pct >= 82 ? Math.trunc(pct) : 0;
}

export function nameMatchScore(excelName, systemName) {
  const a = nameKey(excelName);
  const b = nameKey(systemName);
  if (!a || !b) return 0;
  if (a === b) return 100;
  if (b.includes(a) || a.includes(b)) return 94;
  const ex = nameTokens(excelName);
  const sy = nameTokens(systemName);
  if (ex.length && sy.length) {
    const sySet = new Set(sy);
    const exSet = new Set(ex);
    const exInSy = ex.filter((t) => sySet.has(t)).length;
    if (exInSy === ex.length) return 92;
    const syInEx = sy.filter((t) => exSet.has(t)).length;
    if (syInEx === sy.length) return 90;
    if (Math.max(exInSy / ex.length, syInEx / sy.length) >= 0.75) return 84;
  }
  const pct = similarTextPercent(a, b);
  return pct >= 82 ? Math.trunc(pct) : 0;
}

export function resolveIntern(excelName, excelCollege, interns) {
  const candidates = [];
  for (const intern of interns) {
    const score = nameMatchScore(excelName, intern.name);
    if (score < 80) continue;
    candidates.push({ intern, score, collegeScore: collegeMatchScore(excelCollege, intern.college) });
  }
  if (!candidates.length) return { matches: [], message: 'Intern not found in the selected active cohort.' };
  candidates.sort((x, y) => (x.score === y.score ? y.collegeScore - x.collegeScore : y.score - x.score));
  const bestScore = candidates[0].score;
  let best = candidates.filter((c) => c.score >= bestScore - 4);
  if (best.length > 1 && String(excelCollege).trim()) {
    const bestCollege = Math.max(...best.map((c) => c.collegeScore));
    if (bestCollege > 0) best = best.filter((c) => c.collegeScore === bestCollege);
  }
  const matches = best.map((c) => c.intern);
  if (matches.length > 1) {
    return {
      matches,
      message: String(excelCollege).trim()
        ? 'Multiple active interns still match this name and college.'
        : 'Multiple active interns match this name. Add a College column to disambiguate.',
    };
  }
  return { matches, message: '' };
}

function resolveMentorFuzzy(raw, mentors) {
  const candidates = [];
  for (const m of mentors) {
    const score = nameMatchScore(raw, m.name);
    if (score >= 80) candidates.push({ m, score });
  }
  if (!candidates.length) return [];
  candidates.sort((x, y) => y.score - x.score);
  const bestScore = candidates[0].score;
  return candidates.filter((c) => c.score >= bestScore - 6).map((c) => c.m);
}

export function departmentKind(value) {
  const key = nameKey(value);
  const lc = String(value ?? '').trim().toLowerCase();
  if (['snc', 'sc', 'sandc', 'strengthconditioning', 'strengthandconditioning'].includes(key)) return 'snc';
  if (key.includes('strength') && key.includes('conditioning')) return 'snc';
  if (/s\s*&\s*c/i.test(lc)) return 'snc';
  return '';
}

export function headerKey(value) {
  return String(value ?? '')
    .trim()
    .toLowerCase()
    .replace(/[\u2013\u2014\u2212]/g, '-')
    .replace(/\b(\d+)(st|nd|rd|th)\b/g, '$1')
    .replace(/[^a-z0-9]+/g, '');
}

/** Week number for a header cell: "Week N", or the legacy June date-block headers (8–13, 15–20, 22–27, 29–30). */
export function weekForHeader(value) {
  const key = headerKey(value);
  if (!key) return 0;
  const m = key.match(/week0*([1-4])/);
  if (m) return Number(m[1]);
  const june = key.includes('june') || key.includes('jun');
  if ((key.includes('8') && key.includes('13')) || (june && key.includes('813'))) return 1;
  if ((key.includes('15') && key.includes('20')) || (june && key.includes('1520'))) return 2;
  if ((key.includes('22') && key.includes('27')) || (june && key.includes('2227'))) return 3;
  if ((key.includes('29') && key.includes('30')) || (june && key.includes('2930'))) return 4;
  return 0;
}

function findHeader(rows) {
  for (let idx = 0; idx < rows.length; idx += 1) {
    const row = rows[idx] || [];
    let nameCol = -1;
    let collegeCol = -1;
    const weekCols = {};
    row.forEach((cell, col) => {
      const h = headerKey(cell);
      if (nameCol < 0 && (h === 'internname' || h === 'name' || h.includes('internname') || (h.includes('intern') && h.includes('name')))) {
        nameCol = col;
        return;
      }
      if (collegeCol < 0 && (h === 'college' || h.includes('college') || h.includes('institution'))) {
        collegeCol = col;
        return;
      }
      const w = weekForHeader(cell);
      if (w >= 1 && w <= 4) weekCols[w] = col;
    });
    if (nameCol >= 0 && Object.keys(weekCols).length) return { headerIndex: idx, nameCol, collegeCol, weekCols };
  }
  return null;
}

/**
 * @param rows        sheet rows (arrays of strings)
 * @param interns     [{ id, name, college }] active cohort interns (certificate not issued)
 * @param mentors     [{ id, name, aliases?: string[], departments?: string[] }]
 */
export function buildMentorImportPreview(rows, interns, mentors) {
  if (!rows?.length) return { ok: false, message: 'The uploaded file has no rows.' };
  const header = findHeader(rows);
  if (!header) return { ok: false, message: 'Could not find a header row with Intern Name and date-block columns.' };

  const byName = new Map();
  const sncMentors = new Map();
  for (const m of mentors) {
    for (const alias of [m.name, ...(m.aliases || [])]) {
      const k = nameKey(alias);
      if (!k) continue;
      if (!byName.has(k)) byName.set(k, new Map());
      byName.get(k).set(m.id, m);
    }
    if ((m.departments || []).some((d) => departmentKind(d) === 'snc')) sncMentors.set(m.id, m);
  }

  const preview = [];
  const unmatched = [];
  const invalid = [];
  let processed = 0;
  let matchedRows = 0;
  let assignments = 0;

  for (let r = header.headerIndex + 1; r < rows.length; r += 1) {
    const row = rows[r] || [];
    const excelName = String(row[header.nameCol] ?? '').trim();
    if (!excelName) continue;
    processed += 1;
    const rowNumber = r + 1;
    const excelCollege = header.collegeCol >= 0 ? String(row[header.collegeCol] ?? '').trim() : '';
    const weeks = {};
    for (let w = 1; w <= 4; w += 1) weeks[w] = { raw: '', mentor_id: null, mentor_name: '', status: 'blank', message: '', candidates: [] };

    const { matches, message } = resolveIntern(excelName, excelCollege, interns);
    if (matches.length !== 1) {
      const msg = message || 'Intern not found in the selected active cohort.';
      unmatched.push({ row_number: rowNumber, intern_name: excelName, college: excelCollege, message: msg });
      preview.push({ row_number: rowNumber, matched: false, intern_id: null, intern_name: excelName, excel_intern_name: excelName, excel_college: excelCollege, weeks, message: msg });
      continue;
    }
    matchedRows += 1;
    for (const [wStr, col] of Object.entries(header.weekCols)) {
      const w = Number(wStr);
      const raw = String(row[col] ?? '').trim();
      if (!raw) continue;
      if (departmentKind(raw)) {
        const dept = [...sncMentors.values()];
        if (dept.length === 1) {
          weeks[w] = { raw, mentor_id: dept[0].id, mentor_name: dept[0].name, status: 'valid', message: 'Resolved from Strength & Conditioning department.', candidates: [] };
          assignments += 1;
        } else if (dept.length > 1) {
          weeks[w] = { raw, mentor_id: null, mentor_name: '', status: 'department_choice', message: 'Choose a Strength & Conditioning mentor.', candidates: dept.map(({ id, name }) => ({ id, name })) };
        } else {
          const msg = 'No Strength & Conditioning mentors found in the mentor database.';
          weeks[w] = { raw, mentor_id: null, mentor_name: '', status: 'invalid', message: msg, candidates: [] };
          invalid.push({ row_number: rowNumber, intern_name: excelName, week: w, mentor_name: raw, message: msg });
        }
        continue;
      }
      let found = [...(byName.get(nameKey(raw))?.values() || [])];
      if (!found.length) found = resolveMentorFuzzy(raw, mentors);
      if (found.length === 1) {
        weeks[w] = { raw, mentor_id: found[0].id, mentor_name: found[0].name, status: 'valid', message: '', candidates: [] };
        assignments += 1;
      } else if (found.length > 1) {
        weeks[w] = { raw, mentor_id: null, mentor_name: '', status: 'department_choice', message: 'Multiple mentors match this name. Choose one.', candidates: found.map(({ id, name }) => ({ id, name })) };
      } else {
        const msg = 'Mentor not found in mentor database.';
        weeks[w] = { raw, mentor_id: null, mentor_name: '', status: 'invalid', message: msg, candidates: [] };
        invalid.push({ row_number: rowNumber, intern_name: excelName, week: w, mentor_name: raw, message: msg });
      }
    }
    const intern = matches[0];
    preview.push({ row_number: rowNumber, matched: true, intern_id: intern.id, intern_name: intern.name, excel_intern_name: excelName, excel_college: excelCollege, weeks, message: '' });
  }
  if (processed === 0) return { ok: false, message: 'No intern rows were found below the header row.' };
  return {
    ok: true,
    rows_processed: processed,
    matched_rows: matchedRows,
    successful_assignments: assignments,
    unmatched_interns: unmatched,
    invalid_mentors: invalid,
    preview_rows: preview,
  };
}
