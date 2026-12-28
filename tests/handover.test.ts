import { test } from 'node:test';
import assert from 'node:assert/strict';
import { handoverChoices } from '../src/lib/handover';

const user = (id: string, role: string, extra = {}) => ({ id, role, username: id, full_name: id, is_active: true, is_locked: false, ...extra }) as any;
const staff = (account_id: string, primary: number, ids: number[]) => ({ account_id, primary_department_id: primary, mapped_department_ids: ids }) as any;

const users = [
  user('physio1', 'Specialist'), user('physio2', 'Specialist'), user('both', 'Specialist'), user('snc', 'Specialist'),
  user('psych', 'Specialist'), user('nodept', 'Specialist'), user('left', 'Specialist', { is_active: false }),
  user('it1', 'IT Support'), user('it2', 'IT Support'), user('admin', 'Admin'), user('desk', 'Frontdesk'),
  user('head', 'Centre Head'), user('director', 'Director'), user('athlete', 'Athlete'),
];
const staffList = [
  staff('physio1', 1, [1]), staff('physio2', 1, [1]), staff('both', 2, [2, 1]), staff('snc', 2, [2]),
  staff('psych', 3, [3]), staff('nodept', 0, []), staff('left', 1, [1]), staff('head', 1, [1]),
];
const names = (id: string, role: string) => {
  const res = handoverChoices({ id, role }, users, staffList);
  return `${res.fallback ? 'fallback: ' : ''}${res.people.map((p) => p.id).join(',')}`;
};

test('specialists hand over inside their own departments, never to themselves', () => {
  assert.equal(names('physio1', 'Specialist'), 'both,head,physio2');
  assert.equal(names('snc', 'Specialist'), 'both');
  assert.equal(names('both', 'Specialist'), 'head,physio1,physio2,snc');
});

test('IT Support, front desk and management hand over inside their own team', () => {
  assert.equal(names('it1', 'IT Support'), 'it2');
  assert.equal(names('admin', 'Admin'), 'desk');
  assert.equal(names('head', 'Centre Head'), 'director');
});

test('someone alone in a department can still apply', () => {
  assert.equal(names('psych', 'Specialist'), 'fallback: director,head');
  assert.equal(names('nodept', 'Specialist'), 'fallback: director,head');
});
