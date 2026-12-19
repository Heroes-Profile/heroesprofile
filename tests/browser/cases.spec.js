import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';
import { preparePage, watchPage, waitForLoaders, readFilters, pressFilter } from './helpers.js';

/*
 * Flows the crawl can't express. When an exploratory sweep finds a new kind of bug, add a case here,
 * or a general rule to the crawl when it holds on every page.
 */

async function open(page, url) {
    await preparePage(page);
    const watch = watchPage(page);
    await page.goto(url);
    await waitForLoaders(page, watch.problems, `opening ${url}`);
    return watch;
}

async function optionCount(page, text) {
    const box = page.locator(`[data-filter="${text}"]`).first();
    await box.locator(':scope > div').first().click();
    const count = await box.locator('input[type=radio], input[type=checkbox]').count();
    await page.evaluate(() => document.body.click());
    return count;
}

async function pickOption(page, text, label) {
    const box = page.locator(`[data-filter="${text}"]`).first();
    await box.locator(':scope > div').first().click();
    await box.locator('label', { hasText: label }).first().click();
    await page.evaluate(() => document.body.click());
}

test('Drafter: the filters lock once a draft starts, and Reset draft unlocks them', async ({ page }) => {
    const watch = await open(page, '/Drafter');

    const filterBar = page.locator('[data-filter-kind]').first();
    await expect(filterBar).toBeVisible();
    expect(await filterBar.evaluate(el => !!el.closest('[inert]'))).toBe(false);

    await page.locator('button.rounded-full', { has: page.locator('img') }).first().click();
    await expect.poll(() => filterBar.evaluate(el => !!el.closest('[inert]'))).toBe(true);

    await page.getByText('Reset draft', { exact: true }).click();
    await expect.poll(() => filterBar.evaluate(el => !!el.closest('[inert]'))).toBe(false);

    expect(watch.problems).toEqual([]);
});

const draftStats = JSON.parse(readFileSync(new URL(
    '../Feature/Characterization/snapshots/post_global_hero.json', import.meta.url,
), 'utf8')).json;
const draftEndpoints = ['/api/v1/global/hero', '/api/v1/drafter/draft-order', '/api/v1/drafter/composition'];

async function mockDraftStats(page, failingMap, stats = draftStats) {
    await page.route(url => draftEndpoints.includes(url.pathname), async route => {
        const path = new URL(route.request().url()).pathname;
        const map = route.request().postDataJSON().game_map?.[0];
        if (failingMap && map === failingMap && path.endsWith('/draft-order')) {
            await route.fulfill({ status: 503, json: {} });
        } else {
            await route.fulfill({ json: path.endsWith('/hero') ? stats : {} });
        }
    });
}

function availableDraftHeroes(page) {
    // Cho and Gall can fill a second slot automatically.
    return page.locator('[role="button"][tabindex="0"]').filter({
        has: page.locator('span.truncate[title]'),
        hasNot: page.locator('span[title="Cho"], span[title="Gall"]'),
    });
}

function takeDraftHero(page, name) {
    return availableDraftHeroes(page).filter({ has: page.locator(`span[title="${name}"]`) }).click();
}

