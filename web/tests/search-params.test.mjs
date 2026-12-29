/** URL のクエリと絞り込み条件の変換を確かめる */
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { test } from 'node:test';

const SRC = new URL('../src/', import.meta.url);

/** TypeScript の別名と拡張子のない指定を、Node.js が読めるようにする */
registerHooks({
  resolve(specifier, context, next) {
    if (!specifier.startsWith('@/')) return next(specifier, context);
    const url = new URL(`${specifier.slice(2)}.ts`, SRC).href;
    return { url, format: 'module-typescript', shortCircuit: true };
  },
});

const { parseFilters, toApiQuery, toQueryString } = await import('@/lib/searchParams');
const { allowedSorts, EMPTY_FILTERS, restrictFilters } = await import('@/lib/api/filters');

const FILTERS = {
  q: 'Go 決済',
  categories: [1, 7],
  company_country_codes: ['US', 'JP'],
  remote_types: [5],
  contract_types: [6],
  tags: [3, 12],
  sort: 'high',
  page: 3,
};

const toParams = (query) => {
  const params = new URLSearchParams(query);
  return Object.fromEntries([...params.keys()].map((key) => [key, params.getAll(key)]));
};

test('条件と URL のクエリは相互に変換できる', () => {
  assert.deepEqual(parseFilters(toParams(toQueryString(FILTERS))), FILTERS);
  assert.equal(toQueryString(EMPTY_FILTERS), '');
  assert.deepEqual(parseFilters({}), EMPTY_FILTERS);
});

test('API のクエリは、複数指定のキーに [] を付ける', () => {
  const params = new URLSearchParams(toApiQuery(FILTERS));
  assert.deepEqual(params.getAll('company_country_codes[]'), ['US', 'JP']);
  assert.deepEqual(params.getAll('tags[]'), ['3', '12']);
  assert.equal(params.get('page'), '3');
  assert.equal(params.get('sort'), 'high');
});

test('値が空の指定は、API のクエリに載せない', () => {
  const parsed = parseFilters({ q: ' 　', categories: '', tags: '', sort: '', page: '' });
  assert.equal(toApiQuery(parsed), '');
});

test('API が受け付けない値は捨てる', () => {
  const parsed = parseFilters({
    q: 'a'.repeat(101),
    categories: ['0', '11', 'x', '2', '2'],
    company_country_codes: ['us', 'USA', '1', 'CA'],
    tags: '-1',
    sort: 'other',
    page: '0',
  });
  assert.deepEqual(parsed, {
    ...EMPTY_FILTERS,
    q: 'a'.repeat(100),
    categories: [2],
    company_country_codes: ['CA'],
  });
});

test('非会員は報酬順を選べない', () => {
  assert.deepEqual(allowedSorts('guest'), ['new']);
  for (const sort of ['high', 'low']) {
    assert.equal(restrictFilters({ ...FILTERS, sort }, 'guest').sort, 'new');
    assert.equal(restrictFilters({ ...FILTERS, sort }, 'member').sort, sort);
  }
});
