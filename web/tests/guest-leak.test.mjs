/**
 * 非会員のブラウザに届くものに、報酬と求人元 URL が含まれないことを確かめる。
 * 本番は npm run build の後に実行する。開発サーバーはこのテストが起動する。
 */
import assert from 'node:assert/strict';
import { readFile, readdir } from 'node:fs/promises';
import { join } from 'node:path';
import { after, before, test } from 'node:test';
import { AMOUNTS, startFakeApi, TOKEN } from './fake-api.mjs';
import { get, ROOT, withServer } from './next-server.mjs';

const PAGES = ['/jobs', '/jobs?sort=high', '/jobs?page=2', '/jobs/1'];
const MEMBER = { Cookie: `gjob-token=${TOKEN}` };

/** 会員にだけ見せる値 */
const SECRETS = [
  'example.com/jobs',
  TOKEN,
  ...AMOUNTS.flatMap((amount) => {
    const grouped = amount.toLocaleString('en-US');
    return [String(amount), grouped, grouped.replaceAll(',', '_')];
  }),
];

let api;
before(async () => {
  api = await startFakeApi();
});
after(() => api.close());

/** HTML、RSC 応答、そこから参照される JS と source map を非会員として集める */
async function guestResponses(base) {
  const bodies = new Map();
  const assets = new Set();
  for (const page of PAGES) {
    for (const [kind, headers] of [
      ['html', {}],
      ['rsc', { RSC: '1' }],
    ]) {
      const { ok, body } = await get(base + page, headers);
      assert.ok(ok, `${page} (${kind}) が取得できません`);
      bodies.set(`${page} (${kind})`, body);
      for (const [path] of body.matchAll(/\/_next\/static\/[^"'\\\s]+?\.js/g)) assets.add(path);
    }
  }
  assert.ok(assets.size > 0, 'JS が見つかりません');
  for (const path of assets) {
    const script = await get(base + path);
    assert.ok(script.ok, `${path} が取得できません`);
    bodies.set(path, script.body);
    const map = await get(`${base}${path}.map`);
    if (map.ok) bodies.set(`${path}.map`, map.body);
  }
  return bodies;
}

function assertNoSecrets(bodies) {
  const leaks = [...bodies]
    .filter(([, body]) => SECRETS.some((value) => body.includes(value)))
    .map(([name]) => name);
  assert.deepEqual(leaks, []);
}

/** 検査が空振りしていないことを、会員の応答で確かめる */
async function assertMemberSees(base) {
  const { body } = await get(`${base}/jobs/1`, MEMBER);
  assert.ok(body.includes(AMOUNTS[0].toLocaleString('en-US')));
  assert.ok(body.includes('example.com/jobs/1'));
}

test('本番ビルド: 非会員に報酬と URL が届かない', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    await assertMemberSees(base);
    const bodies = await guestResponses(base);
    /** 画面遷移で後から読む JS も、静的ファイルをすべて調べる */
    const directory = join(ROOT, '.next/static');
    for (const entry of await readdir(directory, { recursive: true, withFileTypes: true })) {
      if (!entry.isFile() || !/\.(js|map|json|txt)$/.test(entry.name)) continue;
      const path = join(entry.parentPath, entry.name);
      bodies.set(path, await readFile(path, 'utf8'));
    }
    assertNoSecrets(bodies);
  });
});

test('開発サーバー: 非会員に報酬と URL が届かない', { timeout: 120_000 }, async () => {
  await withServer('dev', api.url, async (base) => {
    await assertMemberSees(base);
    assertNoSecrets(await guestResponses(base));
  });
});

test('非会員は報酬順を使えない', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    const sent = api.requests.length;
    const view = async (path, headers) => {
      const { ok, body } = await get(base + path, headers);
      assert.ok(ok, `${path} が取得できません`);
      const ids = [...body.matchAll(/href="\/jobs\/(\d+)"/g)].map((match) => match[1]);
      return { body, ids: [...new Set(ids)] };
    };
    const newest = await view('/jobs');
    assert.ok(newest.ids.length > 1, '一覧の求人を読み取れません');
    for (const sort of ['high', 'low']) {
      const guest = await view(`/jobs?sort=${sort}`);
      assert.deepEqual(guest.ids, newest.ids, `非会員の並びが sort=${sort} で変わります`);
      assert.ok(!guest.body.includes(`<option value="${sort}"`), `非会員に ${sort} を選べます`);
      const forwarded = api.requests
        .slice(sent)
        .filter((request) => !request.authorization)
        .map((request) => request.url.searchParams.get('sort'));
      assert.ok(!forwarded.includes(sort), `非会員の sort=${sort} を API に渡しています`);
      /** 検査が空振りしていないことを、会員の並びが変わることで確かめる */
      const member = await view(`/jobs?sort=${sort}`, MEMBER);
      assert.notDeepEqual(member.ids, newest.ids);
    }
  });
});
