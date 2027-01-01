import { createApp, defineAsyncComponent } from 'vue';
import axios from 'axios';
import { globalAsyncPost, formatLoadMeta, formatResponseHeaders, createLoadMeta } from './utils/globalAsyncPost';
import { recordDataSource, dataSourceDebugOn } from './utils/dataSourceDebug';
import Cookies from 'js-cookie';
import { flare } from "@flareapp/flare-client";
import { flareVue } from "@flareapp/flare-vue";

if (process.env.NODE_ENV === 'production') {
  flare.light();
}

// Create a fresh Vue app instance
const app = createApp({});

// Only the icons the site uses (resources/css/fontawesome/generate.py), not the full set's ~350 kB of fonts and CSS
import '../css/fontawesome/fontawesome.css'

// Every <details> on the site slides open and shut
import { animateDetails } from './utils/animateDetails';
import { translate } from './utils/translate';
import { formatDate } from './utils/formatGameDate';
animateDetails();

// What the layouts mount loads with the page. panel-box is also picked by name in :is, which the build can't see.
// Inside .vue files, unplugin-vue-components imports each tag's component (vite.config.js).
const eagerComponents = import.meta.glob([
    './components/Nav/NavSearchFlyout.vue',
    './components/SearchComponent.vue',
    './components/LanguagePicker.vue',
    './components/RemoveBattletagNav.vue',
    './components/MobileNavHack.vue',
    './components/OwnerSparks.vue',
    './components/BasilIcon.vue',
    './components/CustomButton.vue',
    './components/RoundImage.vue',
    './components/TranslationNotice.vue',
    './components/SiteNotice.vue',
    './components/FooterPopupDisclaimer.vue',
    './components/LoginPopup.vue',
    './components/Api/ApiLoginPopup.vue',
    './components/HelpChat.vue',
    './components/RedesignCredit.vue',
    './components/Ads/RichMediaAd.vue',
    './components/Ads/HorizontalBannerAd.vue',
    './components/Ads/DynamicBannerAd.vue',
    './components/PanelBox.vue',
    './components/LoadingComponent.vue',
    './components/ErrorCard.vue',
    './components/DataSourceDebugBanner.vue',
    './components/GlobalRefreshNotice.vue',
], { eager: true });
// The rest, which the page views mount, load as their own chunks
const lazyComponents = import.meta.glob('./components/**/*.vue');

// A chunk from before a deploy is gone: reload once for the new build.
// The error still reaches Flare through Vue's error handler; the delay lets that report send.
// Not again within a minute, so a chunk that's really broken can't loop.
function reloadForNewBuild() {
  if (Date.now() - Number(sessionStorage.getItem('chunkReload')) < 60000) {
    return;
  }
  sessionStorage.setItem('chunkReload', Date.now());
  setTimeout(() => window.location.reload(), 500);
}
window.addEventListener('vite:preloadError', reloadForNewBuild);

// Plain same-site links the browser follows itself: not ones a handler took over, new tabs, downloads, jumps
// within the page, or signing in and out
function followableLink(target) {
  const link = target?.closest?.('a[href]');
  if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) {
    return null;
  }
  const url = new URL(link.href, window.location.href);
  if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) {
    return null;
  }
  if (url.pathname === window.location.pathname && url.search === window.location.search) {
    return null;
  }
  // Any case: the Battle.net login is /redirect/authenticate/battlenet, and prefetching it starts a second sign-in.
  // /Design/{new|classic} saves the design choice, so prefetching it switched people to the classic design on a hover
  if (/\/(authenticate|logout|download|design)\b/i.test(url.pathname)) {
    return null;
  }
  return url;
}

