<template>
  <!-- The games that match the picked talents, a page at a time -->
  <div class="flex flex-col gap-4 min-w-0">
    <p v-if="!replays || !replays.length" class="text-subtext">{{ $t('No replays match these talents.') }}</p>
    <template v-else>
      <scroll-hint-container>
        <table class="w-full min-w-[44rem] rounded-table">
          <thead>
            <tr>
              <th class="py-2 px-6 text-left text-sm leading-4 w-[16%]">{{ $t('Match ID') }}</th>
              <th class="py-2 px-3 text-center text-sm leading-4">{{ $t('Talents') }}</th>
              <th class="py-2 px-3 text-center text-sm leading-4 w-[9%]">{{ $t('Win') }}</th>
              <th class="py-2 px-3 text-center text-sm leading-4 w-[9%]">{{ $t('Replay') }}</th>
            </tr>
          </thead>
          <tbody class="text-center">
            <tr v-for="row in shownReplays" :key="row.replayID">
              <td class="py-2 px-6 text-left font-semibold"><a class="inline-flex items-center link-row" :href="`/Match/Single/${row.replayID}`">{{ row.replayID }}</a></td>
              <td class="py-2 px-3">
                <div class="flex gap-1.5 items-center justify-center">
                  <template v-for="key in LEVEL_KEYS" :key="key">
                    <talent-image-wrapper v-if="row[key]" :talent="row[key]" size="small"></talent-image-wrapper>
                    <span v-else class="block w-10 h-10 rounded-full bg-surface-3"></span>
                  </template>
                </div>
              </td>
              <td class="py-2 px-3"><span v-if="row.winner !== undefined" :class="['rounded-md px-2 py-0.5 text-xs font-bold uppercase', row.winner ? 'bg-win/20 text-win' : 'bg-loss/20 text-loss']">{{ row.winner ? $t('Win') : $t('Loss') }}</span></td>
              <td class="relative"><a :href="`/Match/Single/${row.replayID}`" class="link-cell" :aria-label="$t('Open match')"><basil-icon name="arrow-small"></basil-icon></a></td>
            </tr>
          </tbody>
        </table>
      </scroll-hint-container>
      <div class="flex flex-wrap items-center justify-between gap-4">
        <span class="text-sm text-subtext">{{ $t('Showing :from–:to of :total replays', { from: (page - 1) * REPLAYS_PER_PAGE + 1, to: Math.min(page * REPLAYS_PER_PAGE, replays.length), total: replays.length }) }}</span>
        <pagination-bar v-if="pages > 1" :current="page" :last="pages" @page="page = $event"></pagination-bar>
      </div>
    </template>
  </div>
</template>

<script>
import { LEVEL_KEYS } from '../../../../utils/talentBuilds';

export default {
  name: 'TalentBuilderReplays',
  props: {
    replays: Array,
  },
  data() {
    return {
      LEVEL_KEYS,
      REPLAYS_PER_PAGE: 8,
      page: 1,
    };
  },
  computed: {
    pages() {
      return Math.ceil((this.replays?.length || 0) / this.REPLAYS_PER_PAGE);
    },
    shownReplays() {
      return (this.replays || []).slice((this.page - 1) * this.REPLAYS_PER_PAGE, this.page * this.REPLAYS_PER_PAGE);
    },
  },
  watch: {
    replays() {
      this.page = 1;
    },
  },
};
</script>
