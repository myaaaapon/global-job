/** 公開日からの日数の数え方を確かめる */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { ago, isNew } from '../src/lib/format.ts';

const t = { today: 'today', yesterday: 'yesterday', days_ago: ' days ago' };
const PUBLISHED = '2026-03-10T00:00:00+09:00';

const at = (context, now) => context.mock.timers.enable({ apis: ['Date'], now: Date.parse(now) });

test('公開日のオフセットで日付が変わると、1日進む', (context) => {
  at(context, '2026-03-10T23:59:59+09:00');
  assert.equal(ago(PUBLISHED, t), 'today');
  context.mock.timers.setTime(Date.parse('2026-03-11T00:00:00+09:00'));
  assert.equal(ago(PUBLISHED, t), 'yesterday');
  context.mock.timers.setTime(Date.parse('2026-03-12T00:00:00+09:00'));
  assert.equal(ago(PUBLISHED, t), '2 days ago');
});

test('時刻が付いていても、暦の日付で数える', (context) => {
  at(context, '2026-03-11T00:00:00+09:00');
  assert.equal(ago('2026-03-10T23:00:00+09:00', t), 'yesterday');
});

test('7日前までは新着にする', (context) => {
  at(context, '2026-03-17T23:59:59+09:00');
  assert.ok(isNew(PUBLISHED));
  context.mock.timers.setTime(Date.parse('2026-03-18T00:00:00+09:00'));
  assert.ok(!isNew(PUBLISHED));
  assert.ok(!isNew(null));
});
