<template>
  <!-- A page's own component, drawn in a card the way its page draws it, for the card's player and filters -->
  <!-- A page's own cards need no panel around them -->
  <component :is="cardType.component" v-if="card.filters.bare" :key="bodyKey" v-bind="componentProps"></component>
  <panel-box v-else :title="cardType.title" :subtitle="subtitle">
    <template v-if="player" #right>
      <a class="link-more" :href="`/Player/${player.battletag}/${player.blizz_id}/${player.region}`">{{ player.battletag }} ({{ regionsmap[player.region] }})</a>
    </template>
    <!-- These read their starting hero, game type and timeframes once, so other ones draw them again -->
    <component :is="cardType.component" :key="cardType.body ? bodyKey : `${card.filters.hero || ''}|${card.filters.game_type || ''}|${card.filters.timeframe || ''}`" v-bind="componentProps"></component>
  </panel-box>
</template>

<script>
import { globalPageProps } from '../../utils/globalPageProps';

export default {
  name: 'DashboardPagePanel',
  inject: ['regionsmap', 'dashboardCanvas', 'dashboardFilters', 'dashboardPageDefaults'],
  provide() {
    return {
      dashboardPickHero: hero => this.dashboardCanvas.pickHero(this.card.key, hero),
      dashboardPick: patch => this.dashboardCanvas.pickPage(this.card.key, patch),
      dashboardBusy: busy => this.dashboardCanvas.setBusy(this.card.key, busy),
    };
  },
  props: {
    card: { type: Object, required: true },
    // Its chosen options, when it's set to show them
    options: { type: String, default: '' },
    // config/dashboard.php: component, props (fixed), player_props (prop => battletag | blizz_id | region),
    // filter_props (prop => the card's filter key), filters_prop (the prop that takes the site's filter lists),
    // params_prop (the prop that takes the card's filters as one object)
    // body: a page (utils/pageBody.js) without its heading and filters, which gets the card's in urlparameters
    cardType: { type: Object, required: true },
    // Grey, until the card's turn to load
    waiting: Boolean,
  },
  computed: {
    // A global page's body (config global_pages); it takes new filters without starting again, as the page does
    globalPage() {
      return this.cardType.global_page ? this.dashboardCanvas.cardTypes.global_pages[this.cardType.global_page] : null;
    },
    bodyKey() {
      const { filters } = this.card;
      return this.globalPage ? (this.globalPage.hero && !this.globalPage.pair ? filters.hero || '' : 'page') : JSON.stringify(filters);
    },
    bodyProps() {
      const { filters } = this.card;
      const { matches, match_history: history, player_game_types: gameTypes, mmr_game_types: mmrTypes, heroes } = this.dashboardPageDefaults;
      const names = { game_map: 'map', minimumgames: 'minimum_games', groupsize: 'group_size' };
      const keys = this.cardType.filters.filter(key => filters[key] !== undefined && filters[key] !== null && String(filters[key]) !== '');
      return {
        bodyonly: true,
        waiting: this.waiting,
        playerloadsetting: !this.waiting,
        filters: this.dashboardFilters,
        battletag: this.player?.battletag,
        blizzid: String(this.player?.blizz_id ?? ''),
        region: String(this.player?.region ?? ''),
        regionsmap: this.regionsmap,
        gametypedefault: this.cardType.component === 'mmr-data' ? mmrTypes : gameTypes,
        // No ads on a board
        patreonUser: true,
        urlparameters: Object.fromEntries(keys.map(key => [names[key] || key, String(filters[key])])),
        ...(this.cardType.component === 'player-talents' ? { heroes, talentimages: {}, inputhero: heroes.find(hero => hero.name === filters.hero) } : {}),
        ...(this.cardType.component === 'player-match-history' ? {
          playermatchtablestyle: history.style,
          authenticated: history.authenticated,
          ownProfile: history.own === `${this.player?.blizz_id}/${this.player?.region}`,
          analyticsCutover: matches.analyticsCutover,
          replayDownloadBlocked: matches.replayDownloadBlocked,
        } : {}),
      };
    },
    player() {
      return this.card.filters.player || this.card.filters.players?.[0] || null;
    },
    subtitle() {
      const { hero, game_map: map, role } = this.card.filters;
      return [this.$t(this.cardType.origin || this.cardType.panel), hero && this.$heroName(hero), map && this.$mapName(map), role && this.$t(role), this.options].filter(Boolean).join(' · ');
    },
    // Single Match: its match, or the player's latest
    matchProps() {
      const { matches, match_history: history } = this.dashboardPageDefaults;
      return {
        bodyonly: true,
        waiting: this.waiting,
        replayid: Number(this.card.filters.replay_id) || undefined,
        player: this.player,
        patreonUser: true,
        user: history?.authenticated ? {} : null,
        replayViewerAllowed: matches.replayViewerAllowed,
        analyticsCutover: matches.analyticsCutover,
      };
    },
    componentProps() {
      const props = { ...(this.cardType.props || {}) };
      if (this.globalPage) {
        const { page_query: query, hero, ally_enemy: allyEnemy, run } = this.card.filters;
        return {
          ...globalPageProps(this.globalPage, { filters: this.dashboardFilters, defaults: this.dashboardPageDefaults, query, hero, allyEnemy }),
          bodyonly: true,
          waiting: this.waiting,
          run: run || 0,
          ...(this.card.filters.section ? { section: this.card.filters.section } : {}),
        };
      }
      if (this.cardType.body) {
        Object.assign(props, this.cardType.component === 'single-match' ? this.matchProps : this.bodyProps);
      }
      Object.entries(this.cardType.player_props || {}).forEach(([prop, field]) => {
        props[prop] = this.player?.[field];
      });
      Object.entries(this.cardType.filter_props || {}).forEach(([prop, key]) => {
        if (this.card.filters[key] !== undefined) {
          props[prop] = this.card.filters[key];
        }
      });
      if (this.cardType.filters_prop) {
        props[this.cardType.filters_prop] = this.dashboardFilters;
      }
      // The props the page's blade passes (heroes, defaulttimeframe...), by the names the component takes
      const defaults = this.dashboardPageDefaults;
      const shared = {
        heroes: defaults.heroes,
        defaulttimeframe: this.card.filters.timeframe?.length ? this.card.filters.timeframe : defaults.timeframe,
        defaulttimeframetype: this.card.filters.timeframe?.length ? this.card.filters.timeframe_type : defaults.timeframe_type,
        defaultbuildtype: defaults.defaultbuildtype,
        advancedfiltering: defaults.advancedfiltering,
        gametypedefault: this.card.filters.game_type?.length ? this.card.filters.game_type : ['sl'],
        urlparameters: {},
      };
      (this.cardType.shared_props || []).forEach(key => {
        props[key] = shared[key];
      });
      // The card's hero as the full hero row (inputhero)
      if (this.cardType.hero_prop && this.card.filters.hero) {
        props[this.cardType.hero_prop] = (defaults.heroes || []).find(hero => hero.name === this.card.filters.hero) || null;
      }
      // A component that takes its filters as one object (player-awards-panel's params)
      if (this.cardType.params_prop) {
        const { player, players, ...filters } = this.card.filters;
        props[this.cardType.params_prop] = { ...(this.cardType.params || {}), ...filters };
      }
      return props;
    },
  },
};
</script>
