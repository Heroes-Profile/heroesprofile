import parser from 'postcss-selector-parser';

// The dashboard's cards (.page-piece) keep the layout they have in a window 2560 x 1293, a 4K screen at 150%, whatever the
// window: a smaller one only zooms the board. So inside them every width and height in the site's CSS is that window's:
//   a breakpoint that window meets always applies, and one it doesn't never does
//   vw and vh are its own, and px (max(0.875rem, 14px)) grow with the rest
const WIDTH = 2560;
const HEIGHT = 1293;
const REM = 16.384;
const INSIDE = ':where(.page-piece, .page-piece *)';

const OWN_SIZE = /[\d.][dsl]?v[hw]\b/;
// 3px up; borders stay
const FIXED = /(?<![\d.])([3-9]|\d\d+)(\.\d+)?px\b/;
const rem = (px) => `${Number((px / REM).toFixed(4))}rem`;
const SIZE = /\(\s*(min|max)-(width|height)\s*:\s*([\d.]+)(px|rem|em)\s*\)/g;

// 'all' (always), 'none' (never), what's left of it (print, hover...), or null for one with no size in it
function pieceMedia(params) {
  if (!params.match(SIZE)) {
    return null;
  }
  const left = params.split(',').map((query) => {
    const not = /^\s*not\s+all\s+and\s+/.test(query);
    let meets = true;
    const rest = query.replace(SIZE, (all, side, axis, number, unit) => {
      const size = Number(number) * (unit === 'px' ? 1 : 16);
      const own = axis === 'width' ? WIDTH : HEIGHT;
      meets = meets && (side === 'min' ? own >= size : own <= size);
      return '';
    }).replace(/^\s*not\s+all\b/, '').split(/\band\b/).map((part) => part.trim()).filter((part) => part && !['screen', 'all'].includes(part)).join(' and ');
    return (not ? !meets : meets) ? rest || 'all' : null;
  }).filter(Boolean);
  if (!left.length) {
    return 'none';
  }
  return left.includes('all') ? 'all' : left.join(', ');
}

// Adds to what a selector picks; :where weighs nothing, so the order of the CSS still decides
function narrowed(selector, extra) {
  return parser((root) => {
    root.each((item) => {
      const last = item.nodes.findLastIndex((node) => node.type === 'combinator') + 1;
      const compound = item.nodes.slice(last);
      if (compound.some((node) => (node.type === 'tag' && ['html', 'body'].includes(node.value)) || node.value === ':root')) {
        item.remove();
        return;
      }
      const part = compound.find((node) => parser.isPseudoElement(node));
      const added = parser.pseudo({ value: extra });
      if (part) {
        item.insertBefore(part, added);
      } else {
        item.append(added);
      }
    });
  }).processSync(selector);
}

const inKeyframes = (rule) => rule.parent?.type === 'atrule' && rule.parent.name.endsWith('keyframes');

export default function pagePieceMedia() {
  return {
    postcssPlugin: 'page-piece-media',
    OnceExit(root, { result }) {
      if (/[\\/](resources[\\/]old|node_modules)[\\/]/.test(result.opts.from || '')) {
        return;
      }
      root.walkRules((rule) => {
        if (inKeyframes(rule)) {
          return;
        }
        const sized = rule.nodes.filter((node) => node.type === 'decl' && (OWN_SIZE.test(node.value) || (FIXED.test(node.value) && !/--text-floor|url\(/.test(node.value))));
        const selector = sized.length && narrowed(rule.selector, INSIDE);
        if (selector) {
          const copy = rule.clone({ selector, nodes: [] });
          sized.forEach((node) => copy.append(node.clone({
            value: node.value
              .replace(/([\d.]+)[dsl]?v([hw])\b/g, (all, number, axis) => rem((Number(number) * (axis === 'w' ? WIDTH : HEIGHT)) / 100))
              .replace(/([\d.]+)px\b/g, (all, number) => (Number(number) < 3 ? all : rem(Number(number)))),
          })));
          rule.after(copy);
        }
      });
      root.walkAtRules('media', (media) => {
        const params = pieceMedia(media.params);
        if (!params) {
          return;
        }
        if (params !== 'none') {
          const copy = media.clone({ params });
          copy.walkRules((rule) => {
            const selector = !inKeyframes(rule) && !rule.selector.includes(INSIDE) && narrowed(rule.selector, INSIDE);
            if (selector) {
              rule.selector = selector;
            } else if (!inKeyframes(rule) && !rule.selector.includes(INSIDE)) {
              rule.remove();
            }
          });
          media.after(params === 'all' ? copy.nodes : copy);
          return;
        }
        media.walkRules((rule) => {
          if (!inKeyframes(rule)) {
            const own = narrowed(rule.selector, `:not(${INSIDE})`);
            // html and body can't be in a card
            if (own) {
              rule.selector = own;
            }
          }
        });
      });
    },
  };
}
pagePieceMedia.postcss = true;
