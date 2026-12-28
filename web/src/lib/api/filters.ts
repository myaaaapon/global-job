/**
 * 絞り込み条件。クライアント部品からも読むため、データを持つモジュールを読み込まない。
 */

export type Viewer = 'guest' | 'member';

export const SORT_ORDERS = ['new', 'high', 'low'] as const;
export type SortOrder = (typeof SORT_ORDERS)[number];

/**
 * 画面の絞り込み条件。
 * 現在の API が受け付けるのは category_id、country_id、remote_id（各1つ）、tag、limit だけで、
 * 複数選択、キーワード、契約形態、並び替えは未対応。
 */
export type JobFilters = {
  q: string;
  category_id: number[];
  country_id: number[];
  remote_id: number[];
  contract_type_id: number[];
  tag: number[];
  sort: SortOrder;
};

export const EMPTY_FILTERS: JobFilters = {
  q: '',
  category_id: [],
  country_id: [],
  remote_id: [],
  contract_type_id: [],
  tag: [],
  sort: 'new',
};

/** 非会員は報酬順を使えない。値を隠しても、並び順から大小が分かるため */
export function allowedSorts(viewer: Viewer): readonly SortOrder[] {
  return viewer === 'member' ? SORT_ORDERS : ['new'];
}

/** 閲覧者に許されない並び順は、新着順に置き換える */
export function restrictFilters(filters: JobFilters, viewer: Viewer): JobFilters {
  return allowedSorts(viewer).includes(filters.sort) ? filters : { ...filters, sort: 'new' };
}
