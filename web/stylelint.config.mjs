/**
 * 色と寸法は src/styles/tokens.css のトークンに寄せる。
 * px は境界線とフォーカス枠だけに許す。色の指定はトークン定義のファイルだけに許す。
 */
const config = {
  extends: ['stylelint-config-standard'],
  rules: {
    'unit-disallowed-list': [['px'], { ignoreProperties: { px: ['/^border/', '/^outline/'] } }],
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
    ],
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