// Following a link: if the next page takes more than a moment, a thin bar along the top creeps across (app.css)
let pageProgressTimer = null;
window.addEventListener('click', event => {
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || !followableLink(event.target)) {
    return;
  }
  clearTimeout(pageProgressTimer);
  pageProgressTimer = setTimeout(() => {
    const bar = document.createElement('div');
    bar.className = 'page-progress';
    document.body.appendChild(bar);
    requestAnimationFrame(() => requestAnimationFrame(() => bar.classList.add('page-progress-run')));
  }, 300);
});
// Back and Forward can bring the page back from the browser's cache, bar and all
window.addEventListener('pageshow', () => {
  clearTimeout(pageProgressTimer);
  document.querySelectorAll('.page-progress').forEach(bar => bar.remove());
});
// A page brought back by Back or Forward has the saved players it was first rendered with. If they've changed since
// (another player viewed), it loads again so the header shows the current ones; same key as nav.blade.php
function savedPlayersKey() {
  return [1, 2, 3].map(slot => {
    let account = null;
    try {
      account = JSON.parse(Cookies.get('alt_search_account' + slot) || 'null');
    } catch {
      // Unreadable: the server reads it as empty too
    }
    return account && typeof account === 'object'
      ? [String(account.battletag ?? '').toLowerCase(), String(account.blizz_id ?? ''), account.league ?? '', account.tournament ?? '', account.series ?? ''].join('|')
      : '';
  }).join(',');
}
window.addEventListener('pageshow', (event) => {
  const nav = document.getElementById('alt-account-nav');
  const fromHistory = event.persisted || performance.getEntriesByType('navigation')[0]?.type === 'back_forward';
  if (nav && fromHistory && nav.dataset.savedPlayers !== savedPlayersKey()) {
    window.location.reload();
  }
});

// The next page starts loading when a link is hovered for a moment or touched, so it is often there by the time
// the click lands. Each page at most once
const prefetched = new Set();
function prefetchLink(target) {
  const url = followableLink(target);
  if (!url || prefetched.has(url.href)) {
    return;
  }
  prefetched.add(url.href);
  const hint = document.createElement('link');
  hint.rel = 'prefetch';
  hint.href = url.href;
  document.head.appendChild(hint);
}
let prefetchTimer = null;
document.addEventListener('mouseover', event => {
  clearTimeout(prefetchTimer);
  const target = event.target;
  prefetchTimer = setTimeout(() => prefetchLink(target), 65);
}, { passive: true });
document.addEventListener('mouseout', () => clearTimeout(prefetchTimer), { passive: true });
document.addEventListener('touchstart', event => prefetchLink(event.target), { passive: true });

const componentName = path => path.split('/').pop().replace(/\.\w+$/, '');
Object.entries(eagerComponents).forEach(([path, definition]) => {
    app.component(componentName(path), definition.default);
});
Object.entries(lazyComponents).forEach(([path, loader]) => {
    if (eagerComponents[path]) {
        return;
    }
    // Nothing shows while a chunk loads: the page's own skeleton is the first thing in its place (the chunk is
    // preloaded with the page, PageChunkPreload), and the top progress bar covers a slow one
    app.component(componentName(path), defineAsyncComponent({
        loader,
        onError(error, retry, fail) {
            reloadForNewBuild();
            fail();
        },
    }));
});

// Set up axios on Vue's prototype
app.config.globalProperties.$axios = axios;
// Saves account settings; a guest has no account, so nothing is sent (their cookies still remember)
app.config.globalProperties.$saveSettings = (settings) => window.loggedIn
  ? axios.post('/api/v1/profile/save/settings', settings).catch(() => {})
  : Promise.resolve();
app.config.globalProperties.$globalAsyncPost = (url, data, options = {}) => globalAsyncPost(axios, url, data, options);
app.config.globalProperties.$formatLoadMeta = formatLoadMeta;
app.config.globalProperties.$formatResponseHeaders = formatResponseHeaders;
app.config.globalProperties.$createLoadMeta = createLoadMeta;
// What a page's failed load shows in its error-card: the HTTP status (500 for a timeout or a failed background job),
// for a query stopped as too large the server's reason, and what Try again runs. Null for a request the page cancelled itself.
app.config.globalProperties.$loadError = (error, retry) => {
  if (axios.isCancel(error)) {
    return null;
  }
  // No HTTP response: a script error, a dropped connection or a failed job. PHP never saw it, so Flare hears it here.
  if (!error?.response) {
    flare.report(error);
  }
  const status = error?.response?.status || 500;
  const reason = error?.response?.data?.error;
  let message = status === 422 && typeof reason === 'string' ? reason : null;
  // Develop, test and local show what actually failed
  if (!message && dataSourceDebugOn()) {
    message = error?.response ? `HTTP ${error.response.status}: ${error.config?.url || ''}` : String(error?.message || error);
  }
  return { status, message, retry };
};

