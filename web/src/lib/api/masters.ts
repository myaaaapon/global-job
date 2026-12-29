/**
 * マスタを返す API がないため、api/app/Enums/ の Category.php、ContractType.php、RemoteType.php から
 * 値と日本語の名前を写した対応表。Enum を変えたらここも合わせる。英語の名前は画面側で付けた。
 */

import type { Locale, Localized } from '@/lib/i18n/messages';

export type Master = { id: number; name: Localized };

export const CATEGORIES: readonly Master[] = [
  { id: 1, name: { ja: 'フロントエンドエンジニア', en: 'Frontend engineer' } },
  { id: 2, name: { ja: 'バックエンドエンジニア', en: 'Backend engineer' } },
  { id: 3, name: { ja: 'フルスタックエンジニア', en: 'Full-stack engineer' } },
  { id: 4, name: { ja: 'モバイルアプリエンジニア', en: 'Mobile engineer' } },
  { id: 5, name: { ja: 'データベースエンジニア', en: 'Database engineer' } },
  { id: 6, name: { ja: 'クラウドエンジニア', en: 'Cloud engineer' } },
  { id: 7, name: { ja: 'セキュリティエンジニア', en: 'Security engineer' } },
  { id: 8, name: { ja: 'DevOpsエンジニア', en: 'DevOps engineer' } },
  { id: 9, name: { ja: 'AI・機械学習エンジニア', en: 'ML engineer' } },
  { id: 10, name: { ja: 'その他', en: 'Other' } },
];

export const CONTRACT_TYPES: readonly Master[] = [
  { id: 1, name: { ja: '業務委託', en: 'Contractor' } },
  { id: 2, name: { ja: '正社員', en: 'Full-time' } },
  { id: 3, name: { ja: '契約社員', en: 'Fixed-term' } },
  { id: 4, name: { ja: 'パート・アルバイト', en: 'Part-time' } },
  { id: 5, name: { ja: 'インターン', en: 'Internship' } },
  { id: 6, name: { ja: 'フリーランス', en: 'Freelance' } },
  { id: 7, name: { ja: 'その他', en: 'Other' } },
];

export const REMOTE_TYPES: readonly Master[] = [
  { id: 1, name: { ja: 'フルリモート', en: 'Fully remote' } },
  { id: 2, name: { ja: '週3回出社', en: '3 days a week on-site' } },
  { id: 3, name: { ja: '週2回出社', en: '2 days a week on-site' } },
  { id: 4, name: { ja: '月1回出社', en: 'Monthly on-site' } },
  { id: 5, name: { ja: '不定期出社', en: 'Occasionally on-site' } },
  { id: 6, name: { ja: 'その他', en: 'Other' } },
];

/** 対応表にない値は、API が返した名前を出す */
export const masterName = (
  masters: readonly Master[],
  value: { id: number; name: string },
  locale: Locale,
) => masters.find((master) => master.id === value.id)?.name[locale] ?? value.name;
