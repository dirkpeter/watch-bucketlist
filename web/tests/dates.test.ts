import assert from 'node:assert/strict';
import { test } from 'node:test';
import { formatDate, isDate, today } from '../src/lib/dates.ts';

test('isDate accepts real calendar dates only', () => {
  assert.equal(isDate('2026-12-25'), true);
  assert.equal(isDate('2028-02-29'), true);
  assert.equal(isDate('2026-02-29'), false);
  assert.equal(isDate('2026-13-01'), false);
  assert.equal(isDate('25.12.2026'), false);
});

test('formatDate shows DD.MM.YYYY', () => {
  assert.equal(formatDate('2026-12-25'), '25.12.2026');
  assert.equal(formatDate('kaputt'), 'kaputt');
});

test('today uses the local date', () => {
  assert.equal(today(new Date(2026, 0, 5, 23, 59)), '2026-01-05');
});
