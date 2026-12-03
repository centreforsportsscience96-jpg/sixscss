import assert from 'node:assert/strict';
import test from 'node:test';
import {
  amountToIndianWords,
  buildExpendituresCsv,
  computeGstBreakdown,
} from '../src/lib/billingService';

test('computeGstBreakdown handles GST exempt and 18% GST splits', () => {
  assert.deepEqual(computeGstBreakdown(5000, false), {
    baseAmount: 5000,
    cgstAmount: 0,
    sgstAmount: 0,
    gstAmount: 0,
    totalAmount: 5000,
  });

  assert.deepEqual(computeGstBreakdown(1000, true), {
    baseAmount: 1000,
    cgstAmount: 90,
    sgstAmount: 90,
    gstAmount: 180,
    totalAmount: 1180,
  });
});

test('amountToIndianWords formats Indian rupees cleanly', () => {
  assert.equal(amountToIndianWords(0), 'Zero Rupees Only');
  assert.equal(amountToIndianWords(1500), 'One Thousand Five Hundred Rupees Only');
  assert.equal(amountToIndianWords(125000), 'One Lakh Twenty Five Thousand Rupees Only');
});

test('buildExpendituresCsv produces proper CSV export', () => {
  const csv = buildExpendituresCsv([
    {
      id: 'EXP-1',
      bill_name: 'Kinesio Tape & Supplies',
      total_amount: 2400,
      items: [{ product_name: 'Tape Roll', amount: 2400 }],
      created_at: '2026-12-03 10:00',
    },
  ]);
  assert.match(csv, /Bill Name,Items Breakdown,Total Amount \(INR\),Date Added/);
  assert.match(csv, /Kinesio Tape & Supplies/);
  assert.match(csv, /2400\.00/);
});