test('Drafter: team win rates follow the picks through side swaps, undo, completion and reset', async ({ page }) => {
    // Keep the heroes' different game counts. Each pick counts equally, including Ana at 0%.
    const rates = { Raynor: 50, Valla: 50, Diablo: 60.01, Ana: 0, Jaina: 40, Uther: 70, Rehgar: 60, Johanna: 50, Thrall: 50, Anduin: 40 };
    const data = draftStats.data.map(row => ({ ...row, win_rate: rates[row.name] ?? row.win_rate }));
    await mockDraftStats(page, null, { ...draftStats, data });
    const watch = await open(page, '/Drafter');
    const panel = page.getByRole('status', { name: 'Average win rate of picked heroes' });
    const percentages = panel.getByText(/^\d+\.\d+%$/);
    const skip = () => page.getByRole('button', { name: 'No Ban', exact: true }).click();

    await takeDraftHero(page, 'Kerrigan');
    for (let i = 0; i < 3; i++) await skip();
    await expect(percentages).toHaveCount(0);
    await takeDraftHero(page, 'Raynor');
    await expect(percentages).toHaveText(['50.00%']);
    await expect(panel).not.toContainText('pts');
    await takeDraftHero(page, 'Valla');
    await expect(panel).toContainText('Even');
    await takeDraftHero(page, 'Diablo');
    await expect(percentages).toHaveText(['50.00%', '55.01%']);
    await expect(panel).toContainText('Enemy team +5.01 pts');

    await page.getByRole('button', { name: 'Swap sides' }).click();
    await expect(percentages).toHaveText(['55.01%', '50.00%']);
    await expect(panel).toContainText('Your team +5.01 pts');
    await page.getByRole('button', { name: 'Go back to Your team · Pick 2' }).click();
    await expect(panel).toContainText('Even');
    for (const name of ['Diablo', 'Ana', 'Jaina']) await takeDraftHero(page, name);
    await skip();
    await skip();
    for (const name of ['Uther', 'Rehgar', 'Johanna', 'Thrall', 'Anduin']) await takeDraftHero(page, name);
    await expect(page.getByText('Draft complete', { exact: true }).filter({ visible: true })).toBeVisible();
    await expect(percentages).toHaveText(['56.00%', '38.00%']);
    await expect(panel).toContainText('Your team +18.00 pts');
    expect(watch.requests.filter(r => draftEndpoints.includes(r.path))).toHaveLength(3);
    expect(watch.requests.some(r => r.path === '/api/v1/drafter/win-model')).toBe(false);

    await page.getByRole('button', { name: 'Reset draft' }).click();
    await expect(percentages).toHaveCount(0);
    expect(watch.problems).toEqual([]);
});

test('Drafter: only picks with games contribute to a team average when data is enabled', async ({ page }) => {
    const data = draftStats.data.filter(row => row.name !== 'Ana').map(row =>
        row.name === 'Diablo' ? { ...row, games_played: 0 } : { ...row, win_rate: 50 },
    );
    await mockDraftStats(page, null, { ...draftStats, data });
    const watch = await open(page, '/Drafter');
    const panel = page.getByRole('status', { name: 'Average win rate of picked heroes' });
    const noData = page.getByRole('checkbox', { name: 'No data', exact: true });
    await noData.check();
    await expect(panel).toHaveCount(0);
    for (let i = 0; i < 4; i++) await page.getByRole('button', { name: 'No Ban', exact: true }).click();
    for (const name of ['Ana', 'Valla', 'Diablo']) await takeDraftHero(page, name);
    await noData.uncheck();
    await expect(panel.getByTitle('Picks with data')).toHaveText(['0/1', '1/2']);
    await expect(panel.getByText('50.00%', { exact: true })).toHaveCount(1);
    await expect(panel).not.toContainText('pts');
    expect(watch.problems).toEqual([]);
});

test('Drafter: counters and synergy update the estimate locally, unsupported picks keep only the averages', async ({ page }) => {
    const data = draftStats.data.map(row => ({ ...row, games_played: 700 }));
    await mockDraftStats(page, null, { ...draftStats, data });
    // Raynor counters Valla, Diablo counters Raynor, and Diablo and Valla work well together.
    const weights = { 45: 0, 64: 0, 15: 0, '45>64': Math.log(3), '15>45': Math.log(3), '15+64': Math.log(4) };
    await page.route('**/api/v1/drafter/win-model', route => route.fulfill({ json: { games: 5040, stages: [2, 3, 4], weights } }));
    const watch = await open(page, '/Drafter');
    const panel = page.getByRole('status', { name: 'Average win rate of picked heroes' });
    const chance = panel.getByText('Estimated win chance', { exact: true });
    for (let i = 0; i < 4; i++) await page.getByRole('button', { name: 'No Ban', exact: true }).click();
    await takeDraftHero(page, 'Raynor');
    await expect(chance).toHaveCount(0);
    await takeDraftHero(page, 'Valla');
    await expect(chance).toBeVisible();
    await expect(panel).toContainText(/Your team\s*75\.0%.*Enemy team\s*25\.0%/s);
    await takeDraftHero(page, 'Diablo');
    await expect(panel).toContainText(/Your team\s*20\.0%.*Enemy team\s*80\.0%/s);
    await page.getByRole('button', { name: 'Swap sides' }).click();
    await expect(panel).toContainText(/Your team\s*80\.0%.*Enemy team\s*20\.0%/s);
    const modelRequests = () => watch.requests.filter(r => r.path === '/api/v1/drafter/win-model');
    expect(modelRequests()).toHaveLength(1);
    await page.reload();
    await waitForLoaders(page, watch.problems, 'restoring the draft and its estimate');
    await expect(panel).toContainText(/Your team\s*80\.0%.*Enemy team\s*20\.0%/s);
    await page.getByRole('button', { name: 'Go back to Your team · Pick 2' }).click();
    await expect(panel).toContainText(/Your team\s*25\.0%.*Enemy team\s*75\.0%/s);
    await takeDraftHero(page, 'Jaina');
    await expect(chance).toHaveCount(0);
    await expect(panel).toContainText('55.88%');
    expect(modelRequests()).toHaveLength(2);
    expect(watch.problems).toEqual([]);
});

