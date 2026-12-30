import assert from 'node:assert/strict';
import test, { describe } from 'node:test';
import zlib from 'node:zlib';
// @ts-ignore - plain JS server modules
import * as R from '../server/internshipRules.js';
// @ts-ignore
import DEFAULTS from '../server/data/internshipAssessmentDefaults.js';
// @ts-ignore
import { buildMentorImportPreview, collegeMatchScore, nameMatchScore, resolveIntern, similarTextPercent, weekForHeader } from '../server/mentorImport.js';
// @ts-ignore
import { readXlsxRows } from '../server/xlsxReader.js';
// @ts-ignore
import { renderCertificateEmailHtml, renderCertificatePrintHtml } from '../server/internshipCertificate.js';
// @ts-ignore
import { __test as api, internApiHandler } from '../server/internApi.js';
// @ts-ignore
import { buildRegistrationSuccessBody, isValidEmail } from '../server/mailer.js';

describe('programme calendar (legacy intern_batch_month_helper / progress helpers)', () => {
  test('24 working days exclude Sundays only', () => {
    // 2026-12-01 is a Tuesday; Sundays 6, 13, 20, 27 → the 24th working day is the 28th.
    const p = R.programProgress('2026-12-01', '2026-12-19');
    assert.deepEqual(p, { days_elapsed: 17, period_end: '2026-12-28', total_days: 24 });
    assert.equal(R.isProgramComplete('2026-12-01', '2026-12-27'), false);
    assert.equal(R.isProgramComplete('2026-12-01', '2026-12-28'), true);
    assert.equal(R.programProgress('2026-12-01', '2027-02-01').days_elapsed, 24);
  });

  test('current week counts working days minus batch holidays', () => {
    assert.deepEqual(R.currentInternWeek('2026-12-01', '2026-12-19'), { week: 3, day_start: 13, day_end: 18, working_days_elapsed: 17 });
    assert.equal(R.currentInternWeek('2026-12-01', '2026-12-19', ['2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12']).week, 2);
    assert.equal(R.currentInternWeek('2026-12-01', '2027-01-30').week, 4);
    assert.equal(R.currentInternWeek('2026-12-20', '2026-12-19').week, 1);
  });

  test('batch-link codes start on the batch start date when set', () => {
    assert.equal(R.programStartDate('001/12/26', '2026-12-01', { '001/12/26': '2026-12-07' }), '2026-12-07');
    assert.equal(R.programStartDate('001/12/26', '2026-12-01', {}), '2026-12-01');
    assert.equal(R.programStartDate('01/HOS/12/26', '2026-12-01', { '01/HOS/12/26': '2026-12-07' }), '2026-12-01');
  });

  test('active cohort switches on the first Monday of the month', () => {
    assert.equal(R.activeBatchMonth('2026-12-05'), '2026-11');
    assert.equal(R.activeBatchMonth('2026-12-07'), '2026-12');
    assert.equal(R.activeBatchMonth('2027-01-02'), '2026-12');
    assert.equal(R.batchSlugForMonth('2026-12'), '12/26');
    assert.equal(R.resolveCohortMonth('bad', '2026-12'), '2026-12');
  });

  test('holidays keep only non-Sunday dates inside the 24-day batch window', () => {
    assert.deepEqual(R.filterBatchHolidays(['2026-12-06', '2026-12-08', '2026-12-30', 'nope', '2026-12-08', '2026-12-24'], '2026-12-01'), ['2026-12-08', '2026-12-24']);
  });

  test('IST date helpers', () => {
    // 2026-12-18T20:00Z is 01:30 on the 19th in India.
    assert.equal(R.istDate(Date.parse('2026-12-18T20:00:00Z')), '2026-12-19');
    assert.equal(R.istMinutes(Date.parse('2026-12-19T03:30:00Z')), 9 * 60);
  });
});

