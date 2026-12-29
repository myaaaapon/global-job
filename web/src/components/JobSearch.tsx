'use client';

import { useRouter } from 'next/navigation';
import { useEffect, useOptimistic, useRef, useTransition, type ReactNode } from 'react';
import {
  EMPTY_FILTERS,
  KEYWORD_MAX_LENGTH,
  type JobFilters,
  type SortOrder,
} from '@/lib/api/filters';
import type { Messages } from '@/lib/i18n/messages';
import { jobsHref, type ListKey } from '@/lib/searchParams';
import styles from './JobSearch.module.css';
import ui from './ui.module.css';

export type Facet = {
  key: ListKey;
  title: string;
  options: { value: number | string; label: string; count: number }[];
};

type Props = {
  t: Messages;
  filters: JobFilters;
  facets: Facet[];
  /** 選べる並び順 */
  sorts: readonly SortOrder[];
  total: number;
  /** サーバーで描画した検索結果 */
  children: ReactNode;
};

/** 条件は URL に持たせ、変更のたびにサーバーで絞り込み直す */
export function JobSearch({ t, filters, facets, sorts, total, children }: Props) {
  const router = useRouter();
  const [, startTransition] = useTransition();
  const [current, setCurrent] = useOptimistic(filters);
  const keyword = useRef<HTMLInputElement>(null);

  /** 戻る操作などで URL が変わったときに、入力欄を合わせる */
  useEffect(() => {
    if (keyword.current) keyword.current.value = filters.q;
  }, [filters.q]);

  const apply = (change: Partial<JobFilters>) => {
    /** 条件を変えたら、1ページ目から表示する */
    const next = { ...current, q: keyword.current?.value ?? '', page: 1, ...change };
    startTransition(() => {
      setCurrent(next);
      router.replace(jobsHref(next), { scroll: false });
    });
  };

  const toggle = (key: ListKey, value: number | string, checked: boolean) => {
    const selected: (number | string)[] = current[key];
    apply({
      [key]: checked ? [...selected, value] : selected.filter((item) => item !== value),
    });
  };

  const reset = () => {
    if (keyword.current) keyword.current.value = '';
    apply({ ...EMPTY_FILTERS, sort: current.sort });
  };

  return (
    <>
      <div className={ui.wrap}>
        <form
          role="search"
          className={styles.searchBar}
          onSubmit={(event) => {
            event.preventDefault();
            apply({});
          }}
        >
          <div className={styles.searchRow}>
            <div className={styles.field}>
              <input
                ref={keyword}
                type="text"
                maxLength={KEYWORD_MAX_LENGTH}
                defaultValue={filters.q}
                placeholder={t.kw_ph}
                aria-label={t.search}
              />
            </div>
            <button type="submit" className={ui.btn}>
              {t.search}
            </button>
          </div>
        </form>
      </div>
      <main className={`${ui.wrap} ${ui.main}`}>
        <div className={ui.cols}>
          <aside className={ui.panel}>
            <h2>{t.filters_h}</h2>
            {facets.map((facet) => (
              <div key={facet.key} className={styles.facet}>
                <h3>{facet.title}</h3>
                {facet.options.map((option) => (
                  <label key={option.value}>
                    <input
                      type="checkbox"
                      checked={(current[facet.key] as (number | string)[]).includes(option.value)}
                      onChange={(event) => toggle(facet.key, option.value, event.target.checked)}
                    />
                    {option.label}
                    <span className={styles.facetCount}>{option.count}</span>
                  </label>
                ))}
              </div>
            ))}
            <div className={styles.facet}>
              <button type="button" className={`${ui.btnLine} ${ui.btnBlock}`} onClick={reset}>
                {t.reset}
              </button>
            </div>
          </aside>
          <div>
            <div className={styles.toolbar}>
              <div className={styles.count}>
                <b>{total}</b>
                {t.results}
              </div>
              <label className={styles.sort}>
                <span>{t.sort}</span>
                <select
                  value={current.sort}
                  onChange={(event) =>
                    apply({ sort: sorts.find((order) => order === event.target.value) })
                  }
                >
                  {sorts.map((order) => (
                    <option key={order} value={order}>
                      {t[`sort_${order}`]}
                    </option>
                  ))}
                </select>
              </label>
            </div>
            {children}
          </div>
        </div>
      </main>
    </>
  );
}
