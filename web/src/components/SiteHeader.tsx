import Link from 'next/link';
import { setLocale, setViewer } from '@/lib/actions';
import type { RequestContext } from '@/lib/api/jobs';
import { LOCALES, messages } from '@/lib/i18n/messages';
import { VIEWERS } from '@/lib/preferences';
import styles from './SiteHeader.module.css';
import ui from './ui.module.css';

/** 会員登録、マイページ、ご利用ガイドなどは画面が未実装のため、リンク先は # にしている */
export function SiteHeader({ locale, viewer }: RequestContext) {
  const t = messages[locale];
  const member = viewer === 'member';
  return (
    <header>
      <div className={styles.utility}>
        <div className={`${ui.wrap} ${styles.utilityInner}`}>
          <span className={styles.lead}>{t.tagline}</span>
          <span className={styles.spacer} />
          <a href="#">{t.help}</a>
          <a href="#">{t.contact}</a>
          <form action={setLocale} className={styles.langSel}>
            {LOCALES.map((code) => (
              <button key={code} name="locale" value={code} aria-pressed={code === locale}>
                {code.toUpperCase()}
              </button>
            ))}
          </form>
        </div>
      </div>
      <div className={styles.header}>
        <div className={`${ui.wrap} ${styles.headerInner}`}>
          <Link className={styles.logo} href="/">
            G<em>-</em>Job
          </Link>
          <nav className={styles.nav}>
            <Link href="/">{t.nav_home}</Link>
            {/* この PR の画面はどちらも「求人を探す」の配下にある */}
            <Link href="/jobs" aria-current="page">
              {t.nav_search}
            </Link>
            <a href="#">{member ? t.nav_mypage : t.nav_register}</a>
          </nav>
          <div className={styles.right}>
            <span className={styles.viewAs}>
              {t.viewas}
              <form action={setViewer} className={styles.seg}>
                {VIEWERS.map((value) => (
                  <button key={value} name="viewer" value={value} aria-pressed={value === viewer}>
                    {t[value]}
                  </button>
                ))}
              </form>
            </span>
            {!member && (
              <a className={ui.btnSm} href="#">
                {t.nav_register}
              </a>
            )}
          </div>
        </div>
      </div>
    </header>
  );
}
