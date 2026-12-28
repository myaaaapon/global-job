/**
 * 求人のモックデータと、API の代わりに絞り込むための関数。
 * 値は確定した画面モックから移した。
 */

import 'server-only';
import type { JobFilters } from '@/lib/api/filters';
import type { RequestContext } from '@/lib/api/jobs';
import type { Job, JobDetail, Named } from '@/lib/api/types';
import type { Locale, Localized } from '@/lib/i18n/messages';

type Master = { id: number; name: Localized };

type JobRecord = {
  id: number;
  title: Localized;
  category: number;
  price: number;
  country: number;
  address: Localized;
  company: string;
  remote: number;
  contract: number;
  tags: string[];
  published_at: string;
};

const RELATE_LIMIT = 3;

export const CATEGORIES: Master[] = [
  { id: 1, name: { ja: 'フロントエンドエンジニア', en: 'Frontend engineer' } },
  { id: 2, name: { ja: 'バックエンドエンジニア', en: 'Backend engineer' } },
  { id: 3, name: { ja: 'フルスタックエンジニア', en: 'Full-stack engineer' } },
  { id: 4, name: { ja: 'モバイルアプリエンジニア', en: 'Mobile engineer' } },
  { id: 5, name: { ja: 'データベースエンジニア', en: 'Database engineer' } },
  { id: 6, name: { ja: 'クラウドエンジニア', en: 'Cloud engineer' } },
  { id: 8, name: { ja: 'DevOpsエンジニア', en: 'DevOps engineer' } },
  { id: 9, name: { ja: 'AI・機械学習エンジニア', en: 'ML engineer' } },
];
export const COUNTRIES: (Master & { photo: string })[] = [
  { id: 2, name: { ja: 'アメリカ合衆国', en: 'United States' }, photo: '/img/country-2.jpg' },
  { id: 3, name: { ja: 'カナダ', en: 'Canada' }, photo: '/img/country-3.jpg' },
  { id: 4, name: { ja: 'イギリス', en: 'United Kingdom' }, photo: '/img/country-4.jpg' },
  { id: 5, name: { ja: 'ドイツ', en: 'Germany' }, photo: '/img/country-5.jpg' },
  { id: 6, name: { ja: 'フランス', en: 'France' }, photo: '/img/country-6.jpg' },
  { id: 8, name: { ja: 'オーストラリア', en: 'Australia' }, photo: '/img/country-8.jpg' },
  { id: 10, name: { ja: 'インド', en: 'India' }, photo: '/img/country-10.jpg' },
];
export const REMOTES: Master[] = [
  { id: 1, name: { ja: 'フルリモート', en: 'Fully remote' } },
  { id: 2, name: { ja: '週3回出社', en: '3 days on-site' } },
  { id: 3, name: { ja: '週2回出社', en: '2 days on-site' } },
  { id: 4, name: { ja: '月1回出社', en: 'Monthly on-site' } },
];
export const CONTRACTS: Master[] = [
  { id: 1, name: { ja: '業務委託', en: 'Freelance' } },
  { id: 2, name: { ja: '正社員', en: 'Full-time' } },
  { id: 3, name: { ja: '契約社員', en: 'Fixed-term' } },
];
export const TAGS = [
  'Go',
  'PHP',
  'TypeScript',
  'React',
  'Vue.js',
  'Python',
  'Java',
  'Swift',
  'Kotlin',
  'Rust',
  'AWS',
  'Docker',
];

const BODY: Localized = {
  ja: `チームは少人数で、担当範囲の裁量は大きめです。仕様が固まっていない状態から関係者と話して詰めていく進め方になるため、自分で判断して動ける方を想定しています。

稼働は全期間を通してリモートです。同期的なやり取りは週に数回のミーティングに限られ、時差のある拠点とも並行して進めるため、文章でのやり取りが中心になります。`,
  en: `The team is small and you will have a wide remit. Requirements often start out undecided and get settled in conversation, so we are looking for someone comfortable making their own calls.

The role is remote for its whole duration. Synchronous contact is limited to a few meetings a week, and because we work alongside teams in other time zones, most communication happens in writing.`,
};