describe('attendance window and geofence (legacy save_intern_attendance.php)', () => {
  test('window closes at 10:00, or 9:30 for Manjunatha', () => {
    assert.equal(R.internAttendanceWindow('Hosmat College of Physiotherapy').close_display, '10:00 AM');
    assert.equal(R.internAttendanceWindow(' manjunatha college of physiotherapy ').close_display, '9:30 AM');
    assert.equal(R.internAttendanceWindow('x').open_display, '8:55 AM');
  });

  test('In Office at a configured location must be inside the radius', () => {
    const locations = [{ location_name: 'Main Centre', latitude: 12.97, longitude: 77.59, geofence_radius: 100 }];
    assert.equal(R.verifyGeofence({ action: 'start', startType: 'in_office', locationName: 'Main Centre', lat: 12.9705, lng: 77.59, locations }).allowed, true);
    const far = R.verifyGeofence({ action: 'start', startType: 'in_office', locationName: 'Main Centre', lat: 12.972, lng: 77.59, locations });
    assert.equal(far.allowed, false);
    assert.match(far.error, /222 meters away/);
    assert.match(R.verifyGeofence({ action: 'switch_in_office', locationName: 'Main Centre', locations }).error, /GPS coordinates are required/);
    assert.equal(R.verifyGeofence({ action: 'start', startType: 'in_office', locationName: 'Other', locations }).allowed, true);
    assert.equal(R.verifyGeofence({ action: 'start', startType: 'out_of_office', locationName: 'Main Centre', locations }).allowed, true);
    assert.ok(Math.abs(R.geoDistanceMeters(0, 0, 1, 0) - 111195) < 1);
  });
});

describe('assessments', () => {
  const pre = DEFAULTS.pre_evaluation;
  const allCorrect = Object.fromEntries(Object.entries(pre.correct).map(([n, a]) => [`q${n}`, a]));

  test('default pre-evaluation has 20 MCQs, and the public copy hides the answer key', () => {
    assert.equal(Object.keys(pre.correct).length, 20);
    const pub = R.publicPreEvaluation(pre);
    assert.equal(pub.question_count, 20);
    assert.equal(JSON.stringify(pub).includes('"correct"'), false);
  });

  test('pre-evaluation scoring: manual submit needs everything, auto-submit fills blanks', () => {
    const full = R.scorePreEvaluation(pre, { ...allCorrect, q21_text: 'a', q22_text: 'b' });
    assert.deepEqual([full.errors, full.total_marks], [[], 20]);
    const partial = R.scorePreEvaluation(pre, { q1: allCorrect.q1 });
    assert.equal(partial.errors.length, 19 + 2);
    const auto = R.scorePreEvaluation(pre, { q1: allCorrect.q1 }, true);
    assert.deepEqual([auto.errors, auto.total_marks, auto.q21_text], [[], 1, '— (Time expired)']);
    const breakdown = R.preEvaluationBreakdown(pre, { q1: allCorrect.q1, q2: 'Z' });
    assert.equal(breakdown.length, 20);
    assert.deepEqual([breakdown[0].correct, breakdown[1].correct, breakdown[1].given], [true, false, null]);
    assert.equal('correct_option' in breakdown[0], false);
  });

  test('pre-evaluation rows round-trip through the coordinator editor', () => {
    const rows = R.preEvaluationToRows(pre);
    assert.equal(rows.length, 20);
    const back = R.preEvaluationFromRows(rows, pre.subjective[21], pre.subjective[22]);
    assert.deepEqual(back.correct, Object.fromEntries(Object.entries(pre.correct).map(([k, v]) => [k, String(v).toUpperCase()])));
    assert.equal(back.sections.length, pre.sections.length);
  });

  test('final assessment: score, cleaning and the 15-minute timer', () => {
    const fin = DEFAULTS.final_assessment;
    assert.equal(fin.questions.length, 20);
    const answers = Object.fromEntries(fin.questions.map((q: any, i: number) => [`q${i + 1}`, q.answer]));
    assert.equal(R.scoreFinal(fin, answers), 20);
    assert.equal(R.scoreFinal(fin, { ...answers, q1: 'x' }), 19);
    assert.equal(R.cleanFinalAnswers(fin, { q1: 'b', q2: 'E' }).q1, 'B');
    assert.equal(R.cleanFinalAnswers(fin, { q2: 'E' }).q2, '');
    assert.equal(JSON.stringify(R.publicFinalQuestions(fin)).includes('"answer"'), false);
    const start = '2026-12-19T04:00:00Z';
    assert.equal(R.finalSecondsLeft(start, Date.parse(start) + 60_000), 840);
    assert.equal(R.finalSecondsLeft(start, Date.parse(start) + 3_600_000), 0);
    assert.equal(R.cleanFinalRows([{ question: '' }, { question: 'Q', answer: 'c', marks: '0' }])[0].answer, 'C');
  });

  test('weekly evaluation validation and rubric relabelling', () => {
    const rubric = DEFAULTS.weekly_assessments.weekly_1;
    const fields = rubric.groups.flatMap((g: any) => g.items.map((i: any) => i.field));
    const ratings = Object.fromEntries(fields.map((f: string) => [f, 4]));
    const ok = R.validateWeeklyEvaluation(rubric, 'sports_science', { ratings, week_number: 1, eval_date: '2026-12-19', mentor_name: 'M' });
    assert.deepEqual(ok.errors, []);
    assert.equal(ok.final_score, fields.length * 4);
    assert.deepEqual(Object.keys(ok.comments), R.WEEKLY_COMMENT_FIELDS.sports_science.map((x: string[]) => x[0]));
    const bad = R.validateWeeklyEvaluation(rubric, 'sports_science', { ratings: { [fields[0]]: 6 }, week_number: 5 });
    assert.ok(bad.errors.length >= fields.length + 2);
    const relabelled = R.normalizeWeeklyConfig({ weekly_1: { display_title: 'New', groups: [{ title: 'G', items: [{ label: 'L', field: 'evil' }] }] } }, DEFAULTS.weekly_assessments);
    assert.equal(relabelled.weekly_1.display_title, 'New');
    assert.equal(relabelled.weekly_1.groups[0].items[0].label, 'L');
    assert.equal(relabelled.weekly_1.groups[0].items[0].field, rubric.groups[0].items[0].field);
    assert.deepEqual(relabelled.weekly_2, DEFAULTS.weekly_assessments.weekly_2);
    assert.equal(R.EVAL_TYPE_TO_WEEKLY.snc, 'weekly_4');
  });
});