// Teams, game length and download state for match rows. They depend on the viewer,
// so they're fetched apart from the cached page data and merged into the rows.
app.config.globalProperties.$loadMatchDetails = async function (games, blizzid, region) {
  if (!games || !games.length) {
    return;
  }
  try {
    const response = await axios.post('/api/v2/player/match/history/details', {
      blizz_id: blizzid,
      region: region,
      replayIDs: games.map(game => game.replayID),
    });
    games.forEach(game => Object.assign(game, response.data[game.replayID] || {}));
  } catch (error) {
    // the rows still show without teams
  }
};

// Bar colour for a win rate: red under 45%, yellow under 50%, teal from 50%. Another rate gives its own two.
app.config.globalProperties.$winRateColor = function (winRate, [low, middle] = [45, 50]) {
  const value = Number(winRate);
  if (value < low) {
    return 'red';
  }
  return value < middle ? 'yellow' : 'teal';
};

// A filter page's choices into its URL, so a reload or a shared link opens the same filters. Empty values are left
// out; lists are comma-separated (?game_type=qm,sl). The page reads them back with $urlList / $urlValue.
app.config.globalProperties.$setFilterUrl = function (params) {
  const query = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    const text = Array.isArray(value) ? value.join(',') : value;
    if (text !== null && text !== undefined && text !== '') {
      query.set(key, text);
    }
  });
  const search = query.toString();
  history.pushState(null, null, window.location.pathname + (search ? `?${search}` : ''));
};

// One query parameter as text, or null. Strings only: an empty query string arrives as [], whose .map is Array's own
app.config.globalProperties.$urlValue = function (urlparameters, name) {
  const value = urlparameters?.[name];
  return typeof value === 'string' && value !== '' ? value : null;
};

// A comma-separated query parameter as a list, keeping only values in the allowed list when one is given; null if none
app.config.globalProperties.$urlList = function (urlparameters, name, allowed = null) {
  const value = this.$urlValue(urlparameters, name);
  if (!value) {
    return null;
  }
  const list = value.split(',').map(item => item.trim()).filter(item => item && (!allowed || allowed.map(String).includes(item)));
  return list.length ? list : null;
};

// NGS names a team that quits "Team (Withdrawn S22)". Returns the real name and the season it withdrew in, if any.
app.config.globalProperties.$ngsTeam = function (teamName) {
  const match = String(teamName ?? '').match(/^(.*?)\s*\(Withdrawn S(\d+)\)\s*$/i);
  return match ? { name: match[1], withdrawnSeason: match[2] } : { name: teamName, withdrawnSeason: null };
};

app.config.globalProperties.$t = translate;
// A date in the viewer's own format and time zone; see utils/formatGameDate
app.config.globalProperties.$formatDate = formatDate;

// A hero or map name (or an object with .name) in the chosen language, from window.gameStrings; English when there's no translation.
app.config.globalProperties.$heroName = function (hero) {
  const name = typeof hero === 'object' && hero !== null ? hero.name : hero;
  return window.gameStrings?.heroes?.[name] ?? name;
};
app.config.globalProperties.$mapName = function (map) {
  const name = typeof map === 'object' && map !== null ? map.name : map;
  return window.gameStrings?.maps?.[name] ?? name;
};

// A talent or ability field in the chosen language (localized_* from the server), else the English one.
app.config.globalProperties.$gameText = function (row, field) {
  return row?.['localized_' + field] || row?.[field];
};
app.config.globalProperties.$talentName = function (talent) {
  return talent?.localized_name || talent?.title || talent?.talent_name || '';
};

