/**
 * 求人の取得。いまは API に接続せず、モックデータを返す。
 * 非会員に返さない値を含むため、サーバーでだけ読み込む。
 * 接続するときは、この2つの関数の中身を差し替える。
 */

import 'server-only';
import type { Locale } from '@/lib/i18n/messages';
import { findJob, searchJobs } from '@/lib/mock/jobs';
import { restrictFilters, type JobFilters, type Viewer } from './filters';
import type { Job, JobDetail, Paginated } from './types';

export type RequestContext = {
  locale: Locale;
  viewer: Viewer;
};

/** GET /api/jobs */
export async function getJobs(
  filters: JobFilters,
  context: RequestContext,
): Promise<Paginated<Job>> {
  const data = searchJobs(restrictFilters(filters, context.viewer), context);
  return { data, current_page: 1, last_page: 1, per_page: data.length, total: data.length };
}

/** GET /api/jobs/{id}。該当がなければ null（API では 404） */
export async function getJob(id: number, context: RequestContext): Promise<JobDetail | null> {
  return findJob(id, context);
}
