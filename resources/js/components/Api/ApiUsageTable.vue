<template>
  <div>
    <template v-if="compact">
      <p v-if="!activeRows.length" class="text-sm text-subtext mb-3">
        {{ $t('No calls have counted against your quota in the current window.') }}
      </p>

      <table v-else class="w-full rounded-table mb-3">
        <thead>
          <tr>
            <th class="py-2 px-3 text-left text-sm">{{ $t('Endpoint') }}</th>
            <th class="py-2 px-3 text-left text-sm">{{ $t('Calls Used') }}</th>
            <th class="py-2 px-3 text-left text-sm">{{ $t('Calls Left') }}</th>
            <th class="py-2 px-3 text-left text-sm">{{ $t('Calls Reset') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in activeRows" :key="row.endpoint">
            <td class="py-2 px-3">{{ row.name }}</td>
            <td class="py-2 px-3">{{ format(row.used) }}</td>
            <td class="py-2 px-3">{{ format(row.remaining) }}</td>
            <td class="py-2 px-3">{{ $formatDate(row.resets_at, { dateStyle: 'medium', timeStyle: 'short' }) }}</td>
          </tr>
        </tbody>
      </table>

      <div v-if="showCost && totals.cost > 0" class="mb-3">
        <p class="text-sm text-subtext">
          {{ $t('Served :bytes this window, costing roughly', { bytes: formatBytes(totals.bytes) }) }}
          <span class="text-lteal">{{ formatCost(totals.cost) }}</span> {{ $t('to deliver.') }}
        </p>

        <p class="text-xs text-subtext mt-1">
          <span class="text-lteal">{{ $t('Beta') }}</span> {{ $t('— cost reporting is new and may not be accurate. It is a rough guide to what your usage costs us to serve, not a bill, and nothing is charged against it.') }}
        </p>
      </div>

      <a href="/Api/Account/Billing" class="text-sm link hover:text-lteal">
        {{ $t('View every endpoint limit') }}
      </a>
    </template>

    <template v-else>
      <p v-if="!usage.length" class="text-sm text-subtext">
        {{ $t('No endpoints are registered yet.') }}
      </p>

      <div v-if="showCost && totals.cost > 0" class="bg-surface-1 rounded-control p-4 mb-6">
        <div class="flex flex-wrap gap-x-8 gap-y-2 mb-2">
          <div>
            <div class="text-xs text-subtext">{{ $t('Data Transferred') }}</div>
            <div class="text-lteal">{{ formatBytes(totals.bytes) }}</div>
          </div>
          <div>
            <div class="text-xs text-subtext">{{ $t('Server Time') }}</div>
            <div class="text-lteal">{{ formatDuration(totals.computeMs) }}</div>
          </div>
          <div>
            <div class="text-xs text-subtext">{{ $t('Database Time') }}</div>
            <div class="text-lteal">{{ formatDuration(totals.dbMs) }}</div>
          </div>
          <div>
            <div class="text-xs text-subtext">{{ $t('Estimated Cost') }}</div>
            <div class="text-lteal">{{ formatCost(totals.cost) }}</div>
          </div>
        </div>

        <p class="text-xs text-subtext">
          <span class="text-lteal">{{ $t('Beta') }}</span> {{ $t('— cost reporting is new and may not be accurate. Across the current window, and a generous estimate at that: server time is counted per request, but requests share a container, so the real figure is lower. Database time is what your queries held our database for, including queries that ran in the background after a') }} <code>202</code>{{ $t('. A guide to what the usage costs to serve, not a bill.') }}
        </p>
      </div>

      <search-input v-if="usage.length" v-model="search" placeholder="Filter endpoints" class="w-full sm:w-[20rem] mb-4"></search-input>

      <div v-for="group in filteredUsage" :key="group.title" class="mb-6">
        <h3 class="text-lteal mb-2">{{ $t(group.title) }}</h3>

        <!-- Fixed columns so every group's table lines up, whatever its endpoint names -->
        <table class="w-full rounded-table table-fixed">
          <colgroup>
            <col class="w-[30%]">
            <col v-for="n in (showCost ? 5 : 4)" :key="n">
          </colgroup>
          <thead>
            <tr>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Name') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Calls Used') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Calls Left') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Available Calls') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Calls Reset') }}</th>
              <th v-if="showCost" class="py-2 px-3 text-left text-sm">{{ $t('Cost') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in group.endpoints" :key="row.endpoint" :class="{ 'text-subtext': !row.included }">
              <!-- Long names wrap after a slash -->
              <td class="py-2 px-3 break-words"><template v-for="(part, i) in row.name.split('/')" :key="i"><template v-if="i">/<wbr></template>{{ part }}</template></td>

              <template v-if="row.included">
                <td class="py-2 px-3">{{ format(row.used) }}</td>
                <td class="py-2 px-3">{{ format(row.remaining) }}</td>
                <td class="py-2 px-3">{{ format(row.limit) }}</td>
                <td class="py-2 px-3">{{ row.resets_at || $t('Not started') }}</td>
                <td v-if="showCost" class="py-2 px-3">{{ row.cost_usd > 0 ? formatCost(row.cost_usd) : '—' }}</td>
              </template>

              <td v-else class="py-2 px-3" :colspan="showCost ? 5 : 4">{{ $t('Not included in your plan') }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>

<script>
import { formatNumber, formatBytes, formatDuration, formatCost } from '../../utils/apiFormat';

export default {
  name: 'ApiUsageTable',
  components: {
  },
  props: {
    usage: {
      type: Array,
      default: () => [],
    },
    // Cost, egress and server time are for the admin console only.
    showCost: {
      type: Boolean,
      default: false,
    },
    // Short list of what has actually been used, for the account page.
    compact: {
      type: Boolean,
      default: false,
    },
  },
  data(){
    return {
      search: '',
    };
  },
  computed: {
    // Groups keep only the endpoints whose name or path matches the filter
    filteredUsage(){
      const term = this.search.trim().toLowerCase();
      if (!term) return this.usage;
      return this.usage
        .map(group => ({ ...group, endpoints: group.endpoints.filter(row => (row.name + ' ' + row.endpoint).toLowerCase().includes(term)) }))
        .filter(group => group.endpoints.length);
    },
    activeRows(){
      return this.usage
        .flatMap(group => group.endpoints)
        .filter(row => row.used > 0)
        .sort((a, b) => b.used - a.used)
        .slice(0, 5);
    },
    // Every row, not just the five the compact view lists, so the figure means the
    // window rather than the busiest handful of it.
    totals(){
      return this.usage
        .flatMap(group => group.endpoints)
        .reduce((carry, row) => ({
          bytes: carry.bytes + (row.egress_bytes || 0),
          computeMs: carry.computeMs + (row.compute_ms || 0),
          dbMs: carry.dbMs + (row.db_ms || 0),
          cost: carry.cost + (row.cost_usd || 0),
        }), { bytes: 0, computeMs: 0, dbMs: 0, cost: 0 });
    },
  },
  methods: {
    format: formatNumber,
    formatBytes,
    formatDuration,
    formatCost,
  },
}
</script>
