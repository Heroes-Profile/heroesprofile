import { test, expect } from '@playwright/test';
import { preparePage, watchPage } from './helpers.js';
import { answeredShares, boardOf, cardProblem, openAsOwner, readCards, settled, unansweredShares, watchAnswers } from './dashboard.js';

/*
 * Every example board, each page of it: all its cards load, show something, and the win rates they show are ones
 * the site answered with. BOARDS=<regex> limits the run to matching boards.
 */
const BOARDS = [
    'manual', 'workflow', 'link-cards', 'bad-map-analysis', 'hero-on-map', 'patch-changes', 'build-lab', 'rank-gap', 'fair-matchmaking', 'worth-learning', 'mmr-rank-overview',
    'scout-team', 'tonight', 'player-hero-loss-review', 'hero-skill-review', 'ngs-scouting', 'rivals', 'duo',
].flatMap(board => (['manual', 'workflow', 'link-cards'].includes(board) ? [board] : [board, `${board}-manual`]))
    .filter(board => !process.env.BOARDS || new RegExp(process.env.BOARDS).test(board));

// The two with the whole site on them have about fifty pages: in parts, so they run side by side
const PARTS = 6;
const runs = BOARDS.flatMap(board => (['manual', 'workflow'].includes(board) ? Array.from({ length: PARTS }, (_, part) => ({ board, part })) : [{ board, part: null }]));

// Analytics is for its owner, logged in; the crawl is a guest
const NEEDS_LOGIN = /analytics/;

// The seeded leaderboard stops at season 26, and the board opens on the current one
const NOT_SEEDED = /leaderboard/;

// These add up their own shares from the wins and losses sent, over parties, patches or builds
const ADDS_UP = /party|hero_overview|builder_paths/;

for (const { board, part } of runs) {
    test(`dashboard: ${board}${part === null ? '' : `, part ${part + 1} of ${PARTS}`}`, async ({ page }) => {
        await page.setViewportSize({ width: 2560, height: 2400 });
        await preparePage(page);
        const { problems } = watchPage(page);
        const answers = watchAnswers(page);
        await openAsOwner(page);

        const first = await page.goto(`/Dashboard/Examples?board=${board}`);
        expect(first.status(), 'the page itself').toBe(200);
        const opened = await boardOf(page);
        const cards = Object.fromEntries(opened.cards.map(card => [card.id, card]));
        const spots = opened.spots.filter((spot, index) => !NEEDS_LOGIN.test(spot.id) && (part === null || index % PARTS === part));
        const seen = new Set();

        for (const spot of spots) {
            await page.goto(`/Dashboard/Examples?board=${board}&spot=${encodeURIComponent(spot.id)}`);
            if (!(await settled(page))) problems.push(`${spot.name}: still loading`);
            const shown = await readCards(page);
            const answered = answeredShares(answers);
            for (const card of shown.filter(({ drawn, id }) => drawn && !NEEDS_LOGIN.test(cards[id].card_type))) {
                const name = `${spot.name}, ${cards[card.id].card_type} (card ${card.id})`;
                seen.add(card.id);
                // A page's top shows nothing until its player is picked
                if (!cards[card.id].content && !NOT_SEEDED.test(cards[card.id].card_type) && !card.text && !card.pictures && !card.charts) problems.push(`${name} is blank`);
                const problem = cardProblem(card, shown, opened.arrows);
                if (problem) problems.push(`${name} ${problem}`);
                const made = ADDS_UP.test(cards[card.id].card_type) ? [] : unansweredShares(card, answered);
                if (made.length) problems.push(`${name} shows ${made.slice(0, 5).join('%, ')}%, which the site never sent`);
            }
        }

        expect(seen.size, 'cards shown').toBeGreaterThan(0);
        expect(answers.length, 'answers from the site').toBeGreaterThan(0);
        expect([...new Set(problems)]).toEqual([]);
    });
}

