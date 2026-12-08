<template>
  <!-- As the Figma's API Docs: one card holding a card per variable -->
  <section id="variables" class="bg-surface rounded-panel p-8 flex flex-col gap-5 scroll-mt-4">
    <h2 class="text-3xl leading-[1.17] font-bold">{{ $t('Variables') }}</h2>
    <p class="text-[max(1.0625rem,16px)] leading-[1.55] text-subtext max-w-[70ch]">
      {{ $t('What every parameter accepts, read from the same tables the validators check against. Values are case-sensitive and must match exactly; anything else is rejected with a 422 naming the parameter.') }}
    </p>

    <article
      v-for="variable in variables"
      :key="variable.name"
      :id="'variable-' + variable.name"
      class="bg-surface-1 rounded-control px-7 py-6 flex flex-col gap-3 scroll-mt-4"
    >
      <div class="flex flex-wrap items-center gap-3">
        <code class="font-mono font-medium text-[1.375rem] leading-[1.32] text-white">{{ variable.name }}</code>
        <span v-if="variable.also" class="bg-surface-3 rounded-md px-2.5 py-[0.1875rem] text-[max(0.8125rem,12px)] leading-[1.17] font-medium text-subtext">{{ $t('also :also', { also: variable.also }) }}</span>
      </div>

      <p class="text-sm leading-[1.55] text-quest">{{ $t(variable.used_by) }}</p>

      <div v-if="linkedFrom[variable.name]" class="flex flex-wrap gap-x-6 gap-y-2 text-sm leading-[1.55]">
        <a
          v-for="op in linkedFrom[variable.name]"
          :key="op.id"
          :href="'#' + op.id"
          class="link-text text-lteal hover:text-white"
        >{{ $t('← Back to :path', { path: op.path }) }}</a>
      </div>

      <!-- `quoted` words in the summary are values, shown as code -->
      <p class="text-[max(1.0625rem,16px)] leading-[1.55] text-subtext">
        <template v-for="(part, index) in codeParts($t(variable.summary))" :key="index"><code v-if="part.code" class="font-mono text-white">{{ part.text }}</code><template v-else>{{ part.text }}</template></template>
      </p>

      <!-- Paired values carry a meaning the value itself does not show: `1` is
           NA, `sl` is Storm League. Bare lists just need to be readable. -->
      <table v-if="variable.pairs" class="w-full rounded-table">
        <thead>
          <tr>
            <th class="py-2.5 px-5 text-left text-sm leading-[1.17] font-semibold">{{ $t('Pass') }}</th>
            <th class="py-2.5 px-5 text-left text-sm leading-[1.17] font-semibold">{{ $t('Means') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(label, value) in variable.pairs" :key="value">
            <td class="py-3.5 px-5 font-mono text-sm leading-[1.45] text-white">{{ value }}</td>
            <td class="py-3.5 px-5 text-[max(0.9375rem,14px)] leading-[1.45] text-subtext">{{ $t(label) }}</td>
          </tr>
        </tbody>
      </table>

      <div v-else class="flex flex-wrap gap-2 items-center">
        <code
          v-for="value in shown(variable)"
          :key="value"
          class="bg-surface-3 rounded-md px-2.5 py-[0.3125rem] font-mono text-sm leading-[1.32] text-white"
        >{{ value }}</code>

        <button
          v-if="variable.values.length > limit"
          class="px-2.5 py-[0.3125rem] text-sm leading-[1.32] font-medium text-lteal hover:text-white transition-colors"
          @click="toggle(variable.name)"
        >
          {{ expanded[variable.name] ? $t('show fewer') : $t('show all :count', { count: variable.values.length }) }}
        </button>
      </div>
    </article>
  </section>
</template>

<script>
/*
 * Every accepted value for every parameter, supplied by the server from the same
 * source the validation rules read. Nothing here is written by hand, so a new
 * hero or patch appears without anyone remembering to add it.
 */
export default {
  name: 'ApiVariables',
  props: {
    variables: {
      type: Array,
      default: () => [],
    },
    linkedFrom: {
      type: Object,
      default: () => ({}),
    },
  },
  data() {
    return {
      expanded: {},
      // Enough to show the shape of the list without a wall of 90 hero names.
      limit: 24,
    }
  },
  methods: {
    shown(variable) {
      const values = variable.values || [];

      return this.expanded[variable.name] ? values : values.slice(0, this.limit);
    },

    toggle(name) {
      this.expanded[name] = !this.expanded[name];
    },

    // "Either form works — `Storm League` or `sl`" as text and code pieces
    codeParts(text) {
      return String(text).split('`').map((piece, index) => ({ text: piece, code: index % 2 === 1 })).filter(part => part.text !== '');
    },
  },
}
</script>