test('Drafter: an unavailable model leaves averages and picking usable', async ({ page }) => {
    const data = draftStats.data.map(row => ({ ...row, games_played: 700 }));
    await mockDraftStats(page, null, { ...draftStats, data });
    await page.route('**/api/v1/drafter/win-model', route => route.fulfill({ status: 503, json: {} }));
    const watch = await open(page, '/Drafter');
    await pickOption(page, 'Map', 'Dragon Shire');
    for (let i = 0; i < 4; i++) await page.getByRole('button', { name: 'No Ban', exact: true }).click();
    await takeDraftHero(page, 'Raynor');
    await expect.poll(() => watch.requests.find(r => r.path === '/api/v1/drafter/win-model')?.body.game_map).toEqual(['Dragon Shire']);
    await takeDraftHero(page, 'Valla');
    const panel = page.getByRole('status', { name: 'Average win rate of picked heroes' });
    await expect(panel).toContainText('55.88%');
    await expect(panel).toContainText('54.95%');
    await expect(panel).not.toContainText('Estimated win chance');
    expect(watch.problems).toEqual([expect.stringContaining('HTTP 503 from POST /api/v1/drafter/win-model')]);
});

test('Drafter: repeated battleground changes between drafts and recovery from a failed load', async ({ page }) => {
    const failingMap = 'Towers of Doom';
    await mockDraftStats(page, failingMap);
    const watch = await open(page, '/Drafter');
    const noBan = page.getByRole('button', { name: 'No Ban', exact: true });
    const hero = availableDraftHeroes(page).first();
    const mapFilter = page.locator('[data-filter="Map"]');

    for (const map of ['Cursed Hollow', 'Dragon Shire', 'Tomb of the Spider Queen']) {
        await pickOption(page, 'Map', map);
        await expect(mapFilter).toHaveAttribute('data-value', map);
        await expect(noBan).toBeVisible();
        for (let step = 0; step < 16; step++) {
            await hero.click();
        }
        await expect(page.getByText('Draft complete', { exact: true }).filter({ visible: true })).toBeVisible();
        await page.getByRole('button', { name: 'Reset draft', exact: true }).click();
    }

    await pickOption(page, 'Map', failingMap);
    const error = page.getByRole('alert').filter({ hasText: 'Something broke in the Nexus' });
    await expect(error.getByRole('button', { name: 'Try again' })).toBeVisible();
    await expect(noBan).toHaveCount(0);
    await pickOption(page, 'Map', 'Cursed Hollow');
    await expect(error).toHaveCount(0);
    await expect(noBan).toBeVisible();
    await expect.poll(() => watch.requests.filter(request =>
        request.body?.game_map?.[0] === 'Cursed Hollow' && draftEndpoints.includes(request.path),
    ).length).toBe(6);

    expect(watch.problems).toEqual([expect.stringContaining('HTTP 503 from POST /api/v1/drafter/draft-order')]);
});

