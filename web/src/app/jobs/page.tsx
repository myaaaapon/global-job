import type { Metadata } from 'next';
import Link from 'next/link';
import { ApiErrorPanel } from '@/components/ApiErrorPanel';
import { JobList } from '@/components/JobList';
import { JobSearch } from '@/components/JobSearch';
import { Pager } from '@/components/Pager';
import ui from '@/components/ui.module.css';
import { ApiError } from '@/lib/api/client';
import { allowedSorts, restrictFilters, type JobFilters } from '@/lib/api/filters';
import { getJobs, type RequestContext } from '@/lib/api/jobs';
import { buildFacets } from '@/lib/facets';
import { messages } from '@/lib/i18n/messages';
import { getPreferences } from '@/lib/preferences';
import { jobsHref, parseFilters } from '@/lib/searchParams';

export async function generateMetadata(): Promise<Metadata> {
  const { locale } = await getPreferences();
  return { title: messages[locale].nav_search };
}

/** 接続の失敗は画面に出すため、例外にせず値で返す */
const search = (filters: JobFilters, context: RequestContext) =>
  getJobs(filters, context).catch((error: unknown) => {
    if (error instanceof ApiError) return error;
    throw error;
  });

export default async function JobsPage({ searchParams }: PageProps<'/jobs'>) {
  const context = await getPreferences();
  const t = messages[context.locale];
  const requested = restrictFilters(parseFilters(await searchParams), context.viewer);
  const result = await search(requested, context);

  const heading = (
    <div className={ui.wrap}>
      <h1 className={ui.visuallyHidden}>{t.nav_search}</h1>
      <div className={ui.crumb}>
        <Link href="/">{t.breadcrumb_home}</Link>
        <span>›</span>
        {t.breadcrumb_search}
      </div>
    </div>
  );
  if (result instanceof ApiError) {
    return (
      <>
        {heading}
        <ApiErrorPanel
          status={result.status}
          locale={context.locale}
          retryHref={jobsHref(requested)}
        />
      </>
    );
  }

  const filters: JobFilters = result.sortRejected ? { ...requested, sort: 'new' } : requested;
  return (
    <>
      {heading}
      <JobSearch
        t={t}
        filters={filters}
        sorts={allowedSorts(context.viewer)}
        facets={buildFacets(result.meta.facets, context.locale)}
        total={result.meta.total}
      >
        {result.sortRejected && (
          <p role="alert">
            {t.session_expired} <Link href="/login">{t.login}</Link>
          </p>
        )}
        <JobList jobs={result.data} context={context} />
        <Pager
          filters={filters}
          current={result.meta.current_page}
          last={result.meta.last_page}
          t={t}
        />
      </JobSearch>
    </>
  );
}
