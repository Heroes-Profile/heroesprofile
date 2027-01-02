<template>
  <api-admin-card :title="$t('Dashboard Boards')" storage-key="boards" tight>
    <p class="text-sm text-gray-medium mb-4">
      {{ $t('Boards sent for approval, oldest first. Opening one shows it as its viewers will see it. Claude reads each one and looks at it as a picture when it\'s sent; Ask Claude does it again. Copy for Claude copies everything on a board as text, with what to check, to paste into a chat.') }}
    </p>

    <div v-if="error" class="bg-red p-3 mb-4 text-sm">{{ error }}</div>

    <loading-component v-if="loading && !loaded" :compact="true"></loading-component>
    <div v-show="loaded">
    <p v-if="!boards.length" class="text-sm text-gray-medium">{{ $t('No boards are waiting.') }}</p>

    <div v-else class="overflow-x-auto">
      <table class="w-full rounded-table text-sm">
        <thead>
          <tr>
            <th class="py-2 px-3 text-left">{{ $t('Board') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Owner') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Tags') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Cards in the list') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Players kept') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Automatic check') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Sent') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="board in boards" :key="board.id">
            <td class="py-2 px-3">
              <a :href="board.url" target="_blank" rel="noopener" class="inline-flex items-center link-row">{{ board.name }}</a>
              <div class="text-xs text-gray-medium">{{ board.description }}</div>
            </td>
            <td class="py-2 px-3">{{ board.owner }}</td>
            <td class="py-2 px-3">{{ board.tags.map(tag => $t(tag)).join(', ') }}</td>
            <td class="py-2 px-3">{{ board.list_cards.map(title => $t(title)).join(', ') || $t('None') }}</td>
            <td class="py-2 px-3">{{ board.players.join(', ') || $t('None') }}</td>
            <td class="py-2 px-3">
              <template v-if="board.check">
                <div :class="board.check.allowed ? 'text-teal' : 'text-red'">{{ board.check.allowed ? $t('Nothing to stop it') : $t('Look at this one') }}</div>
                <div>{{ board.check.summary }}</div>
                <div v-if="board.check.picture === false" class="text-xs text-yellow">{{ $t('Text only: its picture couldn\'t be drawn, so look at its shapes yourself.') }}</div>
                <div v-for="(problem, index) in board.check.problems" :key="index" class="text-xs text-gray-medium">{{ problem.item }} "{{ problem.quote }}": {{ problem.why }}</div>
              </template>
              <div v-else>{{ $t('Not checked') }}</div>
            </td>
            <td class="py-2 px-3 whitespace-nowrap">
              {{ $formatDate(board.waiting_at, { dateStyle: 'medium', timeStyle: 'short' }) }}
              <div v-if="board.published_before" class="text-xs text-gray-medium">{{ $t('New version') }}</div>
            </td>
            <td class="py-2 px-3 whitespace-nowrap space-x-2">
              <button class="link" :disabled="taking" @click="approve(board)">{{ $t('Approve') }}</button>
              <button class="link" @click="withReason('reject', board)">{{ $t('Reject') }}</button>
              <button class="link" :disabled="checking" @click="check(board)">{{ checking === board.id ? $t('Asking Claude') : $t('Ask Claude') }}</button>
              <button class="link" @click="copy(board, 'boards')">{{ copied === 'boards' + board.id ? $t('Copied') : $t('Copy for Claude') }}</button>
              <button v-if="board.owner" class="link" @click="ban(board.owner)">{{ $t('Ban owner') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <h3 class="text-base mt-6 mb-2">{{ $t('Published boards') }}</h3>
    <p class="text-sm text-gray-medium mb-3">{{ $t('Reported ones are first. Opening one works while it\'s off the list, for admins only. The public list shows each board\'s cards as they were in its snapshot, taken when it\'s approved.') }}</p>
    <button v-if="withCards.length" class="btn bg-teal hover:bg-lteal mb-3" :disabled="taking" @click="snapshot(withCards)"><span class="btn-label">{{ $t(taking ? 'Updating snapshots' : 'Update all snapshots') }}</span></button>
    <dashboard-snapshots ref="snapshots"></dashboard-snapshots>
    <p v-if="!live.length" class="text-sm text-gray-medium">{{ $t('No boards are published.') }}</p>
    <div v-else class="overflow-x-auto">
      <table class="w-full rounded-table text-sm">
        <thead>
          <tr>
            <th class="py-2 px-3 text-left">{{ $t('Board') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Owner') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Published') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Snapshot') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Reports') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="board in live" :key="board.id">
            <td class="py-2 px-3"><a :href="board.url" target="_blank" rel="noopener" class="inline-flex items-center link-row">{{ board.name }}</a></td>
            <td class="py-2 px-3">{{ board.owner }}</td>
            <td class="py-2 px-3 whitespace-nowrap">{{ $formatDate(board.live_at, { dateStyle: 'medium', timeStyle: 'short' }) }}</td>
            <td class="py-2 px-3 whitespace-nowrap">{{ !board.cards ? $t('No cards') : board.snapshot_at ? $formatDate(board.snapshot_at, { dateStyle: 'medium', timeStyle: 'short' }) : $t('None') }}</td>
            <td class="py-2 px-3">
              <div v-if="board.hidden">{{ $t('Off the list until you look at it') }}</div>
              <div v-for="(reason, index) in board.reports" :key="index" class="text-xs">{{ reason }}</div>
            </td>
            <td class="py-2 px-3 whitespace-nowrap space-x-2">
              <button v-if="board.hidden || board.reports.length" class="link" @click="post(`boards/${board.id}/keep`)">{{ board.hidden ? $t('Put back') : $t('Keep up') }}</button>
              <button v-if="board.cards" class="link" :disabled="taking" @click="snapshot([board])">{{ $t('Update snapshot') }}</button>
              <button v-if="!board.example" class="link" @click="withReason('remove', board)">{{ $t('Take down') }}</button>
              <button v-if="board.owner && !board.example" class="link" @click="ban(board.owner)">{{ $t('Ban owner') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <h3 class="text-base mt-6 mb-2">{{ $t('Shared boards to look at') }}</h3>
    <p class="text-sm text-gray-medium mb-3">{{ $t('Flagged by the automatic check, or reported. Allow lets the link work until the board changes. Opening one works while its link is off, for admins only.') }}</p>
    <p v-if="!shared.length" class="text-sm text-gray-medium">{{ $t('No shared boards to look at.') }}</p>
    <div v-else class="overflow-x-auto">
      <table class="w-full rounded-table text-sm">
        <thead>
          <tr>
            <th class="py-2 px-3 text-left">{{ $t('Board') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Owner') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Link') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Why') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="board in shared" :key="board.id">
            <td class="py-2 px-3"><a :href="board.url" target="_blank" rel="noopener" class="inline-flex items-center link-row">{{ board.name }}</a></td>
            <td class="py-2 px-3">{{ board.owner }}</td>
            <td class="py-2 px-3">{{ $t(STATES[board.state] || 'Works') }}</td>
            <td class="py-2 px-3">
              <div v-if="board.summary">{{ board.summary }}</div>
              <div v-for="(problem, index) in board.problems" :key="index" class="text-xs text-gray-medium">{{ problem.item }} "{{ problem.quote }}": {{ problem.why }}</div>
              <div v-for="(reason, index) in board.reports" :key="'report' + index" class="text-xs">{{ $t('Reported: :reason', { reason }) }}</div>
            </td>
            <td class="py-2 px-3 whitespace-nowrap space-x-2">
              <button class="link" @click="post(`boards/shared/${board.id}`, { allowed: true })">{{ $t('Allow') }}</button>
              <button v-if="board.state !== 'blocked'" class="link" @click="post(`boards/shared/${board.id}`, { allowed: false })">{{ $t('Turn off') }}</button>
              <button class="link" @click="copy(board, 'boards/shared')">{{ copied === 'boards/shared' + board.id ? $t('Copied') : $t('Copy for Claude') }}</button>
              <button v-if="board.owner" class="link" @click="ban(board.owner)">{{ $t('Ban owner') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <h3 class="text-base mt-6 mb-2">{{ $t('Banned from dashboards') }}</h3>
    <form class="flex flex-wrap gap-2 mb-3" @submit.prevent="ban(battletag)">
      <input v-model="battletag" type="text" :placeholder="$t('BattleTag with its number')" :aria-label="$t('BattleTag with its number')" class="text-black p-2 rounded grow" />
      <button type="submit" class="btn bg-teal hover:bg-lteal"><span class="btn-label">{{ $t('Ban') }}</span></button>
    </form>
    <p v-if="!banned.length" class="text-sm text-gray-medium">{{ $t('Nobody is banned.') }}</p>
    <div v-else class="overflow-x-auto">
      <table class="w-full rounded-table text-sm">
        <thead>
          <tr>
            <th class="py-2 px-3 text-left">{{ $t('Account') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Reason') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Banned on') }}</th>
            <th class="py-2 px-3 text-left">{{ $t('Actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="account in banned" :key="account.battletag">
            <td class="py-2 px-3">{{ account.battletag }}</td>
            <td class="py-2 px-3">{{ account.reason }}</td>
            <td class="py-2 px-3 whitespace-nowrap">{{ $formatDate(account.banned_at, { dateStyle: 'medium', timeStyle: 'short' }) }}</td>
            <td class="py-2 px-3"><button class="link" @click="post('boards/unban', { battletag: account.battletag })">{{ $t('Unban') }}</button></td>
          </tr>
        </tbody>
      </table>
    </div>
    </div>
  </api-admin-card>
</template>

<script>
// Why a shared board's link is off
const STATES = { flagged: 'Off: flagged', reported: 'Off: reported', blocked: 'Off: turned off by you' };

export default {
  name: 'ApiAdminBoards',
  data(){
    return {
      STATES,
      boards: [],
      live: [],
      shared: [],
      banned: [],
      battletag: '',
      loading: false,
      // The lists are in
      loaded: false,
      error: null,
      // The board just copied: its list and id
      copied: null,
      // The waiting board being checked
      checking: null,
      // Snapshots are being taken
      taking: false,
    }
  },
  computed: {
    withCards(){
      return this.live.filter(board => board.cards);
    },
  },
  mounted(){
    this.load();
  },
  methods: {
    show({ boards, live, shared, banned }){
      Object.assign(this, { boards, live, shared, banned, loaded: true });
    },
    async load(){
      this.loading = true;
      try {
        this.show((await this.$axios.get('/api/v1/admin/boards')).data);
      } catch(error) {
        this.error = this.$t('Could not load boards.');
      } finally {
        this.loading = false;
      }
    },
    // Every change answers with the lists as they are now
    async post(path, body){
      this.error = null;
      try {
        this.show((await this.$axios.post(`/api/v1/admin/${path}`, body)).data);
        return true;
      } catch(error) {
        this.error = error?.response?.data?.message || this.$t('That change was not saved.');
        return false;
      }
    },
    async approve(board){
      if(await this.post(`boards/${board.id}/approve`, { waiting_at: board.waiting_at })){
        await this.snapshot(this.withCards.filter(({ id }) => id === board.id));
      }
    },
    async snapshot(boards){
      this.taking = true;
      const failed = await this.$refs.snapshots.take(boards);
      this.taking = false;
      await this.load();
      if(failed.length){
        this.error = this.$t('No new snapshot of :names: a card didn\'t load. Try again in a minute.', { names: failed.join(', ') });
      }
    },
    async check(board){
      this.checking = board.id;
      await this.post(`boards/${board.id}/check`);
      this.checking = null;
    },
    // Reject a waiting board, or take a published one down
    withReason(action, board){
      const question = action === 'reject'
        ? this.$t('Why is :name being rejected? Its owner sees this.', { name: board.name })
        : this.$t('Why is :name being taken down? Its owner sees this.', { name: board.name });
      const reason = prompt(question);
      if(reason){
        this.post(`boards/${board.id}/${action}`, { reason, waiting_at: board.waiting_at });
      }
    },
    async ban(battletag){
      if(!battletag.trim()){
        return;
      }
      const reason = prompt(this.$t('Why is :battletag being banned from dashboards? They see this.', { battletag }));
      if(reason && await this.post('boards/ban', { battletag, reason })){
        this.battletag = '';
      }
    },
    async copy(board, list){
      this.error = null;
      try {
        const { data } = await this.$axios.get(`/api/v1/admin/${list}/${board.id}/text`);
        await navigator.clipboard.writeText(data.text);
        this.copied = list + board.id;
        setTimeout(() => { this.copied = null; }, 2000);
      } catch(error) {
        this.error = this.$t('Could not copy that board.');
      }
    },
  },
}
</script>
