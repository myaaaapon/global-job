import type { Metadata } from 'next';
import Link from 'next/link';
import { JobList } from '@/components/JobList';
import { JobSearch } from '@/components/JobSearch';
import ui from '@/components/ui.module.css';
import { allowedSorts, EMPTY_FILTERS, restrictFilters } from '@/lib/api/filters';
import { getJobs } from '@/lib/api/jobs';
import { buildFacets } from '@/lib/facets';
import { messages } from '@/lib/i18n/messages';
import { getPreferences } from '@/lib/preferences';
import { parseFilters } from '@/lib/searchParams';

export async function generateMetadata(): Promise<Metadata> {
  const { locale } = await getPreferences();
  return { title: messages[locale].nav_search };
}

export default async function JobsPage({ searchParams }: PageProps<'/jobs'>) {
  const context = await getPreferences();
  const t = messages[context.locale];
  const filters = restrictFilters(parseFilters(await searchParams), context.viewer);
  const [result, all] = await Promise.all([
    getJobs(filters, context),
    getJobs(EMPTY_FILTERS, context),
  ]);
  return (
    <>
      <div className={ui.wrap}>
        <h1 className={ui.visuallyHidden}>{t.nav_search}</h1>
        <div className={ui.crumb}>
          <Link href="/">{t.breadcrumb_home}</Link>
          <span>›</span>
          {t.breadcrumb_search}
        </div>
      </div>
      <JobSearch
        t={t}
        filters={filters}
        sorts={allowedSorts(context.viewer)}
        facets={buildFacets(all.data, context.locale)}
        total={result.total}
      >
        <JobList jobs={result.data} context={context} />
      </JobSearch>
    </>
  );
}