describe('feedback forms (legacy intern_feedback_submit.php)', () => {
  const qs = R.cleanFeedbackQuestions([
    { id: 'a', type: 'short', title: 'Name', required: true },
    { id: 'b', type: 'multiple_choice', title: 'Pick', options: ['X', 'Y'] },
    { id: 'c', type: 'checkboxes', title: 'Many', options: [] },
    { id: 'd', type: 'linear_scale', title: 'Rate', required: true },
    { id: '', type: 'short', title: 'dropped' },
    { id: 'e', type: 'bogus', title: 'Becomes short' },
  ]);
  test('questions are cleaned like the legacy save', () => {
    assert.equal(qs.length, 5);
    assert.deepEqual(qs[2].options, ['Option 1']);
    assert.equal(qs[4].type, 'short');
  });
  test('answers are validated', () => {
    assert.deepEqual(R.validateFeedbackAnswers(qs, { d: '3' }), { error: 'required', question: 'Name' });
    assert.equal(R.validateFeedbackAnswers(qs, { a: 'n', b: 'Z', d: '3' }).error, 'invalid');
    assert.equal(R.validateFeedbackAnswers(qs, { a: 'n', c: ['nope'], d: '3' }).error, 'invalid');
    assert.equal(R.validateFeedbackAnswers(qs, { a: 'n', d: '6' }).error, 'invalid');
    const good = R.validateFeedbackAnswers(qs, { a: ' n ', b: 'Y', c: ['Option 1'], d: '5' });
    assert.deepEqual(good.answers, { a: 'n', b: 'Y', c: ['Option 1'], d: '5', e: '' });
  });
});

describe('certificate', () => {
  test('dates match PHP date() output', () => {
    assert.equal(R.formatLongDate('2026-12-05'), 'December 5, 2026');
    assert.equal(R.formatOrdinalDate('2026-12-22'), '22nd of December, 2026');
    assert.equal(R.formatOrdinalDate('2026-12-11'), '11th of December, 2026');
  });

  test('defaults and merge (saved text wins, milestones are OR-ed)', () => {
    const d = R.certificateDefaults({ fullName: ' Asha ', regDate: '2026-12-01', today: '2026-12-29', general: null, programOptions: [], milestones: { m_pre: true } });
    assert.equal(d.date_to, '28th of December, 2026');
    assert.equal(d.coordinator_name, 'Gayatri');
    assert.equal(d.full_name, 'Asha');
    const m = R.mergeCertificate(d, { full_name: 'Asha K', director_name: '  ', m_pre: false, m_w1: true });
    assert.deepEqual([m.full_name, m.director_name, m.m_pre, m.m_w1, m.m_final], ['Asha K', 'Antony Chacko', true, true, false]);
  });

  test('rendered markup escapes the intern name and needs no external script', () => {
    const data = { full_name: '<script>x</script>', program_title: 'Internship Program', date_from: 'a', date_to: 'b', issued_on: 'c' };
    const print = renderCertificatePrintHtml(data);
    const mail = renderCertificateEmailHtml(data, { year: 2026 });
    for (const html of [print, mail]) {
      assert.equal(html.includes('<script>x'), false);
      assert.ok(html.includes('&lt;script&gt;x'));
    }
    assert.equal(/<script\b/i.test(print), false);
    assert.equal(print.includes('cdn.tailwindcss'), false);
  });
});

