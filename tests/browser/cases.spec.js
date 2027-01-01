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
const statsPath = '/api/v2/global/hero';
const suggestionsPath = '/api/v2/drafter/suggestions';
const strengthPath = '/api/v2/drafter/hero-strength';

// The heroes' win rates are fixed; each step's suggestions are the site's own, except on failingMap
async function mockDraftStats(page, failingMap, stats = draftStats) {
    await page.route('**' + strengthPath, route => route.fulfill({ json: [] }));
    await page.route('**' + statsPath, route => route.fulfill({ json: stats }));
    await page.route('**' + suggestionsPath, route => {
        const map = route.request().postDataJSON().game_map?.[0];
        return failingMap && map === failingMap ? route.fulfill({ status: 503, json: {} }) : route.continue();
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
    expect(watch.requests.some(r => r.path === strengthPath)).toBe(false);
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
    expect(watch.requests.filter(r => r.path === statsPath)).toHaveLength(1);
    expect(watch.requests.filter(r => r.path === strengthPath)).toHaveLength(1);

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
    expect(watch.requests.some(r => r.path === strengthPath)).toBe(false);
    await noData.uncheck();
    await expect(panel.getByTitle('Picks with data')).toHaveText(['0/1', '1/2']);
    await expect(panel.getByText('50.00%', { exact: true })).toHaveCount(1);
    await expect(panel).not.toContainText('pts');
    expect(watch.problems).toEqual([]);
});

test('Drafter: compare both teams on the same basis through swaps, reload and undo', async ({ page }) => {
    await mockDraftStats(page);
    // Raynor, Valla and Diablo have adjusted rates. Jaina has only a raw rate.
    await page.route('**' + strengthPath, route => route.fulfill({ json: { 45: 51, 64: 52, 15: 54 } }));
    const watch = await open(page, '/Drafter?draft=-,-,-,-,raynor,valla,diablo');
    const adjusted = page.getByRole('status', { name: 'Average adjusted hero win rate' });
    const percentages = adjusted.getByText(/^\d+\.\d+%$/);
    await expect(percentages).toHaveText(['51.00%', '53.00%']);
    await expect(adjusted).toContainText('Enemy team +2.00 pts');
    await expect(adjusted.getByText('These stats do not predict the winner.')).toBeVisible();
    await page.getByRole('button', { name: 'Swap sides' }).click();
    await expect(percentages).toHaveText(['53.00%', '51.00%']);
    await page.reload();
    await waitForLoaders(page, watch.problems, 'restoring the team comparison');
    await expect(adjusted).toContainText('Your team +2.00 pts');

    await takeDraftHero(page, 'Jaina');
    const plain = page.getByRole('status', { name: 'Average win rate of picked heroes' });
    await expect(plain.getByText(/^\d+\.\d+%$/)).toHaveText(['54.45%', '53.47%']);
    await expect(plain.getByText('These stats do not predict the winner.')).toBeVisible();
    await page.getByRole('button', { name: 'Go back to Enemy team · Pick 2' }).click();
    await expect(percentages).toHaveText(['53.00%', '51.00%']);
    expect(watch.requests.filter(r => r.path === strengthPath)).toHaveLength(2);
    expect(watch.problems).toEqual([]);
});

test('Drafter: a failed strength request keeps the filtered averages and picks usable', async ({ page }) => {
    await mockDraftStats(page);
    await page.route('**' + strengthPath, route => route.fulfill({ status: 503, json: {} }));
    const watch = await open(page, '/Drafter');
    await pickOption(page, 'Map', 'Dragon Shire');
    for (let i = 0; i < 4; i++) await page.getByRole('button', { name: 'No Ban', exact: true }).click();
    await takeDraftHero(page, 'Raynor');
    await expect.poll(() => watch.requests.find(r => r.path === strengthPath)?.body.game_map).toEqual(['Dragon Shire']);
    await takeDraftHero(page, 'Valla');
    const panel = page.getByRole('status', { name: 'Average win rate of picked heroes' });
    await expect(panel.getByText(/^\d+\.\d+%$/)).toHaveText(['55.88%', '54.95%']);
    expect(watch.requests.filter(r => r.path === strengthPath)).toHaveLength(1);
    expect(watch.problems).toEqual([expect.stringContaining('HTTP 503 from POST ' + strengthPath)]);
});

test('Drafter: repeated battleground changes between drafts and recovery from a failed load', async ({ page }) => {
    const failingMap = 'Towers of Doom';
    await mockDraftStats(page, failingMap);
    const watch = await open(page, '/Drafter');
    const noBan = page.getByRole('button', { name: 'No Ban', exact: true });
    const hero = availableDraftHeroes(page).first();
    const mapFilter = page.locator('[data-filter="Map"]');

    const maps = ['Cursed Hollow', 'Dragon Shire', 'Tomb of the Spider Queen'];
    for (const map of maps) {
        await pickOption(page, 'Map', map);
        await expect(mapFilter).toHaveAttribute('data-value', map);
        await expect(noBan).toBeVisible();
        for (let step = 0; step < 16; step++) {
            await hero.click();
        }
        await expect(page.getByText('Draft complete', { exact: true }).filter({ visible: true })).toBeVisible();
        await page.getByRole('button', { name: 'Reset draft', exact: true }).click();
    }

    await expect.poll(() => watch.requests.filter(r => r.path === strengthPath).map(r => r.body.game_map[0])).toEqual(maps);
    await pickOption(page, 'Map', failingMap);
    const error = page.getByRole('alert').filter({ hasText: 'Something broke in the Nexus' });
    await expect(error.getByRole('button', { name: 'Try again' })).toBeVisible();
    await expect(noBan).toHaveCount(0);
    await pickOption(page, 'Map', 'Cursed Hollow');
    await expect(error).toHaveCount(0);
    await expect(noBan).toBeVisible();
    await expect.poll(() => watch.requests.filter(request =>
        request.body?.game_map?.[0] === 'Cursed Hollow' && request.path === statsPath,
    ).length).toBe(2);

    expect(watch.problems).toEqual([expect.stringContaining('HTTP 503 from POST ' + suggestionsPath)]);
});

test('Drafter: leaving No data mode loads the battleground selected in that mode', async ({ page }) => {
    await mockDraftStats(page);
    const watch = await open(page, '/Drafter');
    const noData = page.getByRole('checkbox', { name: 'No data', exact: true });
    const map = 'Dragon Shire';
    const requestsForMap = () => watch.requests.filter(request =>
        request.body?.game_map?.[0] === map && [statsPath, suggestionsPath].includes(request.path),
    );

    await noData.check();
    await pickOption(page, 'Map', map);
    expect(requestsForMap()).toEqual([]);

    await noData.uncheck();
    await expect.poll(() => requestsForMap().map(request => request.path).sort()).toEqual([suggestionsPath, statsPath]);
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

    // Every seeded game is HGC's, so another series has none
    const all = await optionCount(page, 'Tournaments');
    expect(all).toBeGreaterThan(0);
    await pickOption(page, 'Series', 'DreamHack');
    expect(await optionCount(page, 'Tournaments')).toBe(0);
    await pickOption(page, 'Series', 'HGC');
    expect(await optionCount(page, 'Tournaments')).toBe(all);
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
