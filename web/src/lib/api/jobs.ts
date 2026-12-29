/**
 * 求人の取得。会員のトークンを付けて呼ぶため、サーバーでだけ読み込む。
 * 失敗したときは ApiError を投げる。
 */

import 'server-only';
import type { Locale } from '@/lib/i18n/messages';
import { getToken } from '@/lib/preferences';
import { toApiQuery } from '@/lib/searchParams';
import { ApiError, apiFetch, readJson } from './client';
import { restrictFilters, type JobFilters, type Viewer } from './filters';
import type { JobDetail, JobPage } from './types';

export type RequestContext = {
  locale: Locale;
  viewer: Viewer;
};

export type JobSearchResult = JobPage & {
  /** 会員のつもりで指定した並び順を API が拒否し、新着順で取り直した */
  sortRejected: boolean;
};

/** GET /api/jobs */
export async function getJobs(
  filters: JobFilters,
  context: RequestContext,
): Promise<JobSearchResult> {
  const token = await getToken();
  const allowed = restrictFilters(filters, context.viewer);
  const request = (target: JobFilters) => {
    const query = new URLSearchParams(toApiQuery(target));
    /** 件数は絞り込み欄に要る。API は指定がなければ返さない */
    query.set('facets', '1');
    return apiFetch(`/api/jobs?${query}`, { token });
  };

  let response = await request(allowed);
  /** トークンが失効していると API は非会員として扱い、報酬順を 422 で拒否する */
  const sortRejected = response.status === 422 && allowed.sort !== 'new';
  if (sortRejected) response = await request({ ...allowed, sort: 'new' });
  if (!response.ok) throw new ApiError(response.status);

  const page = (await readJson(response)) as Partial<JobPage> | null;
  if (!Array.isArray(page?.data) || !page.meta?.facets) throw new ApiError(response.status);
  return { data: page.data, meta: page.meta, sortRejected };
}

/** GET /api/jobs/{id}。該当がなければ null（API では 404） */
export async function getJob(id: number): Promise<JobDetail | null> {
  /** API の引数は int のため、整数でない値は問い合わせずに該当なしにする */
  if (!Number.isSafeInteger(id) || id <= 0) return null;
  const response = await apiFetch(`/api/jobs/${id}`, { token: await getToken() });
  if (response.status === 404) return null;
  if (!response.ok) throw new ApiError(response.status);
  const body = (await readJson(response)) as { data?: JobDetail } | null;
  if (!body?.data) throw new ApiError(response.status);
  return body.data;
}