describe('mentor schedule import (legacy ajax_import_mentor_allocation.php)', () => {
  test('similar_text matches PHP', () => {
    // Reference values from PHP 8.2 similar_text($a, $b, $pct).
    assert.ok(Math.abs(similarTextPercent('World', 'Word') - 88.88888888888889) < 1e-9);
    assert.ok(Math.abs(similarTextPercent('hosmatcollegeofphysiotherapy', 'hosmatcollegeofphysio') - 85.71428571428571) < 1e-9);
    assert.ok(Math.abs(similarTextPercent('rahulkumar', 'rahulkumr') - 94.73684210526316) < 1e-9);
    assert.ok(Math.abs(similarTextPercent('priyasharma', 'priyasarma') - 95.23809523809524) < 1e-9);
    assert.equal(similarTextPercent('abc', 'xyz'), 0);
  });

  test('name and college scores', () => {
    assert.equal(nameMatchScore('Asha K', 'asha  k'), 100);
    assert.equal(nameMatchScore('Asha', 'Asha Kumari'), 94);
    assert.equal(nameMatchScore('Dr. Kumari Asha', 'Asha Kumari'), 92);
    assert.equal(nameMatchScore('Priya Sharma', 'Priya Sarma'), 95);
    assert.equal(nameMatchScore('Ravi', 'Meena'), 0);
    assert.equal(collegeMatchScore('Hosmat', 'Hosmat College of Physiotherapy'), 80);
  });

  test('week headers, including the legacy June date blocks', () => {
    assert.equal(weekForHeader('Week 3'), 3);
    assert.equal(weekForHeader('WEEK-01'), 1);
    assert.equal(weekForHeader('June 15th – 20th'), 2);
    assert.equal(weekForHeader('29-30 June'), 4);
    assert.equal(weekForHeader('Remarks'), 0);
  });

  test('ambiguous names are resolved by college', () => {
    const interns = [
      { id: 1, name: 'Asha', college: 'Hosmat College of Physiotherapy' },
      { id: 2, name: 'Asha', college: 'The Oxford College of Physiotherapy' },
    ];
    assert.equal(resolveIntern('Asha', '', interns).matches.length, 2);
    assert.deepEqual(resolveIntern('Asha', 'Oxford', interns).matches.map((i: any) => i.id), [2]);
  });

  test('preview resolves interns, mentors and the S&C department', () => {
    const rows = [
      ['Mentor schedule'],
      ['Intern Name', 'College', 'Week 1', 'Week 2', 'Week 3', 'Week 4'],
      ['Asha Kumari', 'Hosmat', 'Ravi Kumar', 'S&C', 'Unknown Person', ''],
      ['Nobody Here', '', 'Ravi Kumar', '', '', ''],
    ];
    const interns = [{ id: 7, name: 'Asha Kumari', college: 'Hosmat College of Physiotherapy' }];
    const mentors = [
      { id: 'u1', name: 'Ravi Kumar', departments: ['Physiotherapy & Rehabilitation'] },
      { id: 'u2', name: 'Meena S', departments: ['Strength & Conditioning'] },
    ];
    const p = buildMentorImportPreview(rows, interns, mentors);
    assert.equal(p.ok, true);
    assert.deepEqual([p.rows_processed, p.matched_rows, p.successful_assignments], [2, 1, 2]);
    const row = p.preview_rows[0];
    assert.deepEqual([row.intern_id, row.weeks[1].mentor_id, row.weeks[2].mentor_id, row.weeks[3].status, row.weeks[4].status], [7, 'u1', 'u2', 'invalid', 'blank']);
    assert.equal(p.unmatched_interns[0].row_number, 4);
    assert.equal(buildMentorImportPreview([['a', 'b']], interns, mentors).ok, false);
  });

  test('CSV parsing handles quotes, CRLF and BOM', () => {
    assert.deepEqual(R.parseCsv('\uFEFFa,"b, c"\r\n"say ""hi""",\n\n'), [['a', 'b, c'], ['say "hi"', '']]);
    assert.equal(R.toCsv(['x'], [['=1+1']]).includes('"'), R.csvEscape('=1+1').includes('"'));
  });
});

