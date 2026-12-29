/** API の代役につないだ本番ビルドで、画面の振る舞いを確かめる。npm run build の後に実行する */
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { LOGIN_FAILURE, PASSWORD, PUBLISHED_DAYS_AGO, startFakeApi, TOKEN } from './fake-api.mjs';
import { freePort, get, withServer } from './next-server.mjs';

const MEMBER = { Cookie: `gjob-token=${TOKEN}` };
/** 属性の順に依存せず、応募リンクを探す */
const APPLY_LINK = /<a [^>]*href="https:\/\/example\.com\/jobs\/1"/;

let api;
before(async () => {
  api = await startFakeApi();
});
after(() => api.close());

/** JavaScript なしの送信と同じ形で、画面のフォームを送る */
async function submit(base, path, contains, values, headers = {}) {
  const { body } = await get(base + path, headers);
  const form = [...body.matchAll(/<form[^>]*>.*?<\/form>/gs)]
    .map((match) => match[0])
    .find((html) => html.includes(contains));
  assert.ok(form, `${path} にフォームがありません`);
  const data = new FormData();
  for (const [input] of form.matchAll(/<input[^>]*type="hidden"[^>]*>/g)) {
    const name = input.match(/name="([^"]*)"/)?.[1];
    const value = input.match(/value="([^"]*)"/)?.[1] ?? '';
    data.append(name, value.replaceAll('&quot;', '"').replaceAll('&amp;', '&'));
  }
  for (const [name, value] of Object.entries(values)) data.append(name, value);
  return fetch(base + path, {
    method: 'POST',
    body: data,
    headers: { ...headers, Origin: base },
    redirect: 'manual',
  });
}

test('非会員には金額と応募リンクが出ない', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    for (const path of ['/jobs', '/jobs/1']) {
      const guest = await get(base + path);
      assert.ok(guest.ok && guest.body.includes('テスト求人 1'));
      assert.ok(guest.body.includes('会員のみ'));
      assert.ok(!guest.body.includes('JPY'), `${path} に金額があります`);
      assert.ok(!APPLY_LINK.test(guest.body), `${path} に応募リンクがあります`);
      const member = await get(base + path, MEMBER);
      assert.ok(member.body.includes('JPY'), `${path} に会員の金額がありません`);
    }
    assert.match((await get(`${base}/jobs/1`, MEMBER)).body, APPLY_LINK);
  });
});

test('勤務地、ページ送り、条件の受け渡し', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    const first = await get(`${base}/jobs`);
    assert.ok(first.body.includes('San Francisco, California'));
    assert.ok(first.body.includes('ほか1件'));
    assert.ok(first.body.includes('href="/jobs?page=2"'));

    const detail = await get(`${base}/jobs/1`);
    assert.ok(detail.body.includes('San Francisco, California'));
    assert.ok(detail.body.includes('日本・東京都渋谷区'));

    const second = await get(
      `${base}/jobs?company_country_codes=US&company_country_codes=JP&q=&page=2`,
    );
    assert.ok(second.body.includes('テスト求人 11'));
    assert.ok(second.body.includes('rel="prev"'));
    assert.ok(!second.body.includes('rel="next"'));
    const { searchParams } = api.requests.at(-1).url;
    assert.deepEqual(searchParams.getAll('company_country_codes[]'), ['US', 'JP']);
    assert.equal(searchParams.get('page'), '2');
    assert.ok(!searchParams.has('q'));

    assert.equal((await get(`${base}/jobs/999`)).status, 404);
  });
});

test('公開日は、何日前かにして出す', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    for (const path of ['/jobs', '/jobs/1']) {
      const { body } = await get(base + path);
      assert.ok(body.includes(`${PUBLISHED_DAYS_AGO}日前`), `${path} に経過日数がありません`);
      assert.ok(!body.includes('T00:00:00+09:00'), `${path} に API の日時がそのまま出ています`);
    }
  });
});

