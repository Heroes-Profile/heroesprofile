import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import Drafter from '../../resources/js/components/Drafter/Drafter.vue';
import Filters from '../../resources/js/components/Filtering/Filters.vue';
import SingleSelectFilter from '../../resources/js/components/Filtering/SingleSelectFilter.vue';
import filters from './fixtures/filters.js';

const heroes = [
    { id: 1, name: 'Abathur', short_name: 'abathur', new_role: 'Support' },
    { id: 2, name: 'Jaina', short_name: 'jaina', new_role: 'Ranged Assassin' },
    { id: 3, name: 'Muradin', short_name: 'muradin', new_role: 'Tank' },
    { id: 4, name: 'Uther', short_name: 'uther', new_role: 'Healer' },
    { id: 5, name: 'Yrel', short_name: 'yrel', new_role: 'Bruiser' },
];

beforeEach(() => {
    document.documentElement.style.fontSize = '16px';
});

afterEach(() => {
    document.documentElement.style.removeProperty('font-size');
});

function mountDrafter(post = vi.fn().mockResolvedValue({ data: {} })) {
    return mount(Drafter, {
        props: {
            heroes,
            filters,
            gametypedefault: ['sl'],
            defaulttimeframe: ['2.57.0.98746'],
        },
        global: {
            components: { Filters, SingleSelectFilter },
            mocks: {
                $heroName: hero => hero.name,
                $globalAsyncPost: post,
                $loadError: (error, retry) => ({ message: error.message, retry }),
            },
            stubs: {
                Teleport: true,
                PlayerPageTop: { template: '<div><slot /></div>' },
                PageHeading: true,
                MultiSelectFilter: true,
                DateRangeFilter: true,
                IconWithHover: true,
                ModalBox: true,
                NumberRangeFilter: true,
                PlayerPickerFilter: true,
                TableSearch: true,
                BasilIcon: true,
                TabButton: true,
                TeamSlot: true,
                LoadingComponent: true,
                HeroBoard: {
                    name: 'HeroBoard',
                    props: ['heroes'],
                    template: '<section><slot name="controls" /><slot name="above" /><slot name="first" /></section>',
                },
                CustomButton: {
                    props: ['text'],
                    template: '<button type="button">{{ text }}</button>',
                },
            },
        },
    });
}

async function selectMap(wrapper, mapName) {
    const map = wrapper.get('[data-filter="Map"]');
    await map.get('[role="button"]').trigger('click');
    await map.get(`input[value="${mapName}"]`).trigger('click');
    await map.trigger('keydown.esc');
    await flushPromises();
}

it('keeps the hero board mounted when a map response fails and recovers on another map', async () => {
    const post = vi.fn((url, filters) => Promise.resolve({
        data: url.endsWith('/draft-order') && filters.game_map?.[0] === 'Cursed Hollow'
            ? { status: 'failure to validate inputs', data: filters }
            : {},
    }));
    const wrapper = mountDrafter(post);
    await flushPromises();
    const board = wrapper.getComponent({ name: 'HeroBoard' });
    await selectMap(wrapper, 'Cursed Hollow');

    expect(wrapper.getComponent({ name: 'HeroBoard' }).vm).toBe(board.vm);
    expect(wrapper.get('[role="alert"]').text()).toContain('failure to validate inputs');
    expect(board.props('heroes').every(hero => hero.unavailable)).toBe(true);

    await selectMap(wrapper, 'Dragon Shire');

    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    expect(board.props('heroes').every(hero => !hero.unavailable)).toBe(true);
    expect(post.mock.calls.slice(-3).map(([, filters]) => filters.game_map)).toEqual(
        Array(3).fill(['Dragon Shire']),
    );
    wrapper.unmount();
});

it('reloads recommendations for the map selected in No data mode', async () => {
    const post = vi.fn().mockResolvedValue({ data: { data: [{ hero_id: 1, games_played: 40 }] } });
    const wrapper = mountDrafter(post);
    await flushPromises();

    const noData = wrapper.get('input[type="checkbox"]');
    await noData.setValue(true);
    await selectMap(wrapper, 'Dragon Shire');
    expect(post).toHaveBeenCalledTimes(3);
    await noData.setValue(false);
    await flushPromises();
    expect(post).toHaveBeenCalledTimes(6);
    expect(post.mock.calls.at(-1)[1].game_map).toEqual(['Dragon Shire']);
    wrapper.unmount();
});

it('can skip bans in both phases, then undo or reset the skipped slot', async () => {
    const wrapper = mountDrafter();
    await flushPromises();
    const board = wrapper.getComponent({ name: 'HeroBoard' });
    const noBan = () => board.findAll('button').find(button => button.text().endsWith('No Ban'));

    await noBan().trigger('click');
    expect(wrapper.get('button[title="Go back to Your team · Ban 1 · No Ban"]').text()).toBe('—');
    expect(wrapper.text()).toContain('Enemy team · Ban 1');
    expect(board.props('heroes').every(hero => !hero.unavailable)).toBe(true);

    await wrapper.get('button[title="Go back to Your team · Ban 1 · No Ban"]').trigger('click');
    expect(wrapper.find('button[title="Go back to Your team · Ban 1 · No Ban"]').exists()).toBe(false);

    await wrapper.get('input[type="checkbox"]').setValue(true);
    for (let ban = 0; ban < 4; ban++) {
        await noBan().trigger('click');
    }
    expect(noBan()).toBeUndefined();
    expect(board.props('heroes').every(hero => !hero.unavailable)).toBe(true);

    for (const hero of heroes) {
        board.vm.$emit('pick', hero);
        await wrapper.vm.$nextTick();
    }
    expect(wrapper.text()).toContain('Enemy team · Ban 3');
    await noBan().trigger('click');
    expect(wrapper.text()).toContain('Your team · Ban 3');
    await noBan().trigger('click');
    expect(noBan()).toBeUndefined();
    expect(wrapper.text()).toContain('Enemy team · Pick 3');

    await wrapper.findAll('button').find(button => button.text() === 'Reset draft').trigger('click');
    expect(noBan()).toBeDefined();
    expect(wrapper.find('button[title$=" · No Ban"]').exists()).toBe(false);
    expect(board.props('heroes').every(hero => !hero.unavailable)).toBe(true);
    wrapper.unmount();
});