const LEAD: Record<number, Localized> = {
  1: {
    ja: '既存の管理画面を React に載せ替える仕事です。画面数は約40、段階的な移行を前提としています。',
    en: 'Moving an existing admin console over to React. Around 40 screens, migrated in stages.',
  },
  2: {
    ja: '決済のコア部分を担当します。日次で数十万件の取引を処理しており、障害時の影響範囲が大きい領域です。',
    en: 'Owning the core of the payments stack. It clears several hundred thousand transactions a day, so failures are costly.',
  },
  3: {
    ja: '20年近く動いている社内システムを、止めずに作り替えます。仕様書は残っておらず、現行コードが仕様です。',
    en: 'Rebuilding an internal system that has run for nearly twenty years, without taking it offline. There is no spec; the code is the spec.',
  },
  4: {
    ja: '分析基盤をゼロから作ります。現在は各部署が個別に集計しており、数字が一致しない状態の解消が目的です。',
    en: 'Building an analytics platform from nothing. Teams currently count things their own way and the numbers disagree.',
  },
  5: {
    ja: '自社サービスのモバイル版を新規に立ち上げます。Web 版は既にあり、API はそのまま使えます。',
    en: 'Launching the mobile version of our own service. The web app already exists and its API can be reused.',
  },
  6: {
    ja: 'オンプレミスで動いている基幹システムをクラウドへ移します。移行計画の立案から参加していただきます。',
    en: 'Moving a core on-premise system to the cloud. You will be involved from planning the migration onward.',
  },
  7: {
    ja: '公開済みの API の保守と、新しいエンドポイントの追加です。利用企業が約200社あり、互換性の維持が前提になります。',
    en: 'Maintaining a public API and adding new endpoints. Around 200 companies depend on it, so compatibility comes first.',
  },
  8: {
    ja: '学習済みモデルを本番で動かすための基盤を整えます。現在は手動でデプロイしており、再現性がない状態です。',
    en: 'Setting up the serving layer for trained models. Deployment is manual today and nothing is reproducible.',
  },
  9: {
    ja: 'Vue 2 で書かれた画面を React へ移していきます。両方が並走する期間が長いため、その設計も含めた仕事です。',
    en: 'Migrating screens written in Vue 2 over to React. The two will run side by side for a long time, and designing that is part of the job.',
  },
  10: {
    ja: 'ビルドに40分かかる状態を改善します。テストの並列化とキャッシュ設計から着手する想定です。',
    en: 'Builds currently take forty minutes. The plan starts with parallelising tests and rethinking the cache.',
  },
};

const RECORDS: JobRecord[] = [
  {
    id: 1,
    title: { ja: 'フロントエンド開発者の募集', en: 'Frontend developer' },
    category: 1,
    price: 7500000,
    country: 2,
    address: { ja: 'カリフォルニア州 サンノゼ', en: 'San Jose, CA' },
    company: 'Northline Systems',
    remote: 1,
    contract: 1,
    tags: ['React', 'TypeScript'],
    published_at: '2026-12-26',
  },
  {
    id: 2,
    title: { ja: 'バックエンドエンジニア（決済基盤）', en: 'Backend engineer, payments platform' },
    category: 2,
    price: 9200000,
    country: 5,
    address: { ja: 'ベルリン', en: 'Berlin' },
    company: 'Hafen Digital',
    remote: 1,
    contract: 1,
    tags: ['Go', 'PHP', 'AWS'],
    published_at: '2026-12-25',
  },
  {
    id: 3,
    title: { ja: '社内システムのリプレイス担当', en: 'Engineer for an internal system rebuild' },
    category: 3,
    price: 8100000,
    country: 3,
    address: { ja: 'トロント', en: 'Toronto' },
    company: 'Maple Grid',
    remote: 4,
    contract: 1,
    tags: ['PHP', 'React', 'Docker'],
    published_at: '2026-12-22',
  },
  {
    id: 4,
    title: { ja: 'データ基盤の構築と運用', en: 'Build and run the data platform' },
    category: 5,
    price: 10400000,
    country: 4,
    address: { ja: 'ロンドン', en: 'London' },
    company: 'Thamesworks',
    remote: 1,
    contract: 2,
    tags: ['Python', 'AWS'],
    published_at: '2026-12-19',
  },
  {
    id: 5,
    title: { ja: 'モバイルアプリの新規開発', en: 'Mobile app, built from scratch' },
    category: 4,
    price: 7800000,
    country: 8,
    address: { ja: 'シドニー', en: 'Sydney' },
    company: 'Harbourpoint',
    remote: 1,
    contract: 1,
    tags: ['Swift', 'Kotlin'],
    published_at: '2026-12-16',
  },
  {
    id: 6,
    title: { ja: 'クラウド移行の設計と実装', en: 'Design and deliver a cloud migration' },
    category: 6,
    price: 11000000,
    country: 2,
    address: { ja: 'ワシントン州 シアトル', en: 'Seattle, WA' },
    company: 'Cascade Ridge',
    remote: 3,
    contract: 2,
    tags: ['AWS', 'Docker', 'Go'],
    published_at: '2026-12-11',
  },
  {
    id: 7,
    title: { ja: '既存 API の保守と機能追加', en: 'Maintain and extend an existing API' },
    category: 2,
    price: 6900000,
    country: 6,
    address: { ja: 'リヨン', en: 'Lyon' },
    company: 'Atelier Rhone',
    remote: 1,
    contract: 3,
    tags: ['PHP', 'TypeScript'],
    published_at: '2026-12-08',
  },
  {
    id: 8,
    title: { ja: '機械学習モデルの運用基盤づくり', en: 'Serving infrastructure for ML models' },
    category: 9,
    price: 12500000,
    country: 10,
    address: { ja: 'ベンガルール', en: 'Bengaluru' },
    company: 'Deccan Compute',
    remote: 1,
    contract: 1,
    tags: ['Python', 'Rust', 'AWS'],
    published_at: '2026-12-03',
  },
  {
    id: 9,
    title: { ja: 'Vue から React への移行支援', en: 'Support a Vue to React migration' },
    category: 1,
    price: 8600000,
    country: 4,
    address: { ja: 'マンチェスター', en: 'Manchester' },
    company: 'Pennine Labs',
    remote: 1,
    contract: 1,
    tags: ['React', 'Vue.js', 'TypeScript'],
    published_at: '2026-12-01',
  },
  {
    id: 10,
    title: { ja: 'CI/CD の整備と開発環境の改善', en: 'CI/CD and developer tooling' },
    category: 8,
    price: 9800000,
    country: 5,
    address: { ja: 'ミュンヘン', en: 'Munich' },
    company: 'Isarbyte',
    remote: 2,
    contract: 2,
    tags: ['Docker', 'AWS', 'Go'],
    published_at: '2026-11-27',
  },
];