// Its instructions: panels against what they're about and over nothing, whose steps' links bring their cards into view, and
// a hero picked in a step is picked on the board
for (const board of BOARDS.filter(board => !['manual', 'workflow'].includes(board))) {
    test(`dashboard instructions: ${board}`, async ({ page }) => {
        await page.setViewportSize({ width: 2560, height: 1300 });
        await preparePage(page);
        const { problems } = watchPage(page);
        await openAsOwner(page);
        await page.goto(`/Dashboard/Examples?board=${board}`);
        // The first visit's cookie notice is over the bottom of the board until it's closed
        await page.addStyleTag({ content: '.fixed.bottom-4.inset-x-4 { display: none }' });
        const panels = page.locator('.dashboard-instruction');
        await expect(panels.first()).toBeVisible();
        const { cards, instructions } = await boardOf(page);
        expect(await panels.count(), 'panels').toBe(instructions.length);
        await expect(page.locator('.vue-flow__node').first()).toBeAttached();
        await page.waitForTimeout(500);

        const placed = () => page.evaluate(list => {
            const zoom = new DOMMatrix(getComputedStyle(document.querySelector('.vue-flow__transformationpane')).transform).a;
            const boxOf = element => element.getBoundingClientRect();
            const drawn = [...document.querySelectorAll('.dashboard-instruction')].map(boxOf);
            const nodes = [...document.querySelectorAll('.vue-flow__node')].filter(node => !node.querySelector('.dashboard-spacer-off')).map(boxOf);
            const over = (a, b) => a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1;
            return drawn.flatMap((box, at) => {
                const about = list[at].cards.map(id => boxOf(document.querySelector(`.vue-flow__node[data-id="card-${id}"]`)));
                const holds = area => about.every(rect => area.left <= rect.left + 1 && area.right >= rect.right - 1 && area.top <= rect.top + 1 && area.bottom >= rect.bottom - 1);
                const outer = [...document.querySelectorAll('.dashboard-background, .dashboard-group')].map(boxOf).filter(holds).sort((a, b) => b.width * b.height - a.width * a.height);
                const beside = outer.length ? [outer[0]] : about;
                const [left, right] = [Math.min(...beside.map(rect => rect.left)), Math.max(...beside.map(rect => rect.right))];
                const away = Math.round(Math.max(left - box.right, box.left - right) / zoom);
                return [
                    ...(away > 40 ? [`panel ${at + 1} is ${away} away`] : []),
                    ...([...nodes, ...drawn.filter((other, index) => index !== at)].some(rect => over(box, rect)) ? [`panel ${at + 1} covers something`] : []),
                ];
            });
        }, instructions);
        await expect.poll(placed, { message: 'panels' }).toEqual([]);

        for (const [at, panel] of instructions.entries()) {
            for (const [index, step] of panel.steps.entries()) {
                const link = panels.nth(at).locator('li').nth(index).getByRole('button', { name: 'Show on the board' });
                await link.evaluate(button => button.click());
                const missing = () => page.evaluate(ids => {
                    const canvas = document.querySelector('.dashboard-canvas').getBoundingClientRect();
                    return ids.filter(id => {
                        const box = document.querySelector(`.vue-flow__node[data-id="card-${id}"]`)?.getBoundingClientRect();
                        return !box || box.left < canvas.left || box.right > canvas.right || box.top < canvas.top || box.top > canvas.bottom;
                    });
                }, step.cards);
                // Cards that load on the way there can grow and push these down: clicked again, as anyone would
                await expect.poll(async () => {
                    const out = await missing();
                    if (out.length) {
                        await page.waitForTimeout(1500);
                        if ((await missing()).length) await link.evaluate(button => button.click());
                    }
                    return out;
                }, { message: `panel ${at + 1}, step ${index + 1} in view` }).toEqual([]);
            }
        }

        const typeOf = id => cards.find(card => card.id === id).card_type;
        const at = instructions.findIndex(panel => panel.steps.some(step => typeOf(step.cards[0]) === 'block_hero'));
        if (at >= 0) {
            const index = instructions[at].steps.findIndex(step => typeOf(step.cards[0]) === 'block_hero');
            const step = panels.nth(at).locator('li').nth(index);
            await step.getByRole('button', { name: 'Show on the board' }).evaluate(link => link.click());
            await page.waitForTimeout(500);
            await step.locator('#filter-label > div').first().click();
            // Not by mouse: a panel low on the screen has its list under the board's own bar
            await page.locator('.expandable-dropdown label:visible, .expandable-dropdown li:visible').filter({ hasText: 'Jaina' }).first().evaluate(item => item.click());
            await expect(page.locator(`.vue-flow__node[data-id="card-${instructions[at].steps[index].cards[0]}"]`)).toContainText('Jaina');
        }
        // Three boards at once can reach the recipes' limit per minute, which says nothing about the steps
        expect(problems.filter(problem => !/^HTTP 429/.test(problem) && !/status of 429/.test(problem))).toEqual([]);
    });
}

// Its spacers: every row starts as far under the one above as its spacer is tall, however long the lists came out
for (const board of ['ngs-scouting', 'ngs-scouting-manual', 'patch-changes-manual', 'build-lab-manual', 'scout-team-manual', 'rivals-manual', 'hero-skill-review-manual', 'duo', 'build-lab', 'hero-skill-review', 'fair-matchmaking', 'scout-team', 'patch-changes', 'bad-map-analysis']) {
    test(`dashboard spacers: ${board}`, async ({ page }) => {
        await page.setViewportSize({ width: 2560, height: 2400 });
        await preparePage(page);
        await openAsOwner(page);
        await page.goto(`/Dashboard/Examples?board=${board}`);
        await settled(page, 30000);
        const { cards, arrows } = await boardOf(page);
        const spacers = cards.filter(card => card.card_type === 'spacer');
        expect(spacers.length).toBeGreaterThan(0);
        const gaps = () => page.evaluate(([list, links]) => {
            const zoom = new DOMMatrix(getComputedStyle(document.querySelector('.vue-flow__transformationpane')).transform).a;
            const boxOf = id => document.querySelector(`.vue-flow__node[data-id="card-${id}"] > div`).getBoundingClientRect();
            return list.map(({ id, height }) => {
                const above = links.filter(arrow => arrow.target.card_id === id).map(arrow => boxOf(arrow.source.card_id).bottom);
                const below = links.filter(arrow => arrow.source.card_id === id).map(arrow => boxOf(arrow.target.card_id).top);
                return Math.abs((Math.min(...below) - Math.max(...above)) / zoom - height) < 2 ? 'ok' : `${id}: ${(Math.min(...below) - Math.max(...above)) / zoom}, not ${height}`;
            }).filter(result => result !== 'ok');
        }, [spacers, arrows]);
        await expect.poll(gaps, { message: 'gaps that are not their spacer', timeout: 15000 }).toEqual([]);
    });
}
