/** 絞り込み条件と URL のクエリ文字列を相互に変換する */

import { EMPTY_FILTERS, SORT_ORDERS, type JobFilters } from '@/lib/api/filters';

export const ID_KEYS = [
  'category_id',
  'country_id',
  'remote_id',
  'contract_type_id',
  'tag',
] as const;
export type IdKey = (typeof ID_KEYS)[number];

export type RawSearchParams = Record<string, string | string[] | undefined>;

const toArray = (value: string | string[] | undefined) =>
  value === undefined ? [] : [value].flat();

export function parseFilters(params: RawSearchParams): JobFilters {
  const filters: JobFilters = {
    ...EMPTY_FILTERS,
    q: toArray(params.q)[0] ?? '',
    sort: SORT_ORDERS.find((order) => order === toArray(params.sort)[0]) ?? 'new',
  };
  for (const key of ID_KEYS) {
    filters[key] = toArray(params[key])
      .map(Number)
      .filter((id) => Number.isInteger(id) && id > 0);
  }
  return filters;
}

export function toQueryString(filters: JobFilters): string {
  const params = new URLSearchParams();
  if (filters.q) params.set('q', filters.q);
  for (const key of ID_KEYS) filters[key].forEach((id) => params.append(key, String(id)));
  if (filters.sort !== 'new') params.set('sort', filters.sort);
  return params.toString();
}