const byId = <T extends { id: number }>(list: T[], id: number): T => {
  const found = list.find((item) => item.id === id);
  if (!found) throw new Error(`マスタに ID ${id} がありません`);
  return found;
};

const named = (list: Master[], id: number, locale: Locale): Named => ({
  id,
  name: byId(list, id).name[locale],
});

const tagId = (name: string) => TAGS.indexOf(name) + 1;

const leadOf = (id: number, locale: Locale) => LEAD[id]?.[locale] ?? '';

const toJob = (record: JobRecord, { locale, viewer }: RequestContext): Job => ({
  id: record.id,
  title: record.title[locale],
  body: `${leadOf(record.id, locale)}\n\n${BODY[locale]}`,
  published_at: record.published_at,
  image_url: null,
  ...(viewer === 'member' && { price: `¥${record.price.toLocaleString('en-US')}` }),
  company: {
    id: record.id,
    name: record.company,
    address: record.address[locale],
    country: named(COUNTRIES, record.country, locale),
  },
  category: named(CATEGORIES, record.category, locale),
  contract_type: named(CONTRACTS, record.contract, locale),
  tag: record.tags.map((name) => ({ id: tagId(name), name })),
  remote: named(REMOTES, record.remote, locale),
});

const matches = (selected: number[], value: number) =>
  selected.length === 0 || selected.includes(value);

export function searchJobs(filters: JobFilters, context: RequestContext): Job[] {
  const keyword = filters.q.toLowerCase();
  const records = RECORDS.filter(
    (record) =>
      matches(filters.category_id, record.category) &&
      matches(filters.country_id, record.country) &&
      matches(filters.remote_id, record.remote) &&
      matches(filters.contract_type_id, record.contract) &&
      (filters.tag.length === 0 || record.tags.some((name) => filters.tag.includes(tagId(name)))) &&
      `${record.title[context.locale]} ${record.company} ${record.tags.join(' ')}`
        .toLowerCase()
        .includes(keyword),
  );
  if (filters.sort === 'high') records.sort((a, b) => b.price - a.price);
  if (filters.sort === 'low') records.sort((a, b) => a.price - b.price);
  return records.map((record) => toJob(record, context));
}

export function findJob(id: number, context: RequestContext): JobDetail | null {
  const record = RECORDS.find((item) => item.id === id);
  if (!record) return null;
  const relate = RECORDS.filter(
    (item) => item.id !== id && item.tags.some((name) => record.tags.includes(name)),
  ).slice(0, RELATE_LIMIT);
  return {
    ...toJob(record, context),
    ...(context.viewer === 'member' && { url: `https://example.com/jobs/${id}` }),
    relate: relate.map((item) => toJob(item, context)),
  };
}

export const countryPhoto = (id: number) => COUNTRIES.find((country) => country.id === id)?.photo;
