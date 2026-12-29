/**
 * GET /api/jobs と GET /api/jobs/{id} の応答の型。
 * キー名と入れ子は api の JobResource::toArray() に合わせる。
 */

export type Named = {
  id: number;
  name: string;
};

export type Salary = {
  /** DB の decimal は文字列で返る */
  min: string | number | null;
  max: string | number | null;
  /** ISO 4217 */
  currency: string | null;
  /** year、month、hour */
  interval: string | null;
  /** 取得元の表記 */
  raw: string | null;
};

export type JobLocation = {
  /** ISO 3166-1 alpha-2。取得元の表記から変換できなければ null */
  country_code: string | null;
  /** ISO 3166-2 */
  subdivision_code: string | null;
  city_name: string | null;
  latitude: string | number | null;
  longitude: string | number | null;
  raw_location: string;
};

export type Job = {
  id: number;
  title: string;
  description: string;
  /** ISO 8601 (オフセット付きの日時)。取得元が公開した日の 0 時で、時刻に意味はない */
  published_on: string | null;
  image_url: string | null;
  /** 非会員の応答にはキーごとない（要件定義） */
  salary?: Salary;
  company: {
    id: number;
    name: string;
    /** 本社の国。分からない取得元がある */
    country: { code: string; name: string } | null;
  };
  locations: JobLocation[];
  category: Named;
  contract_type: Named;
  tags: Named[];
  remote_type: Named;
};

export type JobDetail = Job & {
  /** 求人元のページ。非会員の応答にはキーごとない（要件定義） */
  url?: string;
  related_jobs: Job[];
};

type IdCount = { id: number; count: number };

export type FacetCounts = {
  categories: IdCount[];
  company_country_codes: { code: string; count: number }[];
  remote_types: IdCount[];
  contract_types: IdCount[];
  tags: (IdCount & { name: string })[];
};

/** Laravel のリソースのページネーションのうち、画面で使う項目 */
export type JobPage = {
  data: Job[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    /** facets=1 を付けた呼び出しの応答にだけある。一覧の取得は常に付ける */
    facets: FacetCounts;
  };
};