// An esports player page's league, from its esport and esportfilters (HI's tournament, Other's series and icon).
// params go on every request and link, so HI keeps ?tournament=.
app.config.globalProperties.$esportLeague = function (esport, esportfilters) {
  const tournament = esportfilters?.tournament;
  const series = esportfilters?.series;
  const leagues = {
    NGS: { name: 'NGS', headingImage: '/images/NGS/ngs_large.png', loaderImage: '/images/NGS/no-image-clipped.png' },
    CCL: { name: 'CCL', headingImage: '/images/CCL/600-600-HHE_CCL_Logo_rectangle.png' },
    MastersClash: { name: 'Masters Clash', headingImage: '/images/MCL/no-image.png' },
    HeroesInternational: { name: tournament === 'nationscup' ? 'Nations Cup' : 'Heroes International', headingImage: '/images/HI/heroes_international.png' },
    Other: { name: series, headingImage: '/images/EsportOther/' + (esportfilters?.seriesimage || 'heroesprofilelogo.png') },
  };
  const league = leagues[esport];
  const root = esport === 'Other' ? `/Esports/Other/${encodeURIComponent(series)}` : `/Esports/${esport}`;
  const params = tournament ? { tournament } : {};
  const query = tournament ? `?tournament=${tournament}` : '';
  return {
    ...league,
    loaderImage: league.loaderImage ?? league.headingImage,
    root,
    headingImageUrl: root + query,
    api: esport === 'Other' ? `/api/v1/esports/other/${encodeURIComponent(series)}/player` : `/api/v1/esports/${esport.toLowerCase()}/player`,
    params,
    query,
  };
};

// The header's three recent players. An esports player is stored with its league ('NGS', 'CCL',
// 'MastersClash', 'HeroesInternational' + tournament, 'Other' + series) and no region,
// and is a separate entry from the same player's main-site one.
function rememberSearchAccount(data) {
  const existingAccounts = [
    JSON.parse(Cookies.get('alt_search_account1') || 'null'),
    JSON.parse(Cookies.get('alt_search_account2') || 'null'),
    JSON.parse(Cookies.get('alt_search_account3') || 'null'),
  ];

  const accountIndex = existingAccounts.findIndex((account) => {
    // As text: RememberViewedPlayer stores a number, links often pass a string. BattleTags in any case
    return account && String(account.battletag).toLowerCase() === String(data.battletag).toLowerCase() && String(account.blizz_id) === String(data.blizz_id)
      && (account.league || null) === (data.league || null)
      && (account.tournament || null) === (data.tournament || null)
      && (account.series || null) === (data.series || null);
  });

  if (accountIndex >= 0) {
    existingAccounts[accountIndex].battletag = data.battletag;
    existingAccounts[accountIndex].region = data.region;
    existingAccounts[accountIndex].date = data.date;
  } else {
    // Find the oldest account or use the first available slot
    const oldestAccountIndex = existingAccounts.findIndex((account) => {
      return !account;
    });

    if (oldestAccountIndex >= 0) {
      // Use the first available slot
      existingAccounts[oldestAccountIndex] = data;
    } else {
      // Find the oldest account and overwrite it
      const oldestAccount = existingAccounts.reduce((oldest, current) => {
        if (!oldest || new Date(current.date) < new Date(oldest.date)) {
          return current;
        }
        return oldest;
      }, null);

      if (oldestAccount) {
        Object.keys(oldestAccount).forEach((key) => delete oldestAccount[key]);
        Object.assign(oldestAccount, data);
      }
    }
  }
  existingAccounts.forEach((account, index) => {
    if (account) {
      Cookies.set('alt_search_account' + (index + 1), JSON.stringify(account), { sameSite: 'Strict', path: '/', expires: 90 });
    }
  });
}

app.config.globalProperties.$redirectToProfile = function (battletag, blizz_id, region, redirect = true) {
  if(battletag && blizz_id && region){
    rememberSearchAccount({
      battletag: battletag,
      blizz_id: blizz_id,
      region: region,
      date: new Date().toISOString(),
    });
  }
    if(redirect){
      window.location.href = '/Player/' + battletag + "/" + blizz_id + "/" + region;
    }
};

