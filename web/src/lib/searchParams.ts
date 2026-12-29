/** 絞り込み条件と URL のクエリ文字列を相互に変換する */

import { EMPTY_FILTERS, KEYWORD_MAX_LENGTH, SORT_ORDERS, type JobFilters } from '@/lib/api/filters';
import { CATEGORIES, CONTRACT_TYPES, REMOTE_TYPES, type Master } from '@/lib/api/masters';

export const LIST_KEYS = [
  'categories',
  'company_country_codes',
  'remote_types',
  'contract_types',
  'tags',
] as const;
export type ListKey = (typeof LIST_KEYS)[number];

export type RawSearchParams = Record<string, string | string[] | undefined>;

const toArray = (value: string | string[] | undefined) =>
  value === undefined ? [] : [value].flat();

const positiveIntegers = (values: string[]) =>
  [...new Set(values.map(Number))].filter((value) => Number.isSafeInteger(value) && value > 0);

/** API は対応表にない値を 422 にするため、URL の不正な値はここで落とす */
const masterIds = (values: string[], masters: readonly Master[]) =>
  positiveIntegers(values).filter((id) => masters.some((master) => master.id === id));

export function parseFilters(params: RawSearchParams): JobFilters {
  return {
    ...EMPTY_FILTERS,
    /**
     * API は前後の空白を除き、空の値を 422 にするため、空白だけの指定は条件なしにする。
     * 文字数で数えるため、サロゲートペアを分けずに切る。
     */
    q: Array.from((toArray(params.q)[0] ?? '').trim())
      .slice(0, KEYWORD_MAX_LENGTH)
      .join('')
      .trim(),
    categories: masterIds(toArray(params.categories), CATEGORIES),
    company_country_codes: [...new Set(toArray(params.company_country_codes))].filter((code) =>
      /^[A-Z]{2}$/.test(code),
    ),
    remote_types: masterIds(toArray(params.remote_types), REMOTE_TYPES),
    contract_types: masterIds(toArray(params.contract_types), CONTRACT_TYPES),
    tags: positiveIntegers(toArray(params.tags)),
    sort: SORT_ORDERS.find((order) => order === toArray(params.sort)[0]) ?? 'new',
    page: positiveIntegers(toArray(params.page))[0] ?? 1,
  };
}

function build(filters: JobFilters, listSuffix: '' | '[]') {
  const params = new URLSearchParams();
  if (filters.q) params.set('q', filters.q);
  for (const key of LIST_KEYS) {
    filters[key].forEach((value) => params.append(`${key}${listSuffix}`, String(value)));
  }
  if (filters.sort !== 'new') params.set('sort', filters.sort);
  if (filters.page > 1) params.set('page', String(filters.page));
  return params;
}

/** 画面の URL 用。既定値は載せない */
export const toQueryString = (filters: JobFilters) => build(filters, '').toString();

/** API 用。Laravel が配列として読むキー名にする */
export const toApiQuery = (filters: JobFilters) => build(filters, '[]').toString();

export function jobsHref(filters: JobFilters): string {
  const query = toQueryString(filters);
  return query ? `/jobs?${query}` : '/jobs';
}