/** Builds a minimal .xlsx (zip) in memory: sheet via workbook rels, shared strings, one stored and one deflated entry. */
function makeXlsx(files: Record<string, string>, deflate: Set<string>) {
  const locals: Buffer[] = [];
  const central: Buffer[] = [];
  let offset = 0;
  for (const [name, text] of Object.entries(files)) {
    const raw = Buffer.from(text, 'utf8');
    const method = deflate.has(name) ? 8 : 0;
    const data = method ? zlib.deflateRawSync(raw) : raw;
    const crc = zlib.crc32(raw);
    const nameBuf = Buffer.from(name, 'utf8');
    const local = Buffer.alloc(30);
    local.writeUInt32LE(0x04034b50, 0);
    local.writeUInt16LE(20, 4);
    local.writeUInt16LE(method, 8);
    local.writeUInt32LE(crc, 14);
    local.writeUInt32LE(data.length, 18);
    local.writeUInt32LE(raw.length, 22);
    local.writeUInt16LE(nameBuf.length, 26);
    locals.push(local, nameBuf, data);
    const cd = Buffer.alloc(46);
    cd.writeUInt32LE(0x02014b50, 0);
    cd.writeUInt16LE(20, 4);
    cd.writeUInt16LE(20, 6);
    cd.writeUInt16LE(method, 10);
    cd.writeUInt32LE(crc, 16);
    cd.writeUInt32LE(data.length, 20);
    cd.writeUInt32LE(raw.length, 24);
    cd.writeUInt16LE(nameBuf.length, 28);
    cd.writeUInt32LE(offset, 42);
    central.push(cd, nameBuf);
    offset += 30 + nameBuf.length + data.length;
  }
  const cdBuf = Buffer.concat(central);
  const eocd = Buffer.alloc(22);
  eocd.writeUInt32LE(0x06054b50, 0);
  eocd.writeUInt16LE(Object.keys(files).length, 8);
  eocd.writeUInt16LE(Object.keys(files).length, 10);
  eocd.writeUInt32LE(cdBuf.length, 12);
  eocd.writeUInt32LE(offset, 16);
  return Buffer.concat([...locals, cdBuf, eocd]);
}

test('xlsx reader: shared strings, inline strings, numbers, gaps and the first sheet via rels', () => {
  const buf = makeXlsx(
    {
      'xl/workbook.xml': '<workbook><sheets><sheet name="Plan" sheetId="1" r:id="rId9"/></sheets></workbook>',
      'xl/_rels/workbook.xml.rels': '<Relationships><Relationship Id="rId9" Type="x" Target="worksheets/plan.xml"/></Relationships>',
      'xl/sharedStrings.xml': '<sst><si><t>Intern Name</t></si><si><r><t>Week </t></r><r><t>1</t></r></si><si><t>R&amp;D</t></si></sst>',
      'xl/worksheets/plan.xml':
        '<worksheet><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row>' +
        '<row r="2"><c r="A2" t="inlineStr"><is><t> Asha </t></is></c><c r="B2"><v>42</v></c><c r="C2" t="s"><v>2</v></c></row>' +
        '<row r="3"><c r="A3"/></row></sheetData></worksheet>',
    },
    new Set(['xl/worksheets/plan.xml', 'xl/sharedStrings.xml'])
  );
  assert.deepEqual(readXlsxRows(buf), [
    ['Intern Name', '', 'Week 1'],
    ['Asha', '42', 'R&D'],
  ]);
  assert.throws(() => readXlsxRows(Buffer.from('not a zip at all, definitely not')), /Not a valid \.xlsx/);
});

