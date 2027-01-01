// A player page that can also be a card on the dashboard (bodyonly): its panels alone, as the board's Player Page Top is
// its heading and filters. Its filters come in urlparameters, as the page itself reads them
export default {
  inject: {
    // Shares one request between cards, and keeps the answer for a card that's drawn again
    boardFetch: { from: 'dashboardFetch', default: null },
    boardShow: { from: 'dashboardShow', default: null },
    // A page of the site: the board's own copy of it, or a new tab
    boardOpen: { from: 'dashboardOpen', default: null },
    // A hero picked in the page goes to its top, or the card's own hero
    boardHero: { from: 'dashboardPickHero', default: null },
  },
  props: {
    bodyonly: Boolean,
    // Its grey loading state, until the card's turn to load
    waiting: Boolean,
  },
  created() {
    if (!this.bodyonly) {
      return;
    }
    // The page's URL has no dates
    if ('startdate' in this) {
      this.startdate = this.$urlValue(this.urlparameters, 'start_date');
      this.enddate = this.$urlValue(this.urlparameters, 'end_date');
    }
    if (this.waiting) {
      this['friendIsLoading' in this ? 'friendIsLoading' : 'isLoading'] = true;
      if ('isBuildsLoading' in this) {
        this.isBuildsLoading = true;
      }
    }
  },
  methods: {
    async pagePost(url, params, options) {
      return this.bodyonly && this.boardFetch ? { data: await this.boardFetch(url, params, options) } : this.$globalAsyncPost(url, params, options);
    },
    // The same for a page that asks without the async job
    async pageAsk(url, params, options) {
      if (!this.boardFetch) {
        return this.$axios.post(url, params, options);
      }
      // Other cards may be waiting for the same answer, so a page that cancels its request only stops listening
      const stopped = options?.cancelToken?.promise.then(reason => { throw reason; });
      const answer = this.boardFetch(url, params);
      return { data: await (stopped ? Promise.race([answer, stopped]) : answer) };
    },
    // Part of the page back into view: the board moves, the page scrolls
    showPart(element) {
      if (this.bodyonly) {
        this.boardShow?.(element);
      } else {
        element?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    },
    // From the dashboard, its own Single Match page or a new tab: the board stays open
    openMatch(replayID) {
      const path = `/Match/Single/${replayID}`;
      if (this.bodyonly) {
        this.matchIsLoading = false;
        this.boardOpen(path);
      } else {
        window.location.href = path;
      }
    },
  },
};
