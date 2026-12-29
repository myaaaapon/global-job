import { messages, type Locale } from '@/lib/i18n/messages';
import ui from './ui.module.css';

/** API から求人を取得できないときの表示。status が 422 なら条件の誤りとして案内する */
export function ApiErrorPanel({
  status,
  locale,
  retryHref,
}: {
  status: number | null;
  locale: Locale;
  retryHref: string;
}) {
  const t = messages[locale];
  const invalid = status === 422;
  return (
    <main className={`${ui.wrap} ${ui.main}`}>
      <div className={ui.panel} role="alert">
        <div className={ui.pad}>
          <p>{invalid ? t.invalid_query : t.api_down}</p>
          {/** 同じ URL を取り直すため、クライアントの遷移ではなく読み込み直す */}
          <a className={ui.btnLine} href={invalid ? '/jobs' : retryHref}>
            {invalid ? t.reset : t.reload}
          </a>
        </div>
      </div>
    </main>
  );
}
