'use client';

import { useRouter } from 'next/navigation';
import { useEffect, useOptimistic, useRef, useTransition, type ReactNode } from 'react';
import { EMPTY_FILTERS, SORT_ORDERS, type JobFilters } from '@/lib/api/jobs';
import type { Messages } from '@/lib/i18n/messages';
import { toQueryString, type IdKey } from '@/lib/searchParams';
import styles from './JobSearch.module.css';
import ui from './ui.module.css';

export type Facet = {
  key: IdKey;
  title: string;
  options: { id: number; label: string; count: number }[];
};

type Props = {
  t: Messages;
  filters: JobFilters;
  facets: Facet[];
  total: number;
  /** サーバーで描画した検索結果 */
  children: ReactNode;
};

/** 条件は URL に持たせ、変更のたびにサーバーで絞り込み直す */
export function JobSearch({ t, filters, facets, total, children }: Props) {
  const router = useRouter();
  const [, startTransition] = useTransition();
  const [current, setCurrent] = useOptimistic(filters);
  const keyword = useRef<HTMLInputElement>(null);

  /** 戻る操作などで URL が変わったときに、入力欄を合わせる */
  useEffect(() => {
    if (keyword.current) keyword.current.value = filters.q;
  }, [filters.q]);

  const apply = (change: Partial<JobFilters>) => {
    const next = { ...current, q: keyword.current?.value ?? '', ...change };
    startTransition(() => {
      setCurrent(next);
      const query = toQueryString(next);
      router.replace(query ? `/jobs?${query}` : '/jobs', { scroll: false });
    });
  };

  const toggle = (key: IdKey, id: number, checked: boolean) =>
    apply({
      [key]: checked ? [...current[key], id] : current[key].filter((value) => value !== id),
    });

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
                  <label key={option.id}>
                    <input
                      type="checkbox"
                      checked={current[facet.key].includes(option.id)}
                      onChange={(event) => toggle(facet.key, option.id, event.target.checked)}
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
                    apply({ sort: SORT_ORDERS.find((order) => order === event.target.value) })
                  }
                >
                  {SORT_ORDERS.map((order) => (
                    <option key={order} value={order}>
                      {t[`sort_${order}`]}
                    </option>
                  ))}
                </select>
              </label>
            </div>
            {children}
            {/* API に接続するまでは、モックと同じ見た目だけの表示 */}
            <div className={styles.pager} aria-hidden="true">
              <span className={styles.current}>1</span>
              <span>2</span>
              <span>3</span>
              <span className={styles.gap}>…</span>
              <span>43</span>
              <span>›</span>
            </div>
          </div>
        </div>
      </main>
    </>
  );
}
