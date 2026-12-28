<template>
  <div>
    <!-- On the cards' column, so the title starts where they do -->
    <div class="max-w-[100rem] mx-auto">
      <page-heading :subheading="infoText" heading="Database"></page-heading>
    </div>

    <div class="mx-auto max-w-[100rem] p-4 md:px-8">
      <a href="/Api/Admin" class="link-back mb-4 inline-block">{{ $t('Admin') }}</a>

      <div class="flex flex-wrap items-center gap-3 mb-6 text-sm">
        <span class="text-gray-medium">{{ $t('History') }}</span>
        <button
          v-for="(label, key) in ranges"
          :key="key"
          type="button"
          class="py-1 px-3 rounded bg-lighten"
          :class="{ '!bg-teal text-white': range === key }"
          @click="setRange(key)"
        >{{ label }}</button>

        <label class="flex items-center gap-2 ml-4 cursor-pointer">
          <input type="checkbox" v-model="autoRefresh" />
          {{ $t('Refresh live data every 15 seconds') }}
        </label>
        <span v-if="updatedAt" class="text-gray-medium">{{ $t('Updated :time', { time: updatedAt }) }}</span>
      </div>

      <div v-if="notice" class="bg-teal p-3 mb-4">{{ notice }}</div>

      <!-- VM -->
      <api-admin-card :title="$t('Virtual Machine')" storage-key="db-vm">
        <div v-if="errors.vm" class="bg-red p-3 mb-4">{{ errors.vm }}</div>
        <div v-if="vm" class="flex flex-wrap gap-6 text-sm mb-6">
          <div>
            <div class="text-2xl" :class="{ 'text-red': vm.cpu_busy > 90 }">{{ percent(vm.cpu_busy) }}</div>
            <div class="text-gray-medium">{{ $t('CPU busy (:cores cores)', { cores: vm.cpu_cores }) }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ percent(vm.cpu_iowait) }}</div>
            <div class="text-gray-medium">{{ $t('CPU waiting on disk') }}</div>
          </div>
          <div>
            <div class="text-2xl" :class="{ 'text-red': vm.load[0] > vm.cpu_cores }">{{ vm.load.map(v => decimal(v)).join(' / ') }}</div>
            <div class="text-gray-medium">{{ $t('Load 1 / 5 / 15 min') }}</div>
          </div>
          <div>
            <div class="text-2xl" :class="{ 'text-red': vm.memory_used / vm.memory_total > 0.9 }">{{ formatBytes(vm.memory_used) }} / {{ formatBytes(vm.memory_total) }}</div>
            <div class="text-gray-medium">{{ $t('Memory used (analyticaldb :ch)', { ch: formatBytes(vm.analyticaldb_resident) }) }}</div>
          </div>
          <div>
            <div class="text-2xl" :class="{ 'text-red': vm.disk_used / vm.disk_total > 0.85 }">{{ formatBytes(vm.disk_used) }} / {{ formatBytes(vm.disk_total) }}</div>
            <div class="text-gray-medium">{{ $t(':free free on disk', { free: formatBytes(vm.disk_available) }) }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ megabytes(vm.net_rx) }} / {{ megabytes(vm.net_tx) }}</div>
            <div class="text-gray-medium">{{ $t('Network in / out, MB/s') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ megabytes(vm.disk_read) }} / {{ megabytes(vm.disk_write) }}</div>
            <div class="text-gray-medium">{{ $t('Disk read / write, MB/s') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ days(vm.os_uptime) }}</div>
            <div class="text-gray-medium">{{ $t('Up') }}</div>
          </div>
        </div>
        <p v-else-if="!errors.vm" class="text-sm text-gray-medium mb-4">{{ $t('Loading.') }}</p>

        <div v-if="errors.history" class="bg-red p-3 mb-4">{{ errors.history }}</div>
        <div v-if="history" class="grid grid-cols-1 xl:grid-cols-2 gap-6">
          <multi-series-chart :key="'cpu' + range" title="CPU" format="percent" :min="0" :max="100" :labels="labels" :series="[
            { label: 'Busy', data: history.vm.cpu_busy, color: 'teal' },
            { label: 'Waiting on disk', data: history.vm.cpu_iowait, color: 'yellow' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'mem' + range" title="Memory and disk used" format="percent" :min="0" :max="100" :labels="labels" :series="[
            { label: 'Memory', data: history.vm.memory_used, color: 'blue' },
            { label: 'Disk', data: history.vm.disk_used, color: 'yellow' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'load' + range" title="Load average (1 minute)" :labels="labels" :reference="vm ? vm.cpu_cores : null" referenceLabel="CPU cores" :series="[
            { label: 'Load', data: history.vm.load1, color: 'teal' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'net' + range" title="Network and disk, MB/s" :labels="labels" :series="[
            { label: 'Network in', data: scale(history.vm.net_rx, 1e6), color: 'teal' },
            { label: 'Network out', data: scale(history.vm.net_tx, 1e6), color: 'blue' },
            { label: 'Disk read', data: scale(history.vm.disk_read, 1e6), color: 'yellow' },
            { label: 'Disk write', data: scale(history.vm.disk_write, 1e6), color: 'red' },
          ]"></multi-series-chart>
        </div>
      </api-admin-card>

      <!-- analyticaldb -->
      <api-admin-card :title="$t('analyticaldb')" storage-key="db-analyticaldb">
        <div v-if="errors.analyticaldb" class="bg-red p-3 mb-4">{{ errors.analyticaldb }}</div>
        <div v-if="analyticaldb" class="flex flex-wrap gap-6 text-sm mb-6">
          <div>
            <div class="text-2xl">{{ analyticaldb.version }}</div>
            <div class="text-gray-medium">{{ $t('Up :time', { time: days(analyticaldb.uptime) }) }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ formatNumber(analyticaldb.metrics.Query || 0) }}</div>
            <div class="text-gray-medium">{{ $t('Running queries (max :max)', { max: analyticaldb.settings.max_concurrent_queries || '-' }) }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ formatNumber(chConnections) }}</div>
            <div class="text-gray-medium">{{ $t('Open connections') }}</div>
          </div>
          <div>
            <div class="text-2xl" :class="{ 'text-red': chMemoryCap && analyticaldb.metrics.MemoryTracking / chMemoryCap > 0.9 }">
              {{ formatBytes(analyticaldb.metrics.MemoryTracking) }}<template v-if="chMemoryCap"> / {{ formatBytes(chMemoryCap) }}</template>
            </div>
            <div class="text-gray-medium">{{ $t('Memory in use / server cap') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ formatNumber((analyticaldb.metrics.Merge || 0) + (analyticaldb.metrics.PartMutation || 0)) }}</div>
            <div class="text-gray-medium">{{ $t('Merges and mutations running') }}</div>
          </div>
        </div>
        <p v-else-if="!errors.analyticaldb" class="text-sm text-gray-medium mb-4">{{ $t('Loading.') }}</p>

        <div v-if="history" class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-6">
          <multi-series-chart :key="'chload' + range" title="Query load (average queries running)" :labels="labels" :series="[
            { label: 'Average', data: history.analyticaldb.query_load, color: 'teal' },
            { label: 'Peak running', data: history.analyticaldb.running_max, color: 'gray', dashed: true },
          ]"></multi-series-chart>
          <multi-series-chart :key="'chqps' + range" title="Queries" :labels="labels" yLabel="Per second" y2Label="Failed per minute" :series="[
            { label: 'Queries per second', data: history.analyticaldb.qps, color: 'teal' },
            { label: 'Failed per minute', data: history.analyticaldb.failed_per_minute, color: 'red', axis: 'right' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'chmem' + range" title="Memory in use, GB" :labels="labels" :reference="chMemoryCap ? chMemoryCap / 1e9 : null" referenceLabel="Server cap" :series="[
            { label: 'Memory', data: scale(history.analyticaldb.memory, 1e9), color: 'blue' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'chconn' + range" title="Connections, merges and rows read" :labels="labels" y2Label="Million rows read per second" :series="[
            { label: 'Connections', data: history.analyticaldb.connections, color: 'teal' },
            { label: 'Merges', data: history.analyticaldb.merges, color: 'yellow' },
            { label: 'Rows read (M/s)', data: scale(history.analyticaldb.rows_per_second, 1e6), color: 'gray', axis: 'right' },
          ]"></multi-series-chart>
        </div>

        <template v-if="analyticaldb">
          <h3 class="text-base mb-2">{{ $t('Running Now') }}</h3>
          <p v-if="!analyticaldb.processes.length" class="text-sm text-gray-medium mb-6">{{ $t('Nothing running.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('User') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Running for') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Rows read') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Memory') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Query') }}</th>
                  <th class="py-2 px-3"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in analyticaldb.processes" :key="row.query_id">
                  <td class="py-2 px-3">{{ row.user }}<div class="text-xs text-gray-medium">{{ row.address }}</div></td>
                  <td class="py-2 px-3" :class="{ 'text-red': row.elapsed > 30 }">{{ formatDuration(row.elapsed * 1000) }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.read_rows) }}<div class="text-xs text-gray-medium">{{ formatBytes(row.read_bytes) }}</div></td>
                  <td class="py-2 px-3">{{ formatBytes(row.memory_usage) }}</td>
                  <td class="py-2 px-3"><div class="font-mono text-xs break-all line-clamp-4" :title="row.query">{{ row.query }}</div></td>
                  <td class="py-2 px-3">
                    <custom-button @click="killAnalyticalDb(row)" :text="'Kill'" :alt="'Kill this query'" :size="'small'" :ignoreclick="true"></custom-button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>

        <div v-if="errors.queries" class="bg-red p-3 mb-4">{{ errors.queries }}</div>
        <template v-if="queries">
          <h3 class="text-base mb-2">{{ $t('Heaviest Queries, :range', { range: ranges[range] }) }}</h3>
          <p class="text-sm text-gray-medium mb-2">{{ $t('Grouped by query shape, by total time. This page\'s own queries are left out.') }}</p>
          <p v-if="!queries.top.length" class="text-sm text-gray-medium mb-6">{{ $t('None.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Query') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Calls') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Total') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Average') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Longest') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Rows read') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Peak memory') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Failed') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in queries.top" :key="row.hash">
                  <td class="py-2 px-3"><div class="font-mono text-xs break-all line-clamp-4" :title="row.query">{{ row.query }}</div></td>
                  <td class="py-2 px-3">{{ formatNumber(row.calls) }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.total_ms) }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.avg_ms) }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.max_ms) }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.read_rows) }}</td>
                  <td class="py-2 px-3">{{ formatBytes(row.peak_memory) }}</td>
                  <td class="py-2 px-3" :class="{ 'text-red': row.failures > 0 }">{{ formatNumber(row.failures) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <h3 class="text-base mb-2">{{ $t('Slowest Queries, :range', { range: ranges[range] }) }}</h3>
          <p v-if="!queries.slowest.length" class="text-sm text-gray-medium mb-6">{{ $t('None.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Finished') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('User') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Time') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Rows read') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Memory') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Query') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in queries.slowest" :key="row.query_id">
                  <td class="py-2 px-3 whitespace-nowrap">{{ row.event_time }}</td>
                  <td class="py-2 px-3">{{ row.user }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.query_duration_ms) }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.read_rows) }}<div class="text-xs text-gray-medium">{{ formatBytes(row.read_bytes) }}</div></td>
                  <td class="py-2 px-3">{{ formatBytes(row.memory_usage) }}</td>
                  <td class="py-2 px-3"><div class="font-mono text-xs break-all line-clamp-4" :title="row.query">{{ row.query }}</div></td>
                </tr>
              </tbody>
            </table>
          </div>

          <h3 class="text-base mb-2">{{ $t('Stopped by Caps, :range', { range: ranges[range] }) }}</h3>
          <p v-if="!queries.caps || !queries.caps.length" class="text-sm text-gray-medium mb-6">{{ $t('None.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Cap') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('User') }}</th>
                  <th class="py-2 px-3 text-right text-sm">{{ $t('Stopped') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Last') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Example query') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in queries.caps" :key="row.code + row.user">
                  <td class="py-2 px-3">{{ row.cap }}</td>
                  <td class="py-2 px-3">{{ row.user }}</td>
                  <td class="py-2 px-3 text-right">{{ formatNumber(row.stopped) }}</td>
                  <td class="py-2 px-3 whitespace-nowrap">{{ row.last_at }}</td>
                  <td class="py-2 px-3"><div class="font-mono text-xs break-all line-clamp-4" :title="row.query">{{ row.query }}</div></td>
                </tr>
              </tbody>
            </table>
          </div>

          <h3 class="text-base mb-2">{{ $t('Failed Queries, :range', { range: ranges[range] }) }}</h3>
          <p v-if="!queries.failed.length" class="text-sm text-gray-medium mb-6">{{ $t('None.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('At') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('User') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Error') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Query') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in queries.failed" :key="row.query_id">
                  <td class="py-2 px-3 whitespace-nowrap">{{ row.event_time }}</td>
                  <td class="py-2 px-3">{{ row.user }}</td>
                  <td class="py-2 px-3"><div class="text-xs break-all line-clamp-4" :title="row.exception">{{ row.exception }}</div></td>
                  <td class="py-2 px-3"><div class="font-mono text-xs break-all line-clamp-4" :title="row.query">{{ row.query }}</div></td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>

        <template v-if="analyticaldb">
          <h3 class="text-base mb-2">{{ $t('Merges and Mutations') }}</h3>
          <p v-if="!analyticaldb.merges.length && !analyticaldb.mutations.length" class="text-sm text-gray-medium mb-6">{{ $t('None running.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Table') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Kind') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Progress') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Detail') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, index) in analyticaldb.merges" :key="'m' + index">
                  <td class="py-2 px-3">{{ row.database }}.{{ row.table }}</td>
                  <td class="py-2 px-3">{{ Number(row.is_mutation) ? $t('Mutation') : $t('Merge') }}</td>
                  <td class="py-2 px-3">{{ percent(row.progress * 100) }}, {{ formatDuration(row.elapsed * 1000) }}</td>
                  <td class="py-2 px-3">{{ $t(':parts parts, :size, :memory memory', { parts: row.num_parts, size: formatBytes(row.total_size_bytes_compressed), memory: formatBytes(row.memory_usage) }) }}</td>
                </tr>
                <tr v-for="row in analyticaldb.mutations" :key="row.database + row.table + row.mutation_id">
                  <td class="py-2 px-3">{{ row.database }}.{{ row.table }}</td>
                  <td class="py-2 px-3">{{ $t('Mutation waiting') }}</td>
                  <td class="py-2 px-3">{{ $t(':parts parts to do, since :at', { parts: row.parts_to_do, at: row.create_time }) }}</td>
                  <td class="py-2 px-3">
                    <div class="font-mono text-xs break-all line-clamp-4" :title="row.command">{{ row.command }}</div>
                    <div v-if="row.latest_fail_reason" class="text-xs text-red break-all">{{ row.latest_fail_reason }}</div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <h3 class="text-base mb-2">{{ $t('Tables') }}</h3>
          <p class="text-sm text-gray-medium mb-2">{{ $t('The 50 largest on disk. More than 300 parts in one partition slows inserts down.') }}</p>
          <div class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Table') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Rows') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('On disk') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Uncompressed') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Ratio') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Parts') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Most in a partition') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in analyticaldb.tables" :key="row.database + '.' + row.table">
                  <td class="py-2 px-3">{{ row.database }}.{{ row.table }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.rows) }}</td>
                  <td class="py-2 px-3">{{ formatBytes(row.bytes_on_disk) }}</td>
                  <td class="py-2 px-3">{{ formatBytes(row.uncompressed) }}</td>
                  <td class="py-2 px-3">{{ Number(row.compressed) ? decimal(row.uncompressed / row.compressed) + 'x' : '-' }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.parts) }}</td>
                  <td class="py-2 px-3" :class="{ 'text-red': row.max_partition_parts > 300 }">{{ formatNumber(row.max_partition_parts) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <h3 class="text-base mb-2">{{ $t('Errors, :range', { range: ranges[range] }) }}</h3>
          <p v-if="!analyticaldb.errors.length" class="text-sm text-gray-medium">{{ $t('None.') }}</p>
          <div v-else class="overflow-x-auto">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Error') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Since start') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Last') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Last message') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in analyticaldb.errors" :key="row.name + row.code">
                  <td class="py-2 px-3">{{ row.name }} ({{ row.code }})</td>
                  <td class="py-2 px-3">{{ formatNumber(row.value) }}</td>
                  <td class="py-2 px-3 whitespace-nowrap">{{ row.last_error_time }}</td>
                  <td class="py-2 px-3"><div class="text-xs break-all line-clamp-4" :title="row.last_error_message">{{ row.last_error_message }}</div></td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </api-admin-card>

      <!-- MySQL -->
      <api-admin-card :title="$t('MySQL')" storage-key="db-mysql">
        <div v-if="errors.mysql" class="bg-red p-3 mb-4">{{ errors.mysql }}</div>
        <div v-if="mysql" class="flex flex-wrap gap-6 text-sm mb-6">
          <div>
            <div class="text-2xl">{{ mysql.variables.version }}</div>
            <div class="text-gray-medium">{{ $t('Up :time', { time: days(mysql.status.Uptime) }) }}</div>
          </div>
          <div>
            <div class="text-2xl" :class="{ 'text-red': mysql.status.Threads_connected / mysql.variables.max_connections > 0.8 }">{{ formatNumber(mysql.status.Threads_connected) }} / {{ formatNumber(mysql.variables.max_connections) }}</div>
            <div class="text-gray-medium">{{ $t('Connections (peak :peak)', { peak: formatNumber(mysql.status.Max_used_connections) }) }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ formatNumber(mysql.status.Threads_running) }}</div>
            <div class="text-gray-medium">{{ $t('Running now') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ formatBytes(bufferPoolUsed) }} / {{ formatBytes(mysql.variables.innodb_buffer_pool_size) }}</div>
            <div class="text-gray-medium">{{ $t('Buffer pool used') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ percent(bufferPoolHit) }}</div>
            <div class="text-gray-medium">{{ $t('Buffer pool hit rate since start') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ formatNumber(mysql.status.Slow_queries) }}</div>
            <div class="text-gray-medium">{{ $t('Slow queries since start (over :s s)', { s: decimal(mysql.variables.long_query_time) }) }}</div>
          </div>
          <div>
            <div class="text-2xl" :class="{ 'text-red': Number(mysql.status.Innodb_row_lock_current_waits) > 0 }">{{ formatNumber(mysql.status.Innodb_row_lock_current_waits) }}</div>
            <div class="text-gray-medium">{{ $t('Waiting on row locks') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ Number(mysql.variables.max_execution_time) ? formatDuration(mysql.variables.max_execution_time) : $t('None') }}</div>
            <div class="text-gray-medium">{{ $t('Statement time limit') }}</div>
          </div>
        </div>
        <p v-else-if="!errors.mysql" class="text-sm text-gray-medium mb-4">{{ $t('Loading.') }}</p>

        <div v-if="errors.mysqlHistory" class="bg-red p-3 mb-4">{{ errors.mysqlHistory }}</div>
        <div v-if="mysqlHistory" class="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-6">
          <multi-series-chart :key="'myload' + range" title="Query load (average statements running)" :labels="mysqlLabels" :series="[
            { label: 'Average', data: mysqlHistory.series.query_load, color: 'teal' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'myqps' + range" title="Queries" :labels="mysqlLabels" yLabel="Per second" y2Label="Slow per minute" :series="[
            { label: 'Queries per second', data: mysqlHistory.series.qps, color: 'teal' },
            { label: 'Slow per minute', data: mysqlHistory.series.slow_per_minute, color: 'red', axis: 'right' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'myconn' + range" title="Connections" :labels="mysqlLabels" :reference="mysql ? Number(mysql.variables.max_connections) : null" referenceLabel="Limit" :series="[
            { label: 'Connected', data: mysqlHistory.series.Threads_connected, color: 'teal' },
            { label: 'Running', data: mysqlHistory.series.Threads_running, color: 'yellow' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'myusers' + range" title="Connections by user (busiest at peak)" :labels="mysqlLabels" :series="mysqlHistory.connections_by_user.map((s, i) => ({ label: s.user, data: s.data, color: seriesColors[i % seriesColors.length] }))"></multi-series-chart>
          <multi-series-chart :key="'myrows' + range" title="InnoDB rows per second" :labels="mysqlLabels" y2Label="Written" :series="[
            { label: 'Read', data: mysqlHistory.series.rows_read, color: 'teal' },
            { label: 'Written', data: mysqlHistory.series.rows_written, color: 'yellow', axis: 'right' },
          ]"></multi-series-chart>
          <multi-series-chart :key="'mybp' + range" title="Buffer pool and locks" format="percent" yLabel="Hit rate" y2Label="Per minute" :labels="mysqlLabels" :series="[
            { label: 'Buffer pool hit rate', data: mysqlHistory.series.buffer_pool_hit, color: 'blue' },
            { label: 'Row lock waits', data: mysqlHistory.series.lock_waits_per_minute, color: 'red', axis: 'right' },
            { label: 'Failed logins', data: mysqlHistory.series.aborted_connects_per_minute, color: 'gray', axis: 'right' },
          ]"></multi-series-chart>
        </div>

        <template v-if="mysql">
          <h3 class="text-base mb-2">{{ $t('Stopped by Caps, Since MySQL Started') }}</h3>
          <p v-if="!mysql.caps || !mysql.caps.length" class="text-sm text-gray-medium mb-6">{{ $t('None.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('User') }}</th>
                  <th class="py-2 px-3 text-right text-sm">{{ $t('Over the time limit') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Last') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in mysql.caps" :key="row.user">
                  <td class="py-2 px-3">{{ row.user }}</td>
                  <td class="py-2 px-3 text-right">{{ formatNumber(row.stopped) }}</td>
                  <td class="py-2 px-3 whitespace-nowrap">{{ row.last_at }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <h3 class="text-base mb-2">{{ $t('Open Connections') }}</h3>
          <div class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('User') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('From') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Connections') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Running') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in mysql.connections" :key="row.user + '@' + row.host">
                  <td class="py-2 px-3">{{ row.user || '-' }}</td>
                  <td class="py-2 px-3">{{ row.host || '-' }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.connections) }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.active) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <h3 class="text-base mb-2">{{ $t('Running Now') }}</h3>
          <p v-if="!mysql.processes.length" class="text-sm text-gray-medium mb-6">{{ $t('Nothing running.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('User') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Database') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Running for') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('State') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Statement') }}</th>
                  <th class="py-2 px-3"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in mysql.processes" :key="row.id">
                  <td class="py-2 px-3">{{ row.user }}<div class="text-xs text-gray-medium">{{ row.host }}</div></td>
                  <td class="py-2 px-3">{{ row.db || '-' }}</td>
                  <td class="py-2 px-3" :class="{ 'text-red': row.time > 30 }">{{ formatDuration(row.time * 1000) }}</td>
                  <td class="py-2 px-3">{{ row.command }}<div class="text-xs text-gray-medium">{{ row.state }}</div></td>
                  <td class="py-2 px-3"><div class="font-mono text-xs break-all line-clamp-4" :title="row.info">{{ row.info }}</div></td>
                  <td class="py-2 px-3">
                    <custom-button v-if="row.command === 'Query'" @click="killMySql(row)" :text="'Kill'" :alt="'Kill this statement'" :size="'small'" :ignoreclick="true"></custom-button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>

        <template v-if="mysqlHistory">
          <h3 class="text-base mb-2">{{ $t('Heaviest Statements, :range', { range: ranges[range] }) }}</h3>
          <p class="text-sm text-gray-medium mb-2">{{ $t('From the minute samples of the 100 heaviest statement shapes, by total time.') }}</p>
          <p v-if="!mysqlHistory.statements.length" class="text-sm text-gray-medium mb-6">{{ $t('None.') }}</p>
          <div v-else class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Statement') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Calls') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Total') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Average') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Rows examined') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Rows sent') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('No index') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Errors') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in mysqlHistory.statements" :key="row.schema_name + row.digest">
                  <td class="py-2 px-3">
                    <div class="font-mono text-xs break-all line-clamp-4" :title="row.digest_text">{{ row.digest_text }}</div>
                    <div class="text-xs text-gray-medium">{{ row.schema_name }}</div>
                  </td>
                  <td class="py-2 px-3">{{ formatNumber(row.calls) }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.total_seconds * 1000) }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.total_seconds * 1000 / row.calls) }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.rows_examined) }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.rows_sent) }}</td>
                  <td class="py-2 px-3" :class="{ 'text-red': row.no_index_used > 0 }">{{ formatNumber(row.no_index_used) }}</td>
                  <td class="py-2 px-3" :class="{ 'text-red': row.errors > 0 }">{{ formatNumber(row.errors) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>

        <template v-if="mysql">
          <h3 class="text-base mb-2">{{ $t('Heaviest Statements Since Start') }}</h3>
          <div class="overflow-x-auto mb-6">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Statement') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Calls') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Total') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Average') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Longest') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Rows examined') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('No index') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Last seen') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, index) in mysql.statements" :key="index">
                  <td class="py-2 px-3">
                    <div class="font-mono text-xs break-all line-clamp-4" :title="row.digest_text">{{ row.digest_text }}</div>
                    <div class="text-xs text-gray-medium">{{ row.schema_name }}</div>
                  </td>
                  <td class="py-2 px-3">{{ formatNumber(row.calls) }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.total_seconds * 1000) }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.avg_seconds * 1000) }}</td>
                  <td class="py-2 px-3">{{ formatDuration(row.max_seconds * 1000) }}</td>
                  <td class="py-2 px-3">{{ formatNumber(row.rows_examined) }}</td>
                  <td class="py-2 px-3" :class="{ 'text-red': row.no_index_used > 0 }">{{ formatNumber(row.no_index_used) }}</td>
                  <td class="py-2 px-3 whitespace-nowrap">{{ row.last_seen }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <h3 class="text-base mb-2">{{ $t('Tables') }}</h3>
          <p class="text-sm text-gray-medium mb-2">{{ $t('The 50 largest on disk. Row counts are InnoDB estimates.') }}</p>
          <div class="overflow-x-auto">
            <table class="w-full rounded-table">
              <thead>
                <tr>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Table') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('Rows') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('On disk') }}</th>
                  <th class="py-2 px-3 text-left text-sm">{{ $t('File size') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in mysql.tables" :key="row.name">
                  <td class="py-2 px-3">{{ row.name.replace('/', '.') }}</td>
                  <td class="py-2 px-3">{{ row.rows === null ? '-' : formatNumber(row.rows) }}</td>
                  <td class="py-2 px-3">{{ formatBytes(row.allocated_size) }}</td>
                  <td class="py-2 px-3">{{ formatBytes(row.file_size) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </api-admin-card>
    </div>
  </div>
</template>

<script>
import { formatNumber, formatBytes, formatDuration } from '../../utils/apiFormat';

const LIVE_EVERY_MS = 15000;
const HISTORY_EVERY_MS = 60000;

export default {
  name: 'ApiAdminDatabase',
  data(){
    return {
      infoText: 'The database VM: its CPU, memory and disk, analyticaldb and MySQL, live and over time. History is kept for 90 days.',
      ranges: { '1h': '1 hour', '6h': '6 hours', '24h': '24 hours', '7d': '7 days', '30d': '30 days', '90d': '90 days' },
      range: '24h',
      autoRefresh: true,
      seriesColors: ['teal', 'yellow', 'blue', 'red', 'green', 'gray'],
      vm: null,
      analyticaldb: null,
      queries: null,
      mysql: null,
      history: null,
      mysqlHistory: null,
      errors: {},
      loading: {},
      notice: null,
      updatedAt: null,
      liveTimer: null,
      historyTimer: null,
    }
  },
  computed: {
    labels(){
      return this.history ? this.history.labels.map(this.timeLabel) : [];
    },
    mysqlLabels(){
      return this.mysqlHistory ? this.mysqlHistory.labels.map(this.timeLabel) : [];
    },
    chConnections(){
      const m = this.analyticaldb.metrics;
      return (m.TCPConnection || 0) + (m.HTTPConnection || 0) + (m.MySQLConnection || 0);
    },
    // max_server_memory_usage, or its share of RAM when that is 0
    chMemoryCap(){
      if(!this.analyticaldb){
        return null;
      }
      const fixed = Number(this.analyticaldb.settings.max_server_memory_usage || 0);
      if(fixed > 0){
        return fixed;
      }
      const ratio = Number(this.analyticaldb.settings.max_server_memory_usage_to_ram_ratio || 0);
      return ratio && this.vm ? ratio * this.vm.memory_total : null;
    },
    bufferPoolUsed(){
      const s = this.mysql.status;
      return (Number(s.Innodb_buffer_pool_pages_total) - Number(s.Innodb_buffer_pool_pages_free)) * this.mysql.variables.innodb_buffer_pool_size / Number(s.Innodb_buffer_pool_pages_total || 1);
    },
    bufferPoolHit(){
      const s = this.mysql.status;
      const requests = Number(s.Innodb_buffer_pool_read_requests);
      return requests ? (1 - Number(s.Innodb_buffer_pool_reads) / requests) * 100 : null;
    },
  },
  mounted(){
    this.loadLive();
    this.loadHistory();
    this.liveTimer = setInterval(() => this.autoRefresh && this.loadLive(), LIVE_EVERY_MS);
    this.historyTimer = setInterval(() => this.autoRefresh && this.loadHistory(), HISTORY_EVERY_MS);
  },
  beforeUnmount(){
    clearInterval(this.liveTimer);
    clearInterval(this.historyTimer);
  },
  methods: {
    formatNumber(value){
      return formatNumber(Math.round(Number(value || 0)));
    },
    formatBytes(value){
      return formatBytes(Number(value));
    },
    formatDuration(ms){
      return formatDuration(Number(ms));
    },
    percent(value){
      return value === null || value === undefined ? '-' : Number(value).toFixed(1) + '%';
    },
    decimal(value){
      return value === null || value === undefined ? '-' : Number(value).toFixed(2);
    },
    megabytes(bytes){
      return (Number(bytes || 0) / 1e6).toFixed(1);
    },
    days(seconds){
      const s = Number(seconds || 0);
      if(s < 86400){
        return formatDuration(s * 1000);
      }
      return this.$t(':d days', { d: (s / 86400).toFixed(1) });
    },
    scale(values, by){
      return values.map(v => v === null ? null : v / by);
    },
    timeLabel(unix){
      const date = new Date(unix * 1000);
      if(this.range === '90d' || this.range === '30d'){
        return date.toLocaleString(undefined, { month: 'short', day: 'numeric', hour: this.range === '30d' ? '2-digit' : undefined });
      }
      if(this.range === '7d'){
        return date.toLocaleString(undefined, { weekday: 'short', hour: '2-digit', minute: '2-digit' });
      }
      return date.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
    },
    setRange(key){
      this.range = key;
      this.loadHistory();
      this.load('analyticaldb', '/api/v1/admin/database/analyticaldb');
    },
    loadLive(){
      this.load('vm', '/api/v1/admin/database/vm');
      this.load('analyticaldb', '/api/v1/admin/database/analyticaldb');
      this.load('mysql', '/api/v1/admin/database/mysql');
    },
    loadHistory(){
      this.load('history', '/api/v1/admin/database/history');
      this.load('queries', '/api/v1/admin/database/analyticaldb/queries');
      this.load('mysqlHistory', '/api/v1/admin/database/mysql/history');
    },
    // One request per section at a time; a failure leaves the last good data showing
    async load(key, url){
      if(this.loading[key]){
        return;
      }
      this.loading[key] = true;
      try {
        const response = await this.$axios.get(url, { params: { range: this.range } });
        this[key] = response.data;
        this.errors[key] = null;
        this.updatedAt = new Date().toLocaleTimeString();
      } catch(error) {
        this.errors[key] = error.response?.data?.error || error.response?.data?.message || error.message;
      } finally {
        this.loading[key] = false;
      }
    },
    async killAnalyticalDb(row){
      if(!confirm(this.$t('Kill this analyticaldb query from :user, running for :time?', { user: row.user, time: formatDuration(row.elapsed * 1000) }))){
        return;
      }
      await this.kill('analyticaldb', '/api/v1/admin/database/analyticaldb/kill', { query_id: row.query_id });
    },
    async killMySql(row){
      if(!confirm(this.$t('Kill this MySQL statement from :user, running for :time? The connection stays open.', { user: row.user, time: formatDuration(row.time * 1000) }))){
        return;
      }
      await this.kill('mysql', '/api/v1/admin/database/mysql/kill', { id: row.id });
    },
    async kill(key, url, payload){
      this.notice = null;
      try {
        await this.$axios.post(url, payload);
        this.notice = this.$t('Kill sent.');
        this.errors[key] = null;
      } catch(error) {
        this.errors[key] = error.response?.data?.error || error.response?.data?.message || error.message;
      }
      this.load(key, '/api/v1/admin/database/' + key);
    },
  },
}
</script>
