/**
 * 非会員のブラウザに届くものに、報酬と求人元 URL が含まれないことを確かめる。
 * 本番は npm run build の後に実行する。開発サーバーはこのテストが起動する。
 */
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { readFile, readdir } from 'node:fs/promises';
import { createServer } from 'node:net';
import { join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('..', import.meta.url));
const PAGES = ['/jobs', '/jobs?sort=high', '/jobs/1'];

/** モックの定義から、会員にだけ見せる値を集める */
async function secrets() {
  const source = await readFile(join(ROOT, 'src/lib/mock/jobs.ts'), 'utf8');
  const prices = [...source.matchAll(/\bprice: (\d+),/g)].map((match) => Number(match[1]));
  assert.ok(prices.length >= 10, 'モックから報酬を読み取れません');
  return [
    'example.com/jobs',
    ...prices.flatMap((price) => {
      const grouped = price.toLocaleString('en-US');
      return [String(price), grouped, grouped.replaceAll(',', '_')];
    }),
  ];
}

const freePort = () =>
  new Promise((resolve) => {
    const server = createServer().listen(0, () => {
      const { port } = server.address();
      server.close(() => resolve(port));
    });
  });

async function withServer(command, run) {
  const port = await freePort();
  const next = join(ROOT, 'node_modules/next/dist/bin/next');
  const server = spawn(process.execPath, [next, command, '-p', String(port)], {
    cwd: ROOT,
    env: { ...process.env, NEXT_TELEMETRY_DISABLED: '1' },
    stdio: 'ignore',
  });
  const base = `http://localhost:${port}`;
  try {
    for (let i = 0; ; i++) {
      assert.ok(i < 300 && server.exitCode === null, `next ${command} が起動しません`);
      if (await fetch(`${base}/jobs`).catch(() => null)) break;
      await new Promise((resolve) => setTimeout(resolve, 200));
    }
    await run(base);
  } finally {
    server.kill();
  }
}

async function get(url, headers = {}) {
  const response = await fetch(url, { headers });
  return { ok: response.ok, body: await response.text() };
}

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

async function assertNoSecrets(bodies) {
  const values = await secrets();
  const leaks = [...bodies]
    .filter(([, body]) => values.some((value) => body.includes(value)))
    .map(([name]) => name);
  assert.deepEqual(leaks, []);
}

/** 検査が空振りしていないことを、会員の応答で確かめる */
async function assertMemberSees(base) {
  const { body } = await get(`${base}/jobs/1`, { Cookie: 'gjob-auth=member' });
  assert.ok(body.includes('¥7,500,000') && body.includes('example.com/jobs/1'));
}

test('本番ビルド: 非会員に報酬と URL が届かない', { timeout: 120_000 }, async () => {
  await withServer('start', async (base) => {
    await assertMemberSees(base);
    const bodies = await guestResponses(base);
    /** 画面遷移で後から読む JS も、静的ファイルをすべて調べる */
    const directory = join(ROOT, '.next/static');
    for (const entry of await readdir(directory, { recursive: true, withFileTypes: true })) {
      if (!entry.isFile() || !/\.(js|map|json|txt)$/.test(entry.name)) continue;
      const path = join(entry.parentPath, entry.name);
      bodies.set(path, await readFile(path, 'utf8'));
    }
    await assertNoSecrets(bodies);
  });
});

test('開発サーバー: 非会員に報酬と URL が届かない', { timeout: 120_000 }, async () => {
  await withServer('dev', async (base) => {
    await assertMemberSees(base);
    await assertNoSecrets(await guestResponses(base));
  });
});

test('非会員は報酬順を使えない', { timeout: 120_000 }, async () => {
  await withServer('start', async (base) => {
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
      /** 検査が空振りしていないことを、会員の並びが変わることで確かめる */
      const member = await view(`/jobs?sort=${sort}`, { Cookie: 'gjob-auth=member' });
      assert.notDeepEqual(member.ids, newest.ids);
    }
  });
});
