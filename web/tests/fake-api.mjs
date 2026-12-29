/**
 * テスト用の API の代役。応答の形は api の JobResource に合わせる。
 * 実物と同じく、salary と url は会員の応答にだけ入れ、報酬順は非会員に 422 を返す。
 */
import { createServer } from 'node:http';

export const TOKEN = 'valid-token';
export const PASSWORD = 'password';
/** 画面に出してはいけない、ログイン失敗の応答の中身 */
export const LOGIN_FAILURE = 'User unauthorized';
const PER_PAGE = 10;
/** 求人の公開日は、実行した日の何日前にするか */
export const PUBLISHED_DAYS_AGO = 3;
/** 実物の API は、日本時間の 0 時を ISO 8601 で返す */
const JST_MS = 9 * 3_600_000;
const publishedOn = () => {
  const day = new Date(Date.now() + JST_MS - PUBLISHED_DAYS_AGO * 86_400_000);
  return `${day.toISOString().slice(0, 10)}T00:00:00+09:00`;
};

/** 報酬の順と新着順が一致しないように、金額は ID の順に並べない */
export const AMOUNTS = [7, 12, 3, 9, 1, 11, 5, 8, 2, 10, 6, 4].map((n) => 7_300_000 + n * 1_111);

const location = (country, subdivision, city, raw) => ({
  country_code: country,
  subdivision_code: subdivision,
  city_name: city,
  latitude: null,
  longitude: null,
  raw_location: raw,
});

const job = (index, member) => {
  const id = index + 1;
  const amount = AMOUNTS[index];
  return {
    id,
    title: `テスト求人 ${id}`,
    description: `仕事内容 ${id}\n\n詳しい説明`,
    published_on: publishedOn(),
    image_url: null,
    ...(member && {
      salary: {
        min: `${amount}.00`,
        max: `${amount}.00`,
        currency: 'JPY',
        interval: 'year',
        raw: `${amount}円/年`,
      },
    }),
    company: { id, name: `Company ${id}`, country: { code: 'US', name: 'アメリカ合衆国' } },
    locations: [
      location('US', 'US-CA', 'San Francisco', 'San Francisco, California'),
      location('JP', 'JP-13', '渋谷区', '東京都渋谷区'),
    ],
    category: { id: 1, name: 'フロントエンドエンジニア' },
    contract_type: { id: 2, name: '正社員' },
    tags: [{ id: 1, name: 'React' }],
    remote_type: { id: 1, name: 'フルリモート' },
  };
};

const facets = {
  categories: [{ id: 1, count: 12 }],
  company_country_codes: [{ code: 'US', count: 12 }],
  remote_types: [{ id: 1, count: 12 }],
  contract_types: [{ id: 2, count: 12 }],
  /** id 2 は、一覧のどの求人にも付いていないタグ */
  tags: [
    { id: 1, name: 'React', count: 12 },
    { id: 2, name: 'Kubernetes', count: 3 },
  ],
};

/** 実物と同じく、選択中のタグと国は、件数がなくても件数0で選択肢に残す */
function facetsFor(params) {
  const tags = params
    .getAll('tags[]')
    .map(Number)
    .filter((id) => !facets.tags.some((option) => option.id === id))
    .map((id) => ({ id, name: `未使用のタグ ${id}`, count: 0 }));
  const countries = params
    .getAll('company_country_codes[]')
    .filter((code) => !facets.company_country_codes.some((option) => option.code === code))
    .map((code) => ({ code, count: 0 }));
  return {
    ...facets,
    company_country_codes: [...facets.company_country_codes, ...countries],
    tags: [...facets.tags, ...tags],
  };
}

function list(params, member) {
  /** 実物と同じく、値が空のキーは入力の誤りにする */
  if ([...params.values()].includes('')) return [422, { message: '入力エラーが発生しました。' }];
  const sort = params.get('sort') ?? 'new';
  if (sort !== 'new' && !member) return [422, { message: '入力エラーが発生しました。' }];
  const order = AMOUNTS.map((_, index) => index);
  if (sort === 'high') order.sort((a, b) => AMOUNTS[b] - AMOUNTS[a]);
  if (sort === 'low') order.sort((a, b) => AMOUNTS[a] - AMOUNTS[b]);
  const page = Number(params.get('page') ?? 1);
  const data = order
    .slice((page - 1) * PER_PAGE, page * PER_PAGE)
    .map((index) => job(index, member));
  const total = AMOUNTS.length;
  const meta = {
    current_page: page,
    last_page: Math.ceil(total / PER_PAGE),
    per_page: PER_PAGE,
    total,
    ...(['1', 'true'].includes(params.get('facets')) && { facets: facetsFor(params) }),
  };
  return [200, { data, links: {}, meta }];
}

function show(id, member) {
  if (id < 1 || id > AMOUNTS.length) return [404, { message: 'Not Found' }];
  const url = member ? { url: `https://example.com/jobs/${id}` } : {};
  return [200, { data: { ...job(id - 1, member), ...url, related_jobs: [job(id % 12, member)] } }];
}

function handle(method, url, member, body) {
  const detail = url.pathname.match(/^\/api\/jobs\/(\d+)$/);
  if (method === 'GET' && url.pathname === '/api/jobs') return list(url.searchParams, member);
  if (method === 'GET' && detail) return show(Number(detail[1]), member);
  if (method === 'POST' && url.pathname === '/api/users/login') {
    return JSON.parse(body).password === PASSWORD ? [200, { token: TOKEN }] : [401, LOGIN_FAILURE];
  }
  if (method === 'POST' && url.pathname === '/api/users/logout' && member) {
    return [200, { message: 'Logout successfully' }];
  }
  return [404, { message: 'Not Found' }];
}

/** requests には受けた呼び出しを順に残す */
export async function startFakeApi() {
  const requests = [];
  const server = createServer(async (request, response) => {
    let body = '';
    for await (const chunk of request) body += chunk;
    const url = new URL(request.url, 'http://localhost');
    const { authorization } = request.headers;
    requests.push({ method: request.method, url, authorization });
    const [status, json] = handle(request.method, url, authorization === `Bearer ${TOKEN}`, body);
    response.writeHead(status, { 'Content-Type': 'application/json' });
    response.end(JSON.stringify(json));
  });
  await new Promise((resolve) => server.listen(0, resolve));
  return {
    url: `http://localhost:${server.address().port}`,
    requests,
    close: () => {
      server.closeAllConnections();
      server.close();
    },
  };
}
