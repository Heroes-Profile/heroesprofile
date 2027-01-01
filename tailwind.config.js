/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    // Not resources/old: the old design builds from tailwind.old.config.js
    "./resources/views/**/*.blade.php",
    "./resources/js/**/*.js",
    "./resources/js/**/*.vue",
  ],
  theme: {
    colors: {
      'transparent' : 'transparent',
      'current' : 'currentColor',
      'gray-dark': '#303340', // was #333 (warm); now the select-box grey, same as surface-3
      'gray-light' : '#ddd',
      'gray-xlight' : '#eee',
      'gray-md' : '#cbcbcb',
      'gray-medium' : '#aaa',
      'blue' : '#213d7a',
      'lblue' : '#315bb6',
      'teal' : '#008b8b',
      'green' : '#22c55e',
      'purple' : '#a855f7',
      
      'lteal' : '#00c0c0',
      /*'yellow' : '#ffc93e',*/
      'lyellow' : '#ffd465',
      'gold' : '#ffd700', // Patreon
      /*'yellow' : '#118e6d',*/
      'yellow' : '#d98c40',

      'red' : '#b33616',
      'hred' : 'rgba(214, 142, 124, 0.5)',
      'lred' : '#e44a23',
      'black' : '#0F121D',
      'white' : '#ffffff',
      // Redesign surfaces, darkest to lightest, on the Figma's Background levels: page lvl 0, surface lvl 1 (the nav
      // and every card), surface-1 lvl 2 (what sits on a card: table rows, tiles, inner cards), surface-2 halfway to
      // lvl 3 (stripes and hovers on those), surface-3 lvl 3, surface-4 lvl 4
      'page' : '#141725',
      'surface' : '#23252f',
      'surface-1' : '#282b36',
      'surface-2' : '#2c2f3b',
      'surface-3' : '#303340',
      'surface-4' : '#393e4d',
      'field' : '#303340', // input backgrounds: the UI Kit's Text-input and Search (level 3)
      'header' : '#deffff',
      'subtext' : '#a1a9b5',
      'soft' : '#c9cdd6',
      'quest' : '#e4b800',
      'win' : '#8cd9b8',
      'loss' : '#e5461d', // the redesign's accent: a lost match's edge, deaths, MMR drops
      'lighten' : 'rgba(255, 255, 255, 0.1)',
      'darken' : 'rgba(0,0,0,.3)'
    },
     screens: {
      'sm': '640px',
      // => @media (min-width: 640px) { ... }

      'md': '1024px',
      // => @media (min-width: 1024px) { ... }

      'xl': '1280px',
      // => @media (min-width: 1280px) { ... }

      '2xl': '1500px',
      // => @media (min-width: 1500px) { ... } -- where the site starts scaling (app.css), so 1500 looks like 2133
    },
    fontFamily: {
      // --lang-font is the page language's own font (app.css), for the characters Roboto doesn't have
      'sans' : ['Roboto', 'Roboto Fallback', 'var(--lang-font)', 'sans-serif'],
      'logo' : ['Ruslan Display', 'sans-serif'],
      // Tailwind's own stack: setting fontFamily here (not under extend) had dropped it, so font-mono did nothing
      'mono' : ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', '"Liberation Mono"', '"Courier New"', 'monospace'],
    },
    // Tailwind's sizes a step up from its defaults (xs is Tailwind's sm, and so on up to lg), times a scale from app.css: 1 normally, larger for Korean and Chinese.
    // xs and sm (labels, captions) use --text-scale-small, which grows more, since small characters
    // are the hardest to read; the rest use --text-scale. Only text grows; widths, padding and gaps don't.
    fontSize: Object.fromEntries(Object.entries({
      // For the tiniest labels (badges, tags); no line height, so it keeps the one around it as text-[0.625rem] did
      '2xs': ['0.625rem'],
      'xs': ['0.875rem', '1.25rem'],
      'sm': ['1rem', '1.5rem'],
      'base': ['1.125rem', '1.75rem'],
      'lg': ['1.25rem', '1.75rem'],
      'xl': ['1.25rem', '1.75rem'],
      '2xl': ['1.5rem', '2rem'],
      '3xl': ['1.875rem', '2.25rem'],
      '4xl': ['2.25rem', '2.5rem'],
      '5xl': ['3rem', '1'],
      '6xl': ['3.75rem', '1'],
      '7xl': ['4.5rem', '1'],
      '8xl': ['6rem', '1'],
      '9xl': ['8rem', '1'],
    }).map(([name, [size, lineHeight]]) => {
      const scale = ['2xs', 'xs', 'sm'].includes(name) ? 'var(--text-scale-small)' : 'var(--text-scale)';
      // Small sizes don't shrink below these px as the site scales down (root under 16px); the dashboard's page pieces turn that
      // off (.page-piece in app.css)
      const floor = { '2xs': 10, xs: 14, sm: 16, base: 18, lg: 20, xl: 20 }[name];
      const px = (rem) => `${parseFloat(rem) * floor / parseFloat(size)}px`;
      const sized = (rem) => floor ? `max(calc(${rem} * ${scale}), calc(${px(rem)} * ${scale} * var(--text-floor, 1)))` : `calc(${rem} * ${scale})`;
      if (!lineHeight) return [name, sized(size)];
      return [name, [
        sized(size),
        { lineHeight: lineHeight === '1' ? '1' : sized(lineHeight) },
      ]];
    })),
    extend: {
      borderRadius: {
        DEFAULT: '.75rem',
        control: '1rem',
        // Level 1: the darker grey panel; level 2, anything inside it, is control
        panel: '1.75rem',
      },
    },
  },
  plugins: [],
}
