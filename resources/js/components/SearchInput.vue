<template>
  <!-- The site's search box: magnifying glass inside a field, styled as the redesign's search (surface-3, grey placeholder,
       a teal edge while typing or once filled). Use with v-model.
       The collapsible box is just text on the header: no field, edge or shadow, not even the site-wide focused-field border.
       collapsible: just the glass until clicked; closes again when left empty. The open box is laid over the
       header, anchored to the glass and reaching left, so a table column keeps its width while searching. -->
  <!-- align: 'center' or 'left' places the open box by the nearest positioned ancestor (the header cell's content),
       centred over it or along its left edge -->
  <span v-if="collapsible" :class="['search-input-collapsible inline-flex items-center', { relative: !align, 'is-open': isOpen }]">
    <button type="button" :class="['search-input-glass text-lteal hover:text-white px-1', { invisible: isOpen }]" :aria-label="$t(placeholder)" :title="$t(placeholder)" :tabindex="isOpen ? -1 : null" @click="expand">
      <basil-icon name="search" class="text-sm"></basil-icon>
    </button>
    <div v-if="isOpen" v-bind="$attrs" :class="['absolute top-1/2 -translate-y-1/2 z-20', align === 'center' ? 'left-1/2 -translate-x-1/2' : align === 'left' ? 'left-0' : 'right-0']">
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
        :class="['w-full !bg-transparent text-white placeholder:text-subtext pl-9 pr-3 py-2 text-sm normal-case font-normal focus:!shadow-none focus:outline-none']"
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
    // Collapsible only: 'center' or 'left' to open over a positioned ancestor rather than reaching left from the glass
    align: { type: String, default: null },
  },
  emits: ['update:modelValue'],
  data() {
    return {
      open: false,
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
      this.$nextTick(() => this.$refs.input.focus());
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