test('Drafter: leaving No data mode loads the battleground selected in that mode', async ({ page }) => {
    await mockDraftStats(page);
    const watch = await open(page, '/Drafter');
    const noData = page.getByRole('checkbox', { name: 'No data', exact: true });
    const map = 'Dragon Shire';
    const requestsForMap = () => watch.requests.filter(request =>
        request.body?.game_map?.[0] === map && draftEndpoints.includes(request.path),
    );

    await noData.check();
    await pickOption(page, 'Map', map);
    expect(requestsForMap()).toEqual([]);

    await noData.uncheck();
    await expect.poll(() => requestsForMap().map(request => request.path).sort()).toEqual(draftEndpoints.slice().sort());
    await expect(page.getByRole('button', { name: 'No Ban', exact: true })).toBeVisible();
    expect(watch.problems).toEqual([]);
});

for (const { mode, secondTeam, firstHero, secondHero } of [
    { mode: 'No data', secondTeam: 'Enemy team', firstHero: 'Cho', secondHero: 'Gall' },
    { mode: 'recommendations', secondTeam: 'Your team', firstHero: 'Gall', secondHero: 'Cho' },
]) {
    test(`Drafter: Cho and Gall share a double pick in ${mode} mode`, async ({ page }) => {
        await mockDraftStats(page);
        const watch = await open(page, '/Drafter');
        if (mode === 'No data') {
            await page.getByRole('checkbox', { name: 'No data', exact: true }).check();
        } else {
            await page.getByRole('button', { name: 'Swap sides', exact: true }).click();
        }

        const noBan = page.getByRole('button', { name: 'No Ban', exact: true });
        const heroTile = name => page.locator('[role="button"]').filter({ has: page.locator(`span[title="${name}"]`) });
        const first = heroTile(firstHero);
        const second = heroTile(secondHero);

        for (let ban = 0; ban < 4; ban++) {
            await noBan.click();
        }
        await expect(first).toBeDisabled();
        await expect(second).toBeDisabled();

        await availableDraftHeroes(page).first().click();
        await expect(first).toBeEnabled();
        await expect(second).toBeEnabled();
        await first.click();

        const firstSlot = page.getByRole('button', { name: `Go back to ${secondTeam} · Pick 1`, exact: true });
        const secondSlot = page.getByRole('button', { name: `Go back to ${secondTeam} · Pick 2`, exact: true });
        await expect(secondSlot).toBeEnabled();
        // Only the manually picked half goes in the URL. Reloading must restore the pair on the same side.
        expect(new URL(page.url()).searchParams.get('draft').split(',').slice(5)).toEqual([firstHero.toLowerCase()]);
        await page.reload();
        await waitForLoaders(page, watch.problems, 'restoring the double pick');
        await expect(firstSlot.locator(`[style*="/images/heroes/${firstHero.toLowerCase()}.png"]`)).toBeVisible();
        await expect(secondSlot.locator(`[style*="/images/heroes/${secondHero.toLowerCase()}.png"]`)).toBeVisible();

        await secondSlot.click();
        await expect(firstSlot).toHaveCount(0);
        await expect(secondSlot).toHaveCount(0);
        await expect(first).toBeEnabled();
        await expect(second).toBeEnabled();

        await availableDraftHeroes(page).first().click();
        await expect(first).toBeDisabled();
        await expect(second).toBeDisabled();

        await page.getByRole('button', { name: 'Reset draft', exact: true }).click();
        await first.click();
        await expect(second).toBeDisabled();
        for (let ban = 0; ban < 3; ban++) {
            await noBan.click();
        }
        await availableDraftHeroes(page).first().click();
        await expect(first).toBeDisabled();
        await expect(second).toBeDisabled();
        expect(watch.problems).toEqual([]);
    });
}

