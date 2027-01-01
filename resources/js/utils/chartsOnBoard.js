import { DomPlatform } from 'chart.js';
import { boardFit } from './layoutWidth';

// Chart.js sizes a chart by its box on the screen, which on the dashboard is smaller zoomed out: there it takes the box's
// own size, so a chart fills its card whatever the zoom was when it was drawn. It's drawn as in a window 2560 wide and the
// canvas scaled to fit, so its text and lines are the same part of the card in any window
const { getMaximumSize } = DomPlatform.prototype;
DomPlatform.prototype.getMaximumSize = function (canvas, width, height, aspectRatio) {
  const box = canvas.closest('.vue-flow__node') && canvas.parentElement;
  if (!box) {
    return getMaximumSize.call(this, canvas, width, height, aspectRatio);
  }
  const style = getComputedStyle(box);
  const inner = (size, ...paddings) => size - paddings.reduce((sum, padding) => sum + (parseFloat(padding) || 0), 0);
  const fit = boardFit();
  // Its box is as tall as it makes it: the height before it's drawn would keep a wide one from filling its card
  const tallest = aspectRatio ? Infinity : inner(box.clientHeight, style.paddingTop, style.paddingBottom);
  canvas.style.zoom = fit === 1 ? '' : 1 / fit;
  return getMaximumSize.call(this, canvas, inner(box.clientWidth, style.paddingLeft, style.paddingRight) * fit, tallest * fit, aspectRatio);
};
