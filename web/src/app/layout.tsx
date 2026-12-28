import type { Metadata } from 'next';
import { SiteFooter } from '@/components/SiteFooter';
import { SiteHeader } from '@/components/SiteHeader';
import { getPreferences } from '@/lib/preferences';
import './globals.css';

export const metadata: Metadata = {
  title: { default: 'G-Job', template: '%s | G-Job' },
};

export default async function RootLayout({ children }: LayoutProps<'/'>) {
  const context = await getPreferences();
  return (
    <html lang={context.locale}>
      <body>
        <SiteHeader {...context} />
        {children}
        <SiteFooter locale={context.locale} />
      </body>
    </html>
  );
}