test('Drafter: a shared draft stops before a Cho pick that would put Gall on the other team', async ({ page }) => {
    await mockDraftStats(page);
    const watch = await open(page, '/Drafter?draft=-,-,-,-,cho,raynor');
    await expect(page.getByRole('button', { name: 'Your team · Pick 1', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Go back to Enemy team · Ban 2 · No Ban', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: /Go back to .* · Pick/ })).toHaveCount(0);
    expect(watch.problems).toEqual([]);
});

test('Drafter: bans can be skipped in either phase and undone or reset', async ({ page }) => {
    await mockDraftStats(page);
    const watch = await open(page, '/Drafter');
    const noBan = page.getByRole('button', { name: 'No Ban', exact: true });
    const undo = page.getByRole('button', { name: 'Go back to Your team · Ban 1 · No Ban', exact: true });
    const heroes = availableDraftHeroes(page);
    const heroCount = await heroes.count();
    expect(heroCount).toBeGreaterThan(5);

    await noBan.click();
    await expect(undo).toHaveText('—');
    await expect(heroes).toHaveCount(heroCount);
    await undo.click();
    await expect(undo).toHaveCount(0);

    await page.getByRole('checkbox', { name: 'No data', exact: true }).check();
    for (let ban = 0; ban < 4; ban++) {
        await noBan.click();
    }
    await expect(noBan).toHaveCount(0);
    await expect(heroes).toHaveCount(heroCount);
    for (let pick = 0; pick < 5; pick++) {
        await heroes.first().click();
    }
    await noBan.click();
    await expect(page.getByRole('button', { name: 'Go back to Enemy team · Ban 3 · No Ban', exact: true })).toBeVisible();
    await noBan.click();
    await expect(noBan).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Go back to Your team · Ban 3 · No Ban', exact: true })).toBeVisible();

    await page.getByRole('button', { name: 'Reset draft', exact: true }).click();
    await expect(noBan).toBeVisible();
    await expect(page.getByRole('button', { name: /Go back to .* · No Ban$/ })).toHaveCount(0);
    await expect(heroes).toHaveCount(heroCount);
    expect(watch.problems).toEqual([]);
});

test('Leaderboard: Type decides which dropdowns show', async ({ page }) => {
    const watch = await open(page, '/Global/Leaderboard?type=Hero');
    let filters = (await readFilters(page)).map(f => f.text);
    expect(filters).toContain('Heroes');

    await page.goto('/Global/Leaderboard?type=Player');
    await waitForLoaders(page, watch.problems, 'opening the Player leaderboard');
    filters = (await readFilters(page)).map(f => f.text);
    expect(filters).not.toContain('Heroes');

    expect(watch.problems).toEqual([]);
});

test('Other esports: picking a Series narrows Tournaments', async ({ page }) => {
    const watch = await open(page, '/Esports/Other');

    const before = await optionCount(page, 'Tournaments');
    await pickOption(page, 'Series', 'HGC');
    const after = await optionCount(page, 'Tournaments');

    expect(after).toBeGreaterThan(0);
    expect(after).toBeLessThan(before);
    expect(watch.problems).toEqual([]);
});

test('CCL: Organizations lists only the chosen season\'s teams', async ({ page }) => {
    const watch = await open(page, '/Esports/CCL?tab=recentMatches');

    const options = await optionCount(page, 'Organizations');
    expect(options).toBeGreaterThan(0);

    const filters = await readFilters(page);
    const season = filters.find(f => f.text === 'Seasons')?.value;
    const teams = await page.evaluate(async season => {
        const response = await fetch('/api/v1/esports/ccl/organizations', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
            body: JSON.stringify({ season }),
        });
        return response.json();
    }, season);
    expect(options).toBe(new Set(teams.map(team => team.team_name)).size);

    expect(watch.problems).toEqual([]);
});

test('Analytics sample: all maps survives a reload', async ({ page }) => {
    const watch = await open(page, '/Analytics/Sample?tab=deaths');

    const map = page.locator('[data-filter="Map"]').first();
    await map.locator(':scope > div').first().click();
    await map.locator('input[type=checkbox]:checked').first().click();
    await page.evaluate(() => document.body.click());
    await pressFilter(page);
    await waitForLoaders(page, watch.problems, 'filtering to all maps');

    expect(new URL(page.url()).searchParams.get('game_map')).toBe('all');

    await page.reload();
    await waitForLoaders(page, watch.problems, 'reloading');
    expect(JSON.parse(await map.getAttribute('data-value'))).toEqual([]);

    expect(watch.problems).toEqual([]);
});

test('Esports player Talents: asks the league, never the main site\'s builds', async ({ page }) => {
    const watch = await open(page, '/Esports/NGS/Player/Linehouse%231400/621300/Talents?season=9');

    const mainSite = watch.requests.filter(request => request.path.startsWith('/api/v1/player/'));
    expect(mainSite, 'requests to the main site\'s player endpoints').toEqual([]);
    expect(watch.requests.some(request => request.path.startsWith('/api/v1/esports/'))).toBe(true);
    expect(watch.problems).toEqual([]);
});
