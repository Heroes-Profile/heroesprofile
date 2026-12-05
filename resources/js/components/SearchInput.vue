<template>
  <!-- The site's search box: magnifying glass inside a field, styled as the redesign's search (surface-3, grey placeholder,
       a teal edge while typing or once filled). Use with v-model.
       collapsible (table headers): just the glass, placed before the column's name with a 0.5rem gap (gap-2). Clicked,
       it opens as plain text on the header (no field, edge or shadow), starting at the glass: the icon stays where it
       was and the typing starts where the name did, in the header's own size and weight, the name hidden meanwhile (app.css).
       Closes again when left empty. -->
  <span v-if="collapsible" :class="['search-input-collapsible relative inline-flex items-center', { 'is-open': isOpen }]">
    <!-- Stays put while open (the field appears beside it), so the icon never jumps -->
    <button type="button" :class="['search-input-glass relative z-[21] text-lteal px-1', { 'hover:text-white': !isOpen }]" :aria-label="$t(placeholder)" :title="$t(placeholder)" :tabindex="isOpen ? -1 : null" @click="expand">
      <basil-icon name="search" class="text-sm"></basil-icon>
    </button>
    <!-- Slid sideways (nudge) when it would stick out of the table's scroll area or the window -->
    <!-- The field starts 0.5rem past the glass (px-1 + 0.875rem + px-1 = 1.375rem), where the column's name starts -->
    <div v-if="isOpen" ref="box" v-bind="$attrs" class="absolute left-[1.875rem] top-1/2 -translate-y-1/2 z-20" :style="nudge ? { translate: nudge + 'px 0' } : null">
      <input
        ref="input"
        :value="modelValue"
        @input="$emit('update:modelValue', $event.target.value)"
        @blur="collapse"
        @keydown.esc="clear"
        type="text"
        :placeholder="$t(placeholder)"
        :aria-label="$t(placeholder)"
        :class="['w-full !bg-transparent text-white placeholder:text-subtext pl-0 pr-3 py-2 [font-size:inherit] [font-weight:inherit] normal-case focus:!shadow-none focus:outline-none']"
      />
    </div>
  </span>
  <!-- 38px, as tab-button and the pager, so a search box lines up beside them -->
  <div v-else v-bind="$attrs" class="relative">
    <basil-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-lteal text-sm pointer-events-none"></basil-icon>
    <input
      ref="input"
      :value="modelValue"
      @input="$emit('update:modelValue', $event.target.value)"
      @blur="collapse"
      @keydown.esc="clear"
      type="text"
      :placeholder="$t(placeholder)"
      :aria-label="$t(placeholder)"
      :class="['w-full min-h-[2.375rem] !bg-surface-3 text-white placeholder:text-subtext rounded pl-9 pr-3 py-2 text-sm normal-case font-normal focus:outline-none focus:ring-2 focus:ring-inset focus:ring-teal', { 'ring-2 ring-inset ring-teal': modelValue }]"
    />
  </div>
</template>

<script>
export default {
  name: 'SearchInput',
  // Width and spacing classes go on the open box, not the collapsed glass
  inheritAttrs: false,
  props: {
    modelValue: {
      type: String,
      default: '',
    },
    placeholder: {
      type: String,
      default: 'Search',
    },
    collapsible: Boolean,
  },
  emits: ['update:modelValue'],
  data() {
    return {
      open: false,
      nudge: 0,
    };
  },
  computed: {
    // The collapsible box stays open while it holds a search
    isOpen() {
      return this.open || !!this.modelValue;
    },
  },
  methods: {
    expand() {
      this.open = true;
      this.nudge = 0;
      this.$nextTick(() => {
        this.keepInView();
        this.$refs.input.focus();
      });
    },
    // Moves the open box back inside the nearest ancestor that clips sideways (a table's scroll box), or the window
    keepInView() {
      const box = this.$refs.box;
      if (!box) {
        return;
      }
      let bound = { left: 0, right: document.documentElement.clientWidth };
      for (let el = box.parentElement; el && el !== document.body; el = el.parentElement) {
        if (getComputedStyle(el).overflowX !== 'visible') {
          bound = el.getBoundingClientRect();
          break;
        }
      }
      const margin = 8;
      const rect = box.getBoundingClientRect();
      if (rect.left < bound.left + margin) {
        this.nudge = Math.round(bound.left + margin - rect.left);
      } else if (rect.right > bound.right - margin) {
        this.nudge = Math.round(bound.right - margin - rect.right);
      }
    },
    collapse() {
      if (this.collapsible && !this.modelValue) {
        this.open = false;
      }
    },
    clear() {
      this.$emit('update:modelValue', '');
      this.$refs.input.blur();
    },
  },
};
</script>
