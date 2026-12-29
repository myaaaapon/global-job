/**
 * お知らせ。API がまだないため、ここに仮の値を置いている。
 */

import type { Localized } from '@/lib/i18n/messages';

export const NEWS: { d: string; img: string; t: Localized }[] = [
  {
    d: '2026.12.24',
    img: '/img/news-1.jpg',
    t: { ja: '掲載求人が1,200件を超えました', en: 'Listings pass 1,200' },
  },
  {
    d: '2026.12.18',
    img: '/img/news-2.jpg',
    t: { ja: '複数スキルでの絞り込みに対応しました', en: 'Filter by more than one skill' },
  },
  {
    d: '2026.12.10',
    img: '/img/news-3.jpg',
    t: { ja: '時差のある拠点と働くときの進め方', en: 'Working across time zones' },
  },
  {
    d: '2026.12.02',
    img: '/img/news-4.jpg',
    t: { ja: '海外企業と業務委託で契約するときの流れ', en: 'Contracting with a company abroad' },
  },
  {
    d: '2026.11.21',
    img: '/img/news-5.jpg',
    t: { ja: '報酬の表示を円換算に統一しました', en: 'All pay now shown in yen' },
  },
  {
    d: '2026.11.12',
    img: '/img/news-6.jpg',
    t: { ja: 'スキル登録のすすめ', en: 'Why to register your skills' },
  },
];
