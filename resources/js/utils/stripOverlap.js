// The site notice and classic banner float centred over the strip under the nav (nav.blade.php). Calls back with true
// when the box, centred there, would reach the strip's own buttons (saved players, the search), so it can drop to a
// row of its own instead. Measured from the box's width and the strip's centre, so it reads the same in either place.
// Returns a function that stops watching.
export function watchStripOverlap(component, boxRef, onChange) {
  const strip = component.$el?.parentElement;
  if (!strip || !window.ResizeObserver) {
    return () => {};
  }
  const check = () => {
    const box = component.$refs[boxRef];
    if (!box || !box.offsetWidth) {
      return;
    }
    const stripRect = strip.getBoundingClientRect();
    const right = stripRect.left + stripRect.width / 2 + box.offsetWidth / 2;
    let buttonsLeft = Infinity;
    for (const child of strip.children) {
      if (child === component.$el || !child.offsetWidth) {
        continue;
      }
      buttonsLeft = Math.min(buttonsLeft, child.getBoundingClientRect().left);
    }
    // 1rem of room kept between them
    const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
    onChange(right + rem > buttonsLeft);
  };
  const observer = new ResizeObserver(check);
  observer.observe(strip);
  check();
  return () => observer.disconnect();
}