test('件数は、一覧の取得でだけ求める', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    const sent = api.requests.length;
    await get(`${base}/jobs`);
    await get(`${base}/jobs/1`);
    const calls = api.requests.slice(sent).map((request) => request.url);
    const list = calls.filter((url) => url.pathname === '/api/jobs');
    const others = calls.filter((url) => url.pathname !== '/api/jobs');
    assert.ok(list.length > 0 && others.length > 0, '呼び出しを確かめられません');
    assert.ok(list.every((url) => url.searchParams.get('facets') === '1'));
    assert.ok(others.every((url) => !url.searchParams.has('facets')));
  });
});

test('タグの選択肢は、API が返す名前で出す', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    const { body } = await get(`${base}/jobs`);
    assert.match(body, /Kubernetes(<!-- -->)?<span[^>]*>3<\/span>/);
  });
});

test('件数0の選択中の条件は、チェックを外せる状態で出す', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    const { body } = await get(`${base}/jobs?company_country_codes=CA&tags=9`);
    for (const label of ['カナダ', '未使用のタグ 9']) {
      const input = body.match(
        new RegExp(`(<input[^>]*>)(<!-- -->)?${label}(<!-- -->)?<span[^>]*>0</span>`),
      )?.[1];
      assert.ok(input, `${label} が件数0の選択肢にありません`);
      assert.ok(input.includes('checked=""'), `${label} が選択されていません`);
      assert.ok(!input.includes('disabled'), `${label} のチェックを外せません`);
    }
  });
});

test('失効したトークンで報酬順を開くと、新着順で出す', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    const { ok, body } = await get(`${base}/jobs?sort=high`, { Cookie: 'gjob-token=expired' });
    assert.ok(ok);
    assert.ok(body.includes('ログインの有効期限が切れた'));
    assert.ok(body.includes('テスト求人 1'));
    assert.ok(!body.includes('JPY'));
  });
});

test('API が落ちているときは、取得できないことを表示する', { timeout: 120_000 }, async () => {
  /** 空いているポートを選び、接続できない API にする */
  await withServer('start', `http://localhost:${await freePort()}`, async (base) => {
    for (const path of ['/jobs', '/jobs/1']) {
      const { status, body } = await get(base + path);
      assert.equal(status, 200);
      assert.ok(body.includes('現在、求人を取得できません'), `${path} に表示がありません`);
    }
    const response = await submit(base, '/login', 'name="password"', {
      email: 'member@example.com',
      password: PASSWORD,
    });
    assert.ok((await response.text()).includes('現在、ログインできません'));
    assert.equal(response.headers.get('set-cookie'), null);
  });
});

test('ログインとログアウト', { timeout: 120_000 }, async () => {
  await withServer('start', api.url, async (base) => {
    const email = 'member@example.com';
    const failed = await submit(base, '/login', 'name="password"', { email, password: 'wrong' });
    const body = await failed.text();
    assert.ok(body.includes('メールアドレスかパスワードが正しくありません'));
    assert.ok(!body.includes(LOGIN_FAILURE), 'API の応答の中身が出ています');
    assert.equal(failed.headers.get('set-cookie'), null);

    const succeeded = await submit(base, '/login', 'name="password"', {
      email,
      password: PASSWORD,
    });
    const cookie = succeeded.headers.get('set-cookie') ?? '';
    assert.match(cookie, new RegExp(`^gjob-token=${TOKEN};`));
    assert.match(cookie, /; HttpOnly/i);
    assert.match(cookie, /; Secure/i);
    assert.match(cookie, /; SameSite=lax/i);

    const loggedOut = await submit(base, '/jobs', 'ログアウト', {}, MEMBER);
    assert.match(loggedOut.headers.get('set-cookie') ?? '', /^gjob-token=;/);
    const call = api.requests.find((request) => request.url.pathname === '/api/users/logout');
    assert.equal(call?.authorization, `Bearer ${TOKEN}`);
  });
});