app.use(flareVue);
flare.beforeEvaluate = error => {
  if (
    // Still reports a chunk missing after a deploy
    (error.message.includes("Failed to fetch") && !error.message.includes("dynamically imported module")) ||
    error.message.includes("Label 'https' has already been declared") ||
    error.message.includes("NetworkError when attempting to fetch resource.") ||
    error.message.includes("The operation was aborted.") ||
    error.message.includes("The play() request was interrupted") ||
    error.message.includes("Unexpected end of input") ||
    error.message.includes("Load failed") ||
    error.message.includes("The request is not allowed by the user agent") ||
    error.message.includes("The media resource indicated by the src attribute or assigned media provider object was not suitable.") ||
    error.message.includes("Cannot redefine property: websredir") ||
    error.message.includes("Cannot redefine property: ethereum") ||
    error.message.includes("The fetching process for the media resource") ||
    error.message.includes("Failed to execute 'whenDefined'") ||
    error.message.includes("Node.removeChild: The node to be removed is not a child of this node") ||
    error.message.includes("Cannot read properties of undefined (reading 'push')") ||
    error.message.includes("Cannot redefine property: googletag") ||
    error.message.includes("Somehow the event source is null") ||
    error.message.includes("Failed to load because no supported source was found.") ||
    error.message.includes("Cannot read properties of undefined (reading 'nativeBack')") ||
    error.message.includes("null is not an object (evaluating 'e.source.postMessage')") ||
    error.message.includes('Permission denied to access property "then"')
  )
  { 
    return false; 
  } 
}; 


// The chosen language's interface text (lang/{locale}.json, read by $t) is its own chunk, cached like the rest of
// the build and preloaded by the layout, rather than written into every page. The app mounts once it's in; English
// has no file, and a failed load mounts in English.
const languageFiles = import.meta.glob('../../lang/*.json', { import: 'default' });
const loadLanguage = languageFiles[`../../lang/${document.documentElement.lang}.json`];
(loadLanguage ? loadLanguage().then(text => { window.translations = text; }, () => {}) : Promise.resolve())
  .then(() => app.mount('#app'));

// Back and Forward between the filter states a page put in the URL (history.pushState): reload, so the page loads the
// filters in that URL and their results. Only when the path or query changed, not for a #anchor. A page that restores
// its own state sets window.handlesHistory (Global Talents).
let historyUrl = location.pathname + location.search;
for (const method of ['pushState', 'replaceState']) {
  const original = history[method];
  history[method] = function (...args) {
    const result = original.apply(this, args);
    historyUrl = location.pathname + location.search;
    return result;
  };
}
window.addEventListener('popstate', () => {
  const url = location.pathname + location.search;
  if (url !== historyUrl && !window.handlesHistory) {
    location.reload();
  }
  historyUrl = url;
});

// Set up CSRF token for Axios
let token = document.head.querySelector('meta[name="csrf-token"]');
if (token) {
    axios.defaults.headers.common['X-CSRF-TOKEN'] = token.content;
} else {
    console.error('CSRF token not found: https://laravel.com/docs/csrf#csrf-x-csrf-token');
}

// A page left open past its session gets 419 on every POST. Fetch a fresh token and retry once.
let csrfRefresh = null;
axios.interceptors.response.use(null, async (error) => {
  const config = error.config;
  if (!error.response || error.response.status !== 419 || !config || config.__csrfRetried) {
    return Promise.reject(error);
  }
  config.__csrfRetried = true;

  try {
    // Concurrent 419s share one refresh
    csrfRefresh = csrfRefresh || axios.get('/Session/CsrfToken').finally(() => { csrfRefresh = null; });
    const freshToken = (await csrfRefresh).data.token;

    axios.defaults.headers.common['X-CSRF-TOKEN'] = freshToken;
    if (token) {
      token.content = freshToken;
    }
    config.headers['X-CSRF-TOKEN'] = freshToken;
  } catch (refreshError) {
    return Promise.reject(error);
  }

  return axios(config);
});

axios.interceptors.response.use((response) => {
  recordDataSource(response);
  return response;
});
