import type { JobLocation, Salary } from '@/lib/api/types';
import type { Locale, Messages } from '@/lib/i18n/messages';

const DAY_MS = 86_400_000;
const NEW_WITHIN_DAYS = 7;

/**
 * 経過した時間ではなく、暦の日付の差を数える。時刻が付いていても、日付が変われば1日進む。
 * 「今日」は実行環境のタイムゾーンではなく、値に付いたオフセットで決める。
 */
function daysSince(date: string) {
  const instant = Date.parse(date);
  /** 先頭の19文字は、オフセットを除いた現地の日時 */
  const offset = Date.parse(`${date.slice(0, 19)}Z`) - instant;
  const day = (time: number) => Math.floor((time + offset) / DAY_MS);
  return day(Date.now()) - day(instant);
}

export const isNew = (date: string | null) => date !== null && daysSince(date) <= NEW_WITHIN_DAYS;

export function ago(date: string, t: Messages): string {
  const days = daysSince(date);
  if (days <= 0) return t.today;
  if (days === 1) return t.yesterday;
  return `${days}${t.days_ago}`;
}

export function countryName(code: string, locale: Locale): string {
  try {
    return new Intl.DisplayNames([locale], { type: 'region' }).of(code) ?? code;
  } catch {
    return code;
  }
}

/** 州などのコードは名前にできないため、国名に取得元の表記を添える */
export function locationName(location: JobLocation, locale: Locale): string {
  const { country_code: code, raw_location: raw } = location;
  return code ? `${countryName(code, locale)}・${raw}` : raw;
}

const PERIODS = { year: 'pay_year', month: 'pay_month', hour: 'pay_hour' } as const;

const isPeriod = (value: string): value is keyof typeof PERIODS => Object.hasOwn(PERIODS, value);

/** 通貨か期間が分からない金額は出せないため、その場合は null */
export function formatSalary(
  salary: Salary,
  locale: Locale,
  t: Messages,
): { amount: string; period: string } | null {
  const { currency, interval } = salary;
  if (!currency || !/^[A-Z]{3}$/.test(currency) || !interval || !isPeriod(interval)) return null;

  /** 記号だけでは USD と CAD などを区別できないため、通貨コードで出す */
  const formatter = new Intl.NumberFormat(locale, {
    style: 'currency',
    currency,
    currencyDisplay: 'code',
    trailingZeroDisplay: 'stripIfInteger',
  });
  const format = (value: Salary['min']) =>
    value === null || !Number.isFinite(Number(value)) ? null : formatter.format(Number(value));
  const min = format(salary.min);
  const max = format(salary.max);

  let amount: string;
  if (min && max) amount = min === max ? min : `${min} – ${max}`;
  else if (min) amount = t.pay_from.replace('{amount}', min);
  else if (max) amount = t.pay_to.replace('{amount}', max);
  else return null;
  return { amount, period: t[PERIODS[interval]] };
}
