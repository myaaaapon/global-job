import Link from 'next/link';
import { logout, setLocale } from '@/lib/actions';
import type { RequestContext } from '@/lib/api/jobs';
import { LOCALES, messages } from '@/lib/i18n/messages';
import { NavLink } from './NavLink';
import { PendingLink } from './PendingLink';
import styles from './SiteHeader.module.css';
import ui from './ui.module.css';

export function SiteHeader({ locale, viewer }: RequestContext) {
  const t = messages[locale];
  const member = viewer === 'member';
  return (
    <header>
      <div className={styles.utility}>
        <div className={`${ui.wrap} ${styles.utilityInner}`}>
          <span className={styles.lead}>{t.tagline}</span>
          <span className={styles.spacer} />
          <PendingLink title={t.not_ready}>{t.help}</PendingLink>
          <PendingLink title={t.not_ready}>{t.contact}</PendingLink>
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
          <nav className={styles.nav} aria-label={t.main_nav}>
            <Link href="/">{t.nav_home}</Link>
            <NavLink href="/jobs">{t.nav_search}</NavLink>
            <PendingLink title={t.not_ready}>{member ? t.nav_mypage : t.nav_register}</PendingLink>
          </nav>
          <div className={styles.right}>
            {member ? (
              <form action={logout}>
                <button type="submit" className={ui.btnLine}>
                  {t.logout}
                </button>
              </form>
            ) : (
              <>
                <Link className={ui.btnLine} href="/login">
                  {t.login}
                </Link>
                <PendingLink className={ui.btnSm} title={t.not_ready}>
                  {t.nav_register}
                </PendingLink>
              </>
            )}
          </div>
        </div>
      </div>
    </header>
  );
}
