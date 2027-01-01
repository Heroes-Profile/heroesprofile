// Reading a dashboard board as drawn, against what the site answered. Used by dashboard.spec.js

// The seeded player the board opens on, and others from their games for its empty Player Pickers
const player = (battletag, blizz_id) => ({ battletag, blizz_id, region: 1 });
export const OWN = player('Zemill', 67280);
const OTHERS = [player('Synchro', 6317051), player('Sumthnclever', 99841), player('RedCoyote', 9486544), player('Lathari', 1085788)];
// The seeders' NGS is an older season than the boards open on
const NGS = { esport: 'NGS', team: 'ParsleySnagRosemary&Line', season: 9, division: 'A East' };

/**
 * Opens example boards as someone logged in gets them: on their own account, here with a friend in each other Player
 * Picker so nothing waits for one. Done as the page comes in, before the dashboard reads it. boardOf gives its props
 */
export async function openAsOwner(page) {
    await page.addInitScript(({ own, others, ngs }) => {
        const prop = name => document.querySelector('dashboard-page')?.getAttributeNode(`:${name}`);
        const fill = () => {
            if (window.testBoard || !prop('page-defaults')) return;
            let filled = false;
            const cards = JSON.parse(prop('cards').value).map(card => {
                if (/esport=NGS&team=/.test(card.content?.query || '')) {
                    return { ...card, content: { ...card.content, query: new URLSearchParams({ ...ngs, ...(/&mine=/.test(card.content.query) ? { mine: 'Team Happy Cloud' } : {}) }).toString() } };
                }
                if (!card.content || !('player' in card.content) || card.content.player || card.content.page) return card;
                const picked = filled ? others.shift() || own : own;
                filled = true;
                return { ...card, content: { ...card.content, player: picked } };
            });
            window.testBoard = { cards, arrows: JSON.parse(prop('arrows').value), spots: JSON.parse(prop('board').value).spots, instructions: JSON.parse(prop('board').value).instructions };
            prop('cards').value = JSON.stringify(cards);
            prop('own-player').value = JSON.stringify(own);
        };
        new MutationObserver(fill).observe(document, { childList: true, subtree: true });
    }, { own: OWN, others: OTHERS, ngs: NGS });
}
export const boardOf = page => page.evaluate(() => window.testBoard);

/** Keeps what the site answered: every number and text in it, to look the shown ones up in */
export function watchAnswers(page) {
    const answers = [];
    page.on('response', async response => {
        const url = new URL(response.url());
        if (!url.pathname.startsWith('/api/')) return;
        const entry = { path: url.pathname, status: response.status(), sent: response.request().postData() || url.search };
        try { entry.data = await response.json(); } catch { entry.data = null; }
        answers.push(entry);
    });
    return answers;
}

/**
 * Waits until every card in view has stopped loading. One that needs a login keeps its grey sample. A card with
 * nothing in it may still be fetching its component: it gets 15 seconds
 */
export async function settled(page, timeout = 90 * 1000) {
    let was = '';
    let same = 0;
    const fetching = Date.now() + 15 * 1000;
    for (const end = Date.now() + timeout; Date.now() < end && same < 5;) {
        const now = await page.evaluate(blankWaits => {
            const cards = [...document.querySelectorAll('.vue-flow__node')];
            const blank = piece => blankWaits && piece?.offsetParent && !piece.innerText.trim() && !piece.querySelector('img, canvas, svg');
            return `${cards.filter(card => blank(card.querySelector('.page-piece')) || card.querySelector('.page-piece')?.offsetParent && !/Log in with Battle\.net/.test(card.textContent) && card.querySelector('[class*=skeleton], .logo-spin, .animate-spin, [aria-busy=true]')).length} ${cards.reduce((sum, card) => sum + card.textContent.length, 0)}`;
        }, Date.now() < fetching);
        // "0 0" is a board that hasn't been drawn yet
        same = now === was && /^0 [1-9]/.test(now) ? same + 1 : 0;
        was = now;
        await page.waitForTimeout(400);
    }
    return same >= 5;
}

/** Each card on the board as shown: { id, drawn, text, pictures, broken } */
export const readCards = page => page.evaluate(() => [...document.querySelectorAll('.vue-flow__node')].map(node => {
    const piece = node.querySelector('.page-piece');
    const pictures = piece ? [...piece.querySelectorAll('img')] : [];
    return {
        id: Number(node.dataset.id.replace('card-', '')),
        drawn: !!piece?.offsetParent,
        text: (piece?.innerText || '').replace(/\s+/g, ' ').trim(),
        pictures: pictures.length,
        charts: piece ? piece.querySelectorAll('canvas, svg').length : 0,
        broken: pictures.filter(img => img.complete && !img.naturalWidth && img.offsetParent).map(img => img.getAttribute('src')),
    };
}));

const EMPTY = /Nothing here (fits|has at least)|No data/;

/** What's wrong with a card as shown, or null */
export function cardProblem(card, shown, arrows) {
    const said = card.text.match(/This card could not load\.?|Private profile|Card unavailable|Something went wrong[^.]*|\bNaN\b|\bundefined\b|\[object Object\]|Invalid date/i);
    if (said) return `says "${said[0]}"`;
    if (card.broken.length) return `has a broken picture: ${card.broken[0]}`;
    // It may wait only for a card that has nothing to pass, or waits itself. Talent Paths has a build once one is picked
    const waits = card.text.match(/Waiting for .+? from a linked card/);
    const feeders = arrows.filter(arrow => arrow.pass && arrow.target.card_id === card.id).map(arrow => shown.find(({ id }) => id === arrow.source.card_id));
    if (waits && !feeders.some(feeder => feeder && (EMPTY.test(feeder.text) || /^Global Talent Paths/.test(feeder.text) || /Waiting for .+? from a linked card/.test(feeder.text)))) {
        return `says "${waits[0]}", though those have something to pass`;
    }
    return null;
}

/** Every number in the site's answers, as shares are shown: to two decimals */
export function answeredShares(answers) {
    const found = new Set();
    const walk = value => {
        if (Array.isArray(value)) value.forEach(walk);
        else if (value && typeof value === 'object') Object.values(value).forEach(walk);
        else if (value !== null && value !== '' && typeof value !== 'boolean' && Number.isFinite(Number(value))) {
            // Either way a half rounds
            for (const nudge of [-1e-9, 1e-9]) {
                found.add(Math.abs(Number(value) + nudge).toFixed(2));
                // The other side's share: an enemy's win rate against yours
                found.add(Math.abs(100 - Number(value) + nudge).toFixed(2));
            }
        }
    };
    answers.forEach(({ data }) => walk(data));
    return found;
}

/** The shares a card shows (12.34%) that the site never sent. Bars pad theirs to 05.00%. Not the ± ones, worked out on the page */
export function unansweredShares(card, answered) {
    return [...card.text.matchAll(/(?<![±\d.,])(\d+(?:,\d{3})*\.\d\d)\s?%/g)].map(([, number]) => number.replace(/,/g, '').replace(/^0+(?=\d)/, '')).filter(number => !answered.has(number));
}
