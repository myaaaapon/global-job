/**
 * 画面が実際に配っている写真の情報。出典表示はライセンスの要求で、外すと使えなくなる。
 * 写真は Unsplash の無料ライセンスで、画像は public/img に置いている。
 */

export const CREDITS: [name: string, url: string][] = [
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

/** ISO 3166-1 alpha-2 ごとの写真。ない国は写真を出さない */
const COUNTRY_PHOTOS: Record<string, string> = {
  US: '/img/country-2.jpg',
  CA: '/img/country-3.jpg',
  GB: '/img/country-4.jpg',
  DE: '/img/country-5.jpg',
  FR: '/img/country-6.jpg',
  AU: '/img/country-8.jpg',
  IN: '/img/country-10.jpg',
};

export const countryPhoto = (code: string) => COUNTRY_PHOTOS[code];
