<template>
  <!-- Which changes to email about: kinds (keepachangelog.com) and whether only breaking ones. Use with v-model. -->
  <div class="flex flex-col gap-2 text-sm">
    <div class="flex flex-wrap gap-x-5 gap-y-2">
      <label v-for="type in types" :key="type" class="flex items-center gap-2">
        <input type="checkbox" :checked="modelValue.types.includes(type)" @change="toggleType(type, $event.target.checked)" />
        {{ $t(typeLabels[type]) }}
      </label>
    </div>
    <label class="flex items-center gap-2">
      <input type="checkbox" :checked="modelValue.breaking_only" @change="$emit('update:modelValue', { ...modelValue, breaking_only: $event.target.checked })" />
      {{ $t('Only breaking changes') }}
    </label>
  </div>
</template>

<script>
export const TYPE_LABELS = {
  added: 'Added',
  changed: 'Changed',
  deprecated: 'Deprecated',
  removed: 'Removed',
  fixed: 'Fixed',
  security: 'Security',
};

export default {
  name: 'ApiChangeFilter',
  props: {
    modelValue: {
      type: Object,
      required: true,
    },
    types: {
      type: Array,
      default: () => Object.keys(TYPE_LABELS),
    },
  },
  emits: ['update:modelValue'],
  data() {
    return {
      typeLabels: TYPE_LABELS,
    };
  },
  methods: {
    toggleType(type, on) {
      const picked = on ? [...this.modelValue.types, type] : this.modelValue.types.filter(t => t !== type);
      // Kept in the list's order
      this.$emit('update:modelValue', { ...this.modelValue, types: this.types.filter(t => picked.includes(t)) });
    },
  },
}
</script>
