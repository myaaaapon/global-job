/**
 * GET /api/jobs と GET /api/jobs/{id} の応答の型。
 * キー名と入れ子は api の JobRepository::formatItem() に合わせる。
 */

export type Named = {
  id: number;
  name: string;
};

export type Job = {
  id: number;
  title: string;
  body: string;
  /** YYYY-MM-DD */
  published_at: string | null;
  image_url: string | null;
  /** 非会員には返さない（要件定義）。DB のカラムは文字列 */
  price?: string;
  company: {
    id: number;
    name: string;
    address: string;
    country: Named;
  };
  category: Named;
  contract_type: Named;
  tag: Named[];
  remote: Named;
};

export type JobDetail = Job & {
  /** 求人元のページ。非会員には返さない（要件定義） */
  url?: string;
  relate: Job[];
};

/** Laravel の LengthAwarePaginator を JSON にした形のうち、画面で使う項目 */
export type Paginated<T> = {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
};
