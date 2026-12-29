import Link from 'next/link';
import type { JobFilters } from '@/lib/api/filters';
import type { Messages } from '@/lib/i18n/messages';
import { jobsHref } from '@/lib/searchParams';
import styles from './Pager.module.css';
import ui from './ui.module.css';

export function Pager({
  filters,
  current,
  last,
  t,
}: {
  filters: JobFilters;
  current: number;
  last: number;
  t: Messages;
}) {
  if (last <= 1 && current <= 1) return null;
  /** 最終ページより後を開いたときは、最終ページへ戻れるようにする */
  const previous = Math.min(current - 1, last);
  return (
    <nav className={styles.pager} aria-label={t.pager_nav}>
      {previous >= 1 && (
        <Link className={ui.btnLine} rel="prev" href={jobsHref({ ...filters, page: previous })}>
          {t.page_prev}
        </Link>
      )}
      <span className={styles.position}>
        {current} / {last}
      </span>
      {current < last && (
        <Link className={ui.btnLine} rel="next" href={jobsHref({ ...filters, page: current + 1 })}>
          {t.page_next}
        </Link>
      )}
    </nav>
  );
}
