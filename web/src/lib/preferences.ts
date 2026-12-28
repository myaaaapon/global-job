/**
 * 言語と「非会員 / 会員」の表示を cookie から読む。
 * 会員の表示はモック確認用の切り替えで、認証ではない。API に接続するときは認証結果に置き換える。
 */

import { cookies } from 'next/headers';
import type { Viewer } from '@/lib/api/filters';
import type { RequestContext } from '@/lib/api/jobs';
import { LOCALES, type Locale } from '@/lib/i18n/messages';

export const LOCALE_COOKIE = 'gjob-lang';
export const VIEWER_COOKIE = 'gjob-auth';
export const VIEWERS: readonly Viewer[] = ['guest', 'member'];

export async function getPreferences(): Promise<RequestContext> {
  const store = await cookies();
  const locale = store.get(LOCALE_COOKIE)?.value;
  const viewer = store.get(VIEWER_COOKIE)?.value;
  return {
    locale: LOCALES.find((value): value is Locale => value === locale) ?? 'ja',
    viewer: VIEWERS.find((value) => value === viewer) ?? 'guest',
  };
}
