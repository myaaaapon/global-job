/**
 * 色と寸法は src/styles/tokens.css のトークンに寄せる。
 * px は境界線とフォーカス枠だけに許す。色の指定はトークン定義のファイルだけに許す。
 */
const config = {
  extends: ['stylelint-config-standard'],
  rules: {
    'unit-disallowed-list': [
      ['px', 'pt', 'pc', 'cm', 'mm', 'in', 'q'],
      {
        /** 角丸（border-radius）や border-spacing は対象にせず、線の指定だけを許す */
        ignoreProperties: {
          px: [
            '/^border(-(top|right|bottom|left|block|inline)(-(start|end))?)?(-width)?$/',
            '/^outline(-width|-offset)?$/',
          ],
        },
      },
    ],
    /** composes は CSS Modules の機能 */
    'property-no-unknown': [true, { ignoreProperties: ['composes'] }],
    'value-keyword-case': ['lower', { ignoreProperties: ['composes'] }],
    'color-no-hex': true,
    'color-named': 'never',
    'function-disallowed-list': [
      'rgb',
      'rgba',
      'hsl',
      'hsla',
      'hwb',
      'lab',
      'lch',
      'oklab',
      'oklch',
      'color',
      'color-mix',
      'contrast-color',
      'light-dark',
      'device-cmyk',
    ],
    /** システムカラー。grid-area: field などを落とさないよう、色を書けるプロパティだけを見る */
    'declaration-property-value-disallowed-list': {
      '/^(--.+|color|.+-color|fill|stroke|background|border(-(top|right|bottom|left|block|inline)(-(start|end))?)?|outline|column-rule|box-shadow|text-shadow|text-decoration|text-emphasis)$/':
        [
          '/(?<![-\\w])(accentcolor|accentcolortext|activetext|buttonborder|buttonface|buttontext|canvas|canvastext|field|fieldtext|graytext|highlight|highlighttext|linktext|mark|marktext|selecteditem|selecteditemtext|visitedtext)(?![-\\w])/i',
        ],
    },
    /** CSS Modules のクラス名は TypeScript から参照するので camelCase にする */
    'selector-class-pattern': '^[a-z][a-zA-Z0-9]*$',
    /** 打ち消し合う順序は持たせていないため、詳細度の並び順は問わない */
    'no-descending-specificity': null,
  },
  overrides: [
    {
      files: ['src/styles/tokens.css'],
      /** 値は確定したモックの表記のまま置く */
      rules: { 'color-no-hex': null, 'color-hex-length': null, 'function-disallowed-list': null },
    },
  ],
};

export default config;
