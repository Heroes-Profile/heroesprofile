<template>
  <div class="bg-lighten p-6 mb-8">
    <div
      @click="toggle"
      class="flex items-center justify-between gap-3 cursor-pointer"
      :class="collapsed ? '' : (tight ? 'mb-1' : 'mb-4')"
    >
      <h2 class="text-lg">{{ title }}</h2>
      <button type="button" class="text-sm text-gray-medium underline" :aria-expanded="!collapsed" @click.stop="toggle">
        {{ collapsed ? $t('Show') : $t('Hide') }}
      </button>
    </div>

    <div v-show="!collapsed">
      <slot></slot>
    </div>
  </div>
</template>

<script>
const STORAGE_PREFIX = 'hp-admin-card:';

export default {
  name: 'ApiAdminCard',
  props: {
    title: String,
    // Remembers the card's state in this browser. Shared keys share state.
    storageKey: {
      type: String,
      required: true,
    },
    // Heading sits close to a description line rather than straight content.
    tight: Boolean,
    // Closed until this browser has opened it once.
    startCollapsed: Boolean,
  },
  emits: ['open'],
  data(){
    return {
      collapsed: this.startCollapsed,
    }
  },
  created(){
    try {
      const stored = localStorage.getItem(STORAGE_PREFIX + this.storageKey);

      if(stored !== null){
        this.collapsed = stored === '1';
      }
    } catch (error) {
      // Storage blocked; cards start as their default.
    }

    if(!this.collapsed){
      this.$emit('open');
    }
  },
  methods: {
    // Opened from elsewhere on the page (the console's notices)
    open(){
      if(this.collapsed) this.toggle();
    },
    toggle(){
      this.collapsed = !this.collapsed;

      if(!this.collapsed){
        this.$emit('open');
      }

      try {
        localStorage.setItem(STORAGE_PREFIX + this.storageKey, this.collapsed ? '1' : '0');
      } catch (error) {
        // As above.
      }
    },
  },
}
</script>