describe('internship API guards (no database needed)', () => {
  const caller = (role: string, permissions: string[] = []) => ({ role, user: { id: 'u' }, profile: {}, _permissions: permissions });

  test('uploads: size limit and magic-byte sniffing', () => {
    const png = Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a, 0, 0]);
    assert.equal(api.sniffType(png), 'image/png');
    assert.equal(api.sniffType(Buffer.from([0xff, 0xd8, 0xff, 0xe0])), 'image/jpeg');
    assert.equal(api.sniffType(Buffer.from('%PDF-1.7')), 'application/pdf');
    assert.equal(api.sniffType(Buffer.from('GIF89a')), '');
    assert.match(api.decodeUpload(Buffer.alloc(51 * 1024).toString('base64'), 50 * 1024).error, /limit is 50 KB/);
    assert.equal(api.decodeUpload(`data:image/png;base64,${png.toString('base64')}`, 1024).buf.length, png.length);
    assert.match(api.decodeUpload('', 10).error, /No file/);
  });

  test('public registration fields are whitelisted and dates validated', () => {
    const out = api.cleanPublic({ full_name: ' A ', role: 'Super Admin', certificate_issued: true, dob: 'x', preferred_date: '2026-12-20', email: '' });
    assert.deepEqual(out, { full_name: 'A', preferred_date: '2026-12-20' });
  });

  test('role guards', async () => {
    const g = api.guardAllows;
    assert.equal(await g('internship_admin', caller('Intern Coordinator'), 'hub'), true);
    assert.equal(await g('internship_admin', caller('Admin'), 'hub'), false);
    assert.equal(await g('internship_admin', caller('Admin', ['internship_coordinator']), 'hub'), true);
    assert.equal(await g('internship_admin', caller('College Coordinator', ['internship_coordinator']), 'hub'), false);
    assert.equal(await g('registry', caller('Director'), 'hub'), true);
    assert.equal(await g('registry', caller('Accountant'), 'hub'), false);
    assert.equal(await g('intern', caller('Interns'), 'me'), true);
    assert.equal(await g('intern', caller('Specialist'), 'me'), false);
    assert.equal(await g('staff', caller('Interns'), 'specialist'), false);
    assert.equal(await g('staff', caller('Specialist'), 'specialist'), true);
    assert.equal(await g('staff', caller('Accountant'), 'specialist'), false);
    assert.equal(await g('staff', caller('Accountant', ['centre_head']), 'specialist'), true);
    assert.equal(await g('staff', caller('Specialist'), 'intern-record'), false);
    assert.equal(await g('staff', caller('Admin'), 'intern-record'), true);
    assert.equal(await g('it', caller('Intern Coordinator'), 'feedback-forms'), false);
    assert.equal(await g('feedback_viewer', caller('Specialist', ['mentor']), 'feedback-responses'), true);
    assert.equal(await g('feedback_viewer', caller('Specialist'), 'feedback-responses'), false);
    assert.equal(await g('college', caller('College Coordinator'), 'college'), true);
    assert.equal(await g('college', caller('Admin'), 'college'), false);
  });

  test('handler rejects unknown actions, wrong methods and anonymous callers before touching the database', async () => {
    assert.equal((await internApiHandler({ action: 'nope', method: 'GET', caller: caller('Admin') })).status, 404);
    assert.equal((await internApiHandler({ action: 'me', method: 'DELETE', caller: caller('Interns') })).status, 405);
    assert.equal((await internApiHandler({ action: 'me', method: 'GET', caller: null })).status, 401);
    assert.equal((await internApiHandler({ action: 'hub', method: 'GET', caller: caller('Coach') })).status, 403);
    assert.equal((await internApiHandler({ action: 'feedback-forms', method: 'POST', caller: caller('Admin') })).status, 403);
  });
});

test('misc: intern usernames, categories, e-mail checks and the registration mail body', () => {
  assert.equal(R.internUsername(42), 'INT00042');
  assert.equal(R.isInternCategory(' Intern '), true);
  assert.equal(R.isInternCategory('Interns'), false);
  assert.equal(isValidEmail('a@b.co'), true);
  assert.equal(isValidEmail('a@b'), false);
  const html = buildRegistrationSuccessBody({ fullName: '<b>X</b>', category: 'Intern', phone: '1', date: 'd', internUsername: 'INT00001', internPassword: 'abcd1234', year: 2026 });
  assert.ok(html.includes('INT00001') && html.includes('abcd1234'));
  assert.equal(html.includes('<b>X</b>'), false);
});
