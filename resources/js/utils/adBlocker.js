import { ref } from 'vue';

// Remembered for a day across tabs, so ad slots don't reserve space on every new tab.
// "script" = the ad manager failed to load, "empty" = it loaded but a placement stayed empty.
const KEY = 'ad-blocker-detected';
const TTL = 24 * 60 * 60 * 1000;

function stored() {
  try {
    const value = JSON.parse(localStorage.getItem(KEY));
    return value && Date.now() - value.at < TTL ? value : null;
  } catch (e) {
    return null;
  }
}

export const adBlocker = ref(stored() !== null || window.adManagerState === 'blocked');

// The page's own ad-blocker notice shows from html.ad-blocked (layouts/app); a blocker found on this page shows it now
function showNotice() {
  document.documentElement.classList.add('ad-blocked');
}
if (adBlocker.value) {
  showNotice();
}

// A placement that should hold an ad by now but doesn't show one: empty, or filled and then hidden with display:none
// (element hiding, as AdBlock does), which leaves the slot's reserved space blank
export function placementBlocked(container) {
  const placement = container.querySelector('.vm-placement');
  if (!placement || !placement.hasChildNodes()) {
    return true;
  }
  const shown = element => element.getClientRects().length > 0;
  const children = [...placement.children];
  return !shown(placement) || (children.length > 0 && children.every(child => !shown(child)));
}

export function markAdBlocker(by) {
  adBlocker.value = true;
  showNotice();
  try {
    localStorage.setItem(KEY, JSON.stringify({ by, at: Date.now() }));
  } catch (e) {}
}

function onAdManagerState() {
  if (window.adManagerState === 'blocked') {
    markAdBlocker('script');
  } else if (window.adManagerState === 'loaded' && stored()?.by === 'script') {
    // Blocker turned off: ads come back from the next page on
    try {
      localStorage.removeItem(KEY);
    } catch (e) {}
  }
}

onAdManagerState();
window.addEventListener('ad-manager-state', onAdManagerState);
