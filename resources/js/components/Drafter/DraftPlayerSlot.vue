<template>
  <!-- One player on the Drafter: a name box, and under it what the name matched (the account, the accounts to choose
       from, or nothing). Choosing an account writes its BattleTag into the box -->
  <div class="flex flex-col gap-1 min-w-0 text-left">
    <label v-if="label" :for="inputId" class="text-2xs font-bold uppercase tracking-wider text-subtext px-1">{{ label }}</label>
    <div class="relative">
      <input :id="inputId" :value="modelValue" type="text" maxlength="19" autocomplete="off" spellcheck="false" :data-testid="testid" :placeholder="placeholder" :aria-label="label ? null : ariaLabel"
        :class="['h-10 w-full min-w-0 rounded-control bg-surface-1 border outline-none pl-3 pr-8 text-sm placeholder:text-subtext transition-colors focus:border-lteal', status.kind === 'selected' ? 'border-teal/60' : status.kind === 'duplicate' ? 'border-red/60' : 'border-transparent']"
        @input="$emit('update:modelValue', $event.target.value)">
      <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-xs pointer-events-none" aria-hidden="true">
        <i v-if="status.kind === 'pending'" class="fas fa-spinner fa-spin text-subtext"></i>
        <i v-else-if="status.kind === 'selected'" class="fas fa-check text-lteal"></i>
        <i v-else-if="status.kind === 'duplicate'" class="fas fa-xmark text-lred"></i>
        <i v-else-if="status.kind === 'unselected' || status.kind === 'none'" class="fas fa-question text-subtext"></i>
      </span>
    </div>
    <span v-if="status.kind === 'none'" class="text-xs text-subtext px-1">{{ $t('No recent Storm League record: counted as an average player.') }}</span>
    <div v-else-if="status.kind === 'selected' || status.kind === 'duplicate'" class="flex items-start gap-2 text-xs px-1 min-w-0" data-testid="player-account">
      <span class="flex-1 min-w-0 text-subtext">
        <span v-if="status.kind === 'duplicate'" class="block text-lred">{{ $t('Already in another slot:') }}</span>{{ detail(status.account) }}
      </span>
      <button type="button" class="shrink-0 text-lteal hover:underline" @click="$emit('choose', null)">{{ $t('Not them') }}</button>
    </div>
    <div v-else-if="status.kind === 'unselected'" class="flex flex-col gap-1 text-xs min-w-0">
      <span class="text-subtext px-1">{{ status.result.candidates.length > 1 ? $t('Which one?') : $t('Is this them?') }}</span>
      <div class="grid gap-1 [grid-template-columns:repeat(auto-fit,minmax(13rem,1fr))]">
      <button v-for="(account, k) in status.result.candidates" :key="k" type="button" data-testid="player-candidate"
        class="text-left rounded-control bg-surface-1 hover:bg-surface-3 border border-transparent hover:border-teal px-2.5 py-1.5 min-w-0 transition-colors" @click="$emit('choose', k)">
        <span class="block font-semibold truncate">{{ account.name }}#{{ account.discriminator }}</span>
        <span class="block text-subtext">{{ detail(account) }}</span>
      </button>
      </div>
    </div>
  </div>
</template>

<script>
let nextId = 0;

export default {
  name: 'DraftPlayerSlot',
  props: {
    modelValue: { type: String, default: '' },
    // lobby.ts SlotStatus
    status: { type: Object, required: true },
    // An account's context: region, rating, games and most played heroes
    detail: { type: Function, required: true },
    label: { type: String, default: null },
    ariaLabel: { type: String, default: null },
    placeholder: { type: String, default: null },
    testid: { type: String, default: null },
  },
  emits: ['update:modelValue', 'choose'],
  data() {
    return { inputId: 'draft-player-' + nextId++ };
  },
};
</script>
