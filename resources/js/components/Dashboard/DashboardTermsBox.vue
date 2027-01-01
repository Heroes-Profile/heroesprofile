<template>
  <!-- Agreeing to the Board Terms, before the first share or publish. Use with v-model -->
  <label class="flex items-start gap-2 text-sm cursor-pointer">
    <input type="checkbox" class="form-checkbox mt-0.5" :checked="modelValue" @change="$emit('update:modelValue', $event.target.checked)">
    <span>{{ $t('I agree to the Board Terms. Breaking them can get my account banned from dashboards.') }} <a class="link-text" href="/Dashboard/Terms" target="_blank" rel="noopener">{{ $t('Read the Board Terms') }}</a></span>
  </label>
</template>

<script>
export default {
  name: 'DashboardTermsBox',
  props: {
    modelValue: Boolean,
  },
  emits: ['update:modelValue'],
};
</script>
