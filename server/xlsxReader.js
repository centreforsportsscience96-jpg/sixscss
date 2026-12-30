/**
 * Minimal .xlsx reader for the coordinator's mentor-schedule import (legacy internship_coordinator.php
 * accepted .xlsx or .csv). Reads the first worksheet's cell text only, no formulas or styles, using
 * node:zlib, so no spreadsheet dependency is added.
 */
import zlib from 'node:zlib';

const MAX_ENTRY_BYTES = 20 * 1024 * 1024;

function readZipEntries(buf) {
  // End of central directory record: signature 0x06054b50, searched from the end (comment ≤ 64 KiB).
  let eocd = -1;
  for (let i = buf.length - 22; i >= Math.max(0, buf.length - 22 - 65535); i -= 1) {
    if (buf.readUInt32LE(i) === 0x06054b50) {
      eocd = i;
      break;
    }
  }
  if (eocd < 0) throw new Error('Not a valid .xlsx file (zip directory not found).');
  const count = buf.readUInt16LE(eocd + 10);
  let p = buf.readUInt32LE(eocd + 16);
  const entries = new Map();
  for (let n = 0; n < count; n += 1) {
    if (buf.readUInt32LE(p) !== 0x02014b50) throw new Error('Corrupt .xlsx central directory.');
    const method = buf.readUInt16LE(p + 10);
    const compSize = buf.readUInt32LE(p + 20);
    const size = buf.readUInt32LE(p + 24);
    const nameLen = buf.readUInt16LE(p + 28);
    const extraLen = buf.readUInt16LE(p + 30);
    const commentLen = buf.readUInt16LE(p + 32);
    const localOffset = buf.readUInt32LE(p + 42);
    const name = buf.toString('utf8', p + 46, p + 46 + nameLen);
    entries.set(name, { method, compSize, size, localOffset });
    p += 46 + nameLen + extraLen + commentLen;
  }
  return {
    has: (name) => entries.has(name),
    read(name) {
      const e = entries.get(name);
      if (!e) return null;
      if (e.size > MAX_ENTRY_BYTES) throw new Error('Spreadsheet is too large.');
      const lp = e.localOffset;
      if (buf.readUInt32LE(lp) !== 0x04034b50) throw new Error('Corrupt .xlsx entry.');
      const start = lp + 30 + buf.readUInt16LE(lp + 26) + buf.readUInt16LE(lp + 28);
      const data = buf.subarray(start, start + e.compSize);
      if (e.method === 0) return data.toString('utf8');
      if (e.method === 8) return zlib.inflateRawSync(data, { maxOutputLength: MAX_ENTRY_BYTES }).toString('utf8');
      throw new Error('Unsupported .xlsx compression.');
    },
  };
}

const decodeXml = (s) =>
  s
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&quot;/g, '"')
    .replace(/&apos;/g, "'")
    .replace(/&#(\d+);/g, (_, d) => String.fromCodePoint(Number(d)))
    .replace(/&#x([0-9a-f]+);/gi, (_, h) => String.fromCodePoint(parseInt(h, 16)))
    .replace(/&amp;/g, '&');

const textOf = (xml) => decodeXml([...xml.matchAll(/<t(?:\s[^>]*)?>([\s\S]*?)<\/t>/g)].map((m) => m[1]).join(''));

function colIndex(ref) {
  const letters = String(ref).replace(/[^A-Z]/gi, '').toUpperCase();
  let n = 0;
  for (const ch of letters) n = n * 26 + (ch.charCodeAt(0) - 64);
  return n - 1;
}

function firstSheetPath(zip) {
  const wb = zip.read('xl/workbook.xml');
  const rels = zip.read('xl/_rels/workbook.xml.rels');
  if (wb && rels) {
    const sheet = wb.match(/<sheet\b[^>]*\br:id="([^"]+)"/);
    if (sheet) {
      const rel = [...rels.matchAll(/<Relationship\b([^>]*)\/?>/g)].map((m) => m[1]).find((a) => a.includes(`Id="${sheet[1]}"`));
      const target = rel && rel.match(/Target="([^"]+)"/);
      if (target) {
        const t = target[1].replace(/^\//, '');
        return t.startsWith('xl/') ? t : `xl/${t}`;
      }
    }
  }
  return 'xl/worksheets/sheet1.xml';
}

/** Returns the first worksheet as rows of trimmed cell strings (empty rows dropped). */
export function readXlsxRows(buffer) {
  const zip = readZipEntries(Buffer.from(buffer));
  const sharedXml = zip.read('xl/sharedStrings.xml');
  const shared = sharedXml ? [...sharedXml.matchAll(/<si>([\s\S]*?)<\/si>/g)].map((m) => textOf(m[1])) : [];
  const sheet = zip.read(firstSheetPath(zip));
  if (!sheet) throw new Error('The spreadsheet has no worksheet.');
  const rows = [];
  for (const rowMatch of sheet.matchAll(/<row\b[^>]*>([\s\S]*?)<\/row>/g)) {
    const row = [];
    for (const c of rowMatch[1].matchAll(/<c\b([^>]*?)(?:\/>|>([\s\S]*?)<\/c>)/g)) {
      const attrs = c[1];
      const body = c[2] || '';
      const ref = (attrs.match(/\br="([A-Z]+\d+)"/) || [])[1];
      const type = (attrs.match(/\bt="([^"]+)"/) || [])[1];
      let value = '';
      if (type === 'inlineStr') value = textOf(body);
      else {
        const v = (body.match(/<v>([\s\S]*?)<\/v>/) || [])[1];
        if (v != null) value = type === 's' ? shared[Number(v)] ?? '' : decodeXml(v);
      }
      const idx = ref ? colIndex(ref) : row.length;
      while (row.length < idx) row.push('');
      row[idx] = String(value).trim();
    }
    if (row.some((v) => v !== '')) rows.push(row);
  }
  return rows;
}
