import type { Metadata } from 'next';
import Link from 'next/link';
import { LoginForm } from '@/components/LoginForm';
import styles from '@/components/LoginForm.module.css';
import ui from '@/components/ui.module.css';
import { messages } from '@/lib/i18n/messages';
import { getPreferences } from '@/lib/preferences';

export async function generateMetadata(): Promise<Metadata> {
  const { locale } = await getPreferences();
  return { title: messages[locale].login };
}

export default async function LoginPage() {
  const { locale } = await getPreferences();
  const t = messages[locale];
  return (
    <>
      <div className={ui.wrap}>
        <div className={ui.crumb}>
          <Link href="/">{t.breadcrumb_home}</Link>
          <span>›</span>
          {t.login}
        </div>
      </div>
      <main className={`${ui.wrap} ${ui.main}`}>
        <div className={`${ui.panel} ${styles.panel}`}>
          <h2>{t.login}</h2>
          <LoginForm t={t} />
        </div>
      </main>
    </>
  );
}
