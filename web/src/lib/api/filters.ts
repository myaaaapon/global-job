/**
 * 絞り込み条件。クライアント部品からも読むため、サーバー専用のモジュールを読み込まない。
 */

export type Viewer = 'guest' | 'member';

export const SORT_ORDERS = ['new', 'high', 'low'] as const;
export type SortOrder = (typeof SORT_ORDERS)[number];

/**
 * API が受け付ける q の文字数。
 * API 側にも同じ値があり（IndexRequest の KEYWORD_MAX_LENGTH）、ずれるとここで切った値を API が拒む。
 */
export const KEYWORD_MAX_LENGTH = 100;

/** GET /api/jobs のクエリ。同じ条件の複数の値は、いずれかに一致すればよい */
export type JobFilters = {
  q: string;
  categories: number[];
  /** ISO 3166-1 alpha-2 */
  company_country_codes: string[];
  remote_types: number[];
  contract_types: number[];
  tags: number[];
  sort: SortOrder;
  page: number;
};

export const EMPTY_FILTERS: JobFilters = {
  q: '',
  categories: [],
  company_country_codes: [],
  remote_types: [],
  contract_types: [],
  tags: [],
  sort: 'new',
  page: 1,
};

/** 非会員は報酬順を使えない。値を隠しても、並び順から大小が分かるため */
export function allowedSorts(viewer: Viewer): readonly SortOrder[] {
  return viewer === 'member' ? SORT_ORDERS : ['new'];
}

/** 閲覧者に許されない並び順は、新着順に置き換える */
export function restrictFilters(filters: JobFilters, viewer: Viewer): JobFilters {
  return allowedSorts(viewer).includes(filters.sort) ? filters : { ...filters, sort: 'new' };
}
