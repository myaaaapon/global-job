'use client';

import Link from 'next/link';
import { usePathname } from 'next/navigation';

/** 現在の画面が href の配下なら、現在地として示す */
export function NavLink({ href, children }: { href: string; children: React.ReactNode }) {
  const pathname = usePathname();
  return (
    <Link href={href} aria-current={pathname.startsWith(href) ? 'page' : undefined}>
      {children}
    </Link>
  );
}
