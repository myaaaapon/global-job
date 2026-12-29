/**
 * 言語とログインの状態を cookie から読む。
 * 閲覧者はトークンがあれば会員とする。トークンが有効かどうかは API が判定する。
 */

import { cookies } from 'next/headers';
import type { RequestContext } from '@/lib/api/jobs';
import { LOCALES, type Locale } from '@/lib/i18n/messages';

export const LOCALE_COOKIE = 'gjob-lang';
export const TOKEN_COOKIE = 'gjob-token';

/** 戻り値はブラウザに渡る値（props など）に入れない */
export async function getToken(): Promise<string | undefined> {
  return (await cookies()).get(TOKEN_COOKIE)?.value || undefined;
}

export async function getPreferences(): Promise<RequestContext> {
  const locale = (await cookies()).get(LOCALE_COOKIE)?.value;
  return {
    locale: LOCALES.find((value): value is Locale => value === locale) ?? 'ja',
    viewer: (await getToken()) ? 'member' : 'guest',
  };
}
