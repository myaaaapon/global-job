/**
 * フッターの写真の出典と、お知らせ。お知らせの API はまだないためモックのみ。
 * 写真は Unsplash の無料ライセンス。
 */

import type { Localized } from '@/lib/i18n/messages';

export const CREDITS: [name: string, url: string][] = [
  ['Christin Hume', 'https://unsplash.com/photos/person-sitting-front-of-laptop-mfB1B1s4sMc'],
  [
    'Luca Bravo',
    'https://unsplash.com/photos/panoramic-photography-of-brooklyn-bridge-_QdFx92MO2U',
  ],
  ['Claudio Schwarz', 'https://unsplash.com/photos/fernsehturmbberlin-pN684G33h_M'],
  [
    'Marcin Skalij',
    'https://unsplash.com/photos/gray-buildings-near-body-of-water-in-aerial-photo-AhmLdXl_azU',
  ],
  [
    'Benjamin Davies',
    'https://unsplash.com/photos/aerial-photography-of-london-skyline-during-daytime-Oja2ty_9ZLM',
  ],
  [
    'Caleb',
    'https://unsplash.com/photos/sydney-opera-house-near-body-of-water-during-daytime-JmuyB_LibRo',
  ],
  [
    'Nguyen Dang Hoang Nhu',
    'https://unsplash.com/photos/brown-concrete-building-near-river-during-daytime-6tcJQYz--jU',
  ],
  [
    'zablanca_clicks',
    'https://unsplash.com/photos/a-large-building-with-a-lot-of-people-around-it-ZB9Mad3xL8Q',
  ],
  ['nrd', 'https://unsplash.com/photos/an-empty-office-with-a-long-table-and-chairs-DeDWCcLUHSs'],
  [
    'Cherrydeck',
    'https://unsplash.com/photos/people-sitting-on-chair-in-front-of-laptop-computers-rMILC1PIwM0',
  ],
  [
    'Chris Montgomery',
    'https://unsplash.com/photos/macbook-pro-displaying-group-of-people-smgTvepind4',
  ],
  ['CHUTTERSNAP', 'https://unsplash.com/photos/gate-closing-signage-mytSmcgVHRE'],
  ['Cullen Cedric', 'https://unsplash.com/photos/text-GHXNJWmNAeI'],
  ['Ilya Pavlov', 'https://unsplash.com/photos/monitor-showing-java-programming-OqtafYT5kTw'],
];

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
