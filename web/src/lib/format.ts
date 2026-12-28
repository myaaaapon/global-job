import type { Messages } from '@/lib/i18n/messages';

/** モックデータの日付に合わせた基準日。API に接続するときは現在日時にする */
const TODAY = new Date('2026-12-28');
const DAY_MS = 86_400_000;
const NEW_WITHIN_DAYS = 7;

const daysSince = (date: string) =>
  Math.round((TODAY.getTime() - new Date(date).getTime()) / DAY_MS);

export const isNew = (date: string | null) => date !== null && daysSince(date) <= NEW_WITHIN_DAYS;

export function ago(date: string, t: Messages): string {
  const days = daysSince(date);
  if (days <= 0) return t.today;
  if (days === 1) return t.yesterday;
  return `${days}${t.days_ago}`;
}
