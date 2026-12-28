import Link from 'next/link';
import { messages, type Locale, type Messages } from '@/lib/i18n/messages';
import { CREDITS } from '@/lib/mock/content';
import { PendingLink } from './PendingLink';
import styles from './SiteFooter.module.css';
import ui from './ui.module.css';

const COLUMNS: { heading: keyof Messages | null; links: (keyof Messages)[] }[] = [
  { heading: 'ft_service', links: ['nav_search', 'ft_guide', 'ft_sitemap'] },
  { heading: 'ft_support', links: ['ft_faq', 'contact', 'ft_operator'] },
  { heading: null, links: ['ft_terms', 'ft_privacy'] },
];

const SHOWN_CREDITS = 6;

export function SiteFooter({ locale }: { locale: Locale }) {
  const t = messages[locale];
  return (
    <footer className={styles.footer}>
      <div className={`${ui.wrap} ${styles.inner}`}>
        <div className={styles.brand}>
          <b>G-Job</b>
          <p>{t.ft_about}</p>
          <p className={styles.credit}>
            {t.photo_credit} —{' '}
            {CREDITS.slice(0, SHOWN_CREDITS).map(([name, url], index) => (
              <span key={url}>
                {index > 0 && t.credit_sep}
                <a href={url} target="_blank" rel="noopener noreferrer">
                  {name}
                </a>
              </span>
            ))}{' '}
            {t.credit_more}
          </p>
        </div>
        <nav className={styles.nav} aria-label={t.footer_nav}>
          {COLUMNS.map(({ heading, links }) => (
            <ul key={links.join()}>
              <li>
                <b>{heading ? t[heading] : '\u00a0'}</b>
              </li>
              {links.map((key) => (
                <li key={key}>
                  {key === 'nav_search' ? (
                    <Link href="/jobs">{t[key]}</Link>
                  ) : (
                    <PendingLink title={t.not_ready}>{t[key]}</PendingLink>
                  )}
                </li>
              ))}
            </ul>
          ))}
        </nav>
      </div>
      <div className={styles.copyright}>
        <div className={`${ui.wrap} ${styles.copyrightInner}`}>© G-Job</div>
      </div>
    </footer>
  );
}
