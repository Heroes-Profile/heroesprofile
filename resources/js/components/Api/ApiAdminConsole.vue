<template>
  <div>
    <page-heading :infoText1="infoText" heading="Admin"></page-heading>

    <div class="mx-auto max-w-[100rem] p-4">
      <a href="/Api/Admin/Database" class="link-more mb-4">{{ $t('Database VM') }}</a>
      <div v-if="error" class="bg-red p-3 mb-4">{{ error }}</div>
      <div v-if="notice" class="bg-teal p-3 mb-4">{{ notice }}</div>

      <api-admin-card :title="$t('At a Glance')" storage-key="glance">

        <div v-if="metrics" class="flex flex-wrap gap-6 text-sm">
          <div>
            <div class="text-2xl">{{ metrics.accounts }}</div>
            <div class="text-gray-medium">{{ $t('Accounts') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ metrics.migrated }}</div>
            <div class="text-gray-medium">{{ $t('Migrated') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ metrics.active_keys }}</div>
            <div class="text-gray-medium">{{ $t('Active keys') }}</div>
          </div>
          <div>
            <div class="text-2xl">{{ metrics.active_subscribers }}</div>
            <div class="text-gray-medium">{{ $t('Active subscribers') }}</div>
          </div>
          <div>
            <div class="text-2xl">${{ metrics.mrr }}</div>
            <div class="text-gray-medium">{{ $t('Monthly revenue') }}</div>
          </div>
          <div v-for="(total, status) in metrics.subscriptions_by_status" :key="status">
            <div class="text-2xl">{{ total }}</div>
            <div class="text-gray-medium capitalize">{{ status.replace('_', ' ') }}</div>
          </div>
        </div>

        <p v-else class="text-sm text-gray-medium">{{ $t('Loading.') }}</p>
      </api-admin-card>

      <api-admin-card :title="$t('Find an Account')" storage-key="search">

        <div class="flex flex-wrap gap-2 mb-4">
          <input
            v-model="term"
            @keyup.enter="search"
            type="text"
            :placeholder="$t('Email, name or ID')"
            class="flex-1 min-w-[12.5rem] p-2 bg-darken"
          />
          <custom-button @click="search" :text="'Search'" :alt="'Search accounts'" :size="'small'" :ignoreclick="true"></custom-button>
        </div>

        <p v-if="searched && !results.length" class="text-sm text-gray-medium">{{ $t('No accounts matched.') }}</p>

        <table v-if="results.length" class="w-full rounded-table">
          <thead>
            <tr>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Email') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Name') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Data') }}</th>
              <th class="py-2 px-3 text-left text-sm"></th>
            </tr>
          </thead>
          <tbody>
            <template v-for="row in results" :key="row.id">
              <tr>
                <td class="py-2 px-3">{{ row.email }}</td>
                <td class="py-2 px-3">{{ row.name }}</td>
                <td class="py-2 px-3">{{ row.migrated ? $t('Live') : $t('Fixtures') }}</td>
                <td class="py-2 px-3">
                  <a href="#" @click.prevent="load(row.id, 'search')" class="inline-flex items-center link-row">{{ $t('Open') }}</a>
                </td>
              </tr>
              <tr v-if="detailTarget === '#admin-detail-search' && detail.account.id === row.id">
                <td colspan="4" class="p-0">
                  <div id="admin-detail-search"></div>
                </td>
              </tr>
            </template>
          </tbody>
        </table>

        <p v-if="truncated" class="text-sm text-gray-medium mt-3">
          {{ $t('Showing the first :length matches. Narrow the search to see the rest.', { length: results.length }) }}
        </p>
      </api-admin-card>

      <api-admin-card :title="$t('Trace a Marked Value')" storage-key="trace" tight>
        <p class="text-sm text-gray-medium mb-4">
          {{ $t('Which marked account was sent a number seen elsewhere. Enter the hero, talent or map, and the value as they show it — 57.1 also finds 57.11 for a site that rounds. Kept 90 days.') }}
        </p>

        <div class="flex flex-wrap gap-2 mb-4">
          <input
            v-model="traceLabel"
            @keyup.enter="trace"
            type="text"
            :placeholder="$t('Diablo')"
            class="flex-1 min-w-[12.5rem] p-2 bg-darken"
          />
          <input
            v-model="traceValue"
            @keyup.enter="trace"
            type="text"
            inputmode="decimal"
            :placeholder="$t('Value (optional)')"
            class="w-40 p-2 bg-darken"
          />
          <custom-button @click="trace" :text="'Trace'" :alt="'Trace a marked value'" :size="'small'" :ignoreclick="true"></custom-button>
        </div>

        <p v-if="traced && !traceRows.length" class="text-sm text-gray-medium">{{ $t('No marked account was sent that.') }}</p>

        <div v-if="traceRows.length" class="overflow-x-auto">
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Account') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Row') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Endpoint') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Ours') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Sent') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Sent between') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in traceRows" :key="row.id">
                <td class="py-2 px-3">
                  <a href="#" @click.prevent="load(row.account_id, 'trace')" class="inline-flex items-center link-row">{{ row.email || 'id ' + row.account_id }}</a>
                </td>
                <td class="py-2 px-3">{{ row.label }}</td>
                <td class="py-2 px-3">
                  {{ row.endpoint }}
                  <div class="text-xs text-gray-medium">{{ formatParams(row.params) }}</div>
                </td>
                <td class="py-2 px-3">{{ row.real_value }}</td>
                <td class="py-2 px-3">{{ row.sent_value }}</td>
                <td class="py-2 px-3">{{ $t(':first_sent_at – :last_sent_at (:times_sent×)', { first_sent_at: row.first_sent_at, last_sent_at: row.last_sent_at, times_sent: formatNumber(row.times_sent) }) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <p v-if="traceTruncated" class="text-sm text-gray-medium mt-3">
          {{ $t('Showing the newest :length. Add a value to narrow it.', { length: traceRows.length }) }}
        </p>
      </api-admin-card>

      <div id="admin-detail-trace"></div>

      <api-admin-card :title="$t('Usage This Window')" storage-key="usage" tight>
        <p class="text-sm text-gray-medium mb-4">
          {{ $t('Each account\'s current 7-day window, summed across endpoints. Cost is an upper-bound estimate.') }}
        </p>

        <p v-if="!usage.length" class="text-sm text-gray-medium">{{ $t('No usage in the current window.') }}</p>

        <div v-else class="overflow-x-auto">
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th v-for="column in usageColumns" :key="column.key" @click="sortUsage(column.key)" tabindex="0" @keydown.enter.prevent="sortUsage(column.key)" @keydown.space.prevent="sortUsage(column.key)" class="py-2 px-3 text-left text-sm cursor-pointer" :class="{ 'bg-teal text-white': usageSortKey === column.key }">
                  {{ column.label }}
                  <sort-indicator :column="column.key" :sort-key="usageSortKey" :sort-dir="usageSortDir"></sort-indicator>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in sortedUsage"
                :key="row.id"
                @click="load(row.id, 'usage')"
                class="cursor-pointer"
                :class="{ '!bg-teal !text-white': selectedUsageId === row.id }"
              >
                <td class="py-2 px-3">
                  {{ row.email || 'id ' + row.id }}
                  <img
                    v-if="loadingId === row.id"
                    src="/images/logo/heroesprofilelogo.png"
                    :alt="$t('Loading')"
                    class="inline-block w-5 h-5 ml-2 align-middle animate-spin"
                  />
                </td>
                <td class="py-2 px-3">{{ formatNumber(row.calls) }}</td>
                <td class="py-2 px-3">{{ formatBytes(row.egress_bytes) }}</td>
                <td class="py-2 px-3">{{ formatDuration(row.compute_ms) }}</td>
                <td class="py-2 px-3">{{ formatDuration(row.db_ms) }}</td>
                <td class="py-2 px-3">{{ formatCost(row.db_cost_usd) }}</td>
                <td class="py-2 px-3">{{ formatCost(row.cost_usd) }}</td>
                <td class="py-2 px-3" :class="{ 'text-gray-medium': !row.approved_at }">{{ row.approved_at || $t('Never') }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </api-admin-card>

      <div id="admin-detail-usage"></div>

      <api-admin-card :title="$t('Awaiting Approval')" storage-key="pending" tight>
        <p class="text-sm text-gray-medium mb-4">
          {{ $t('Accounts with access that have never been approved, or whose project description changed after their last approval. Click one to open it.') }}
        </p>

        <p v-if="!pending.length" class="text-sm text-gray-medium">{{ $t('Nothing waiting.') }}</p>

        <div v-else class="overflow-x-auto">
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th v-for="column in pendingColumns" :key="column.key" @click="sortPending(column.key)" tabindex="0" @keydown.enter.prevent="sortPending(column.key)" @keydown.space.prevent="sortPending(column.key)" class="py-2 px-3 text-left text-sm cursor-pointer" :class="{ 'bg-teal text-white': pendingSortKey === column.key }">
                  {{ column.label }}
                  <sort-indicator :column="column.key" :sort-key="pendingSortKey" :sort-dir="pendingSortDir"></sort-indicator>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in sortedPending"
                :key="row.id"
                @click="load(row.id, 'pending')"
                class="cursor-pointer"
                :class="{ '!bg-teal !text-white': selectedUsageId === row.id }"
              >
                <td class="py-2 px-3">{{ row.email || 'id ' + row.id }}</td>
                <td class="py-2 px-3">{{ row.project_name || $t('Not described') }}</td>
                <td class="py-2 px-3">
                  <template v-if="row.approved_at">
                    {{ $t('Description changed :project_updated_at, last approved :approved_at', { project_updated_at: $formatDate(row.project_updated_at, { dateStyle: 'medium', timeStyle: 'short' }), approved_at: $formatDate(row.approved_at, { dateStyle: 'medium', timeStyle: 'short' }) }) }}
                  </template>
                  <template v-else>{{ $t('Never approved') }}</template>
                </td>
                <td class="py-2 px-3" :class="{ 'text-gray-medium': !row.last_activity_at }">
                  {{ row.last_activity_at ? $formatDate(row.last_activity_at, { dateStyle: 'medium', timeStyle: 'short' }) : $t('Never') }}
                </td>
                <td class="py-2 px-3" :class="{ 'text-gray-medium': !row.subscribed_at }">
                  {{ row.subscribed_at ? $formatDate(row.subscribed_at, { dateStyle: 'medium', timeStyle: 'short' }) : $t('None') }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </api-admin-card>

      <div id="admin-detail-pending"></div>

      <!-- Opens under the card it was clicked from; falls back here if that row is gone. -->
      <Teleport v-if="detail" :to="detailTarget" :disabled="!detailTarget" defer>
        <api-admin-card ref="detail" :title="detail.account.email" storage-key="account" tight>
          <p class="text-sm text-gray-medium mb-4">{{ $t(':name · id :id', { name: detail.account.name, id: detail.account.id }) }}</p>

          <div v-if="detail.subscription_issue" class="border-l-4 border-red p-3 mb-4">
            <p class="text-sm"><strong>{{ $t('Key is being refused.') }}</strong> {{ detail.subscription_issue }}</p>
          </div>

          <div v-if="!detail.account.admin" class="mb-4">
            <custom-button @click="impersonate" :text="'View as this user'" :alt="'View as this user'" :size="'small'" :ignoreclick="true"></custom-button>
            <p class="text-xs text-gray-medium mt-2">
              {{ $t('Signs you in as them. Anything you do then happens on their account.') }}
            </p>
          </div>

          <table class="w-full rounded-table">
            <tbody>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Subscription') }}</td>
                <td class="py-2 px-3">
                  <template v-if="detail.subscription">
                    {{ $t(':plan_name · :status', { plan_name: detail.subscription.plan_name, status: detail.subscription.status }) }}
                    <span v-if="detail.subscription.ends_at"> {{ $t('· ends :ends_at', { ends_at: $formatDate(detail.subscription.ends_at) }) }}</span>
                  </template>
                  <template v-else>{{ $t('None') }}</template>
                </td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Comped tiers') }}</td>
                <td class="py-2 px-3">
                  <template v-if="detail.granted.length">{{ detail.granted.map(p => p.name).join(', ') }}</template>
                  <template v-else>{{ $t('None') }}</template>
                </td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Project') }}</td>
                <td class="py-2 px-3">
                  <template v-if="detail.account.project_name">
                    <strong>{{ detail.account.project_name }}</strong>
                    <span class="text-sm text-gray-medium">{{ $t('— updated :project_updated_at', { project_updated_at: $formatDate(detail.account.project_updated_at, { dateStyle: 'medium', timeStyle: 'short' }) }) }}</span>
                    <p class="text-sm whitespace-pre-line mt-1">{{ detail.account.project_description }}</p>
                  </template>
                  <template v-else>{{ $t('Not described') }}</template>
                </td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Website') }}</td>
                <td class="py-2 px-3">
                  <!-- Linked only when it already starts with http(s). Whatever else
                       they typed is shown as text: it is stored verbatim, and an
                       href is not the place to find out what a stranger put in it. -->
                  <a
                    v-if="linkableWebsite"
                   
                    :href="linkableWebsite"
                    target="_blank"
                    rel="noopener noreferrer" class="inline-flex items-center link-row">{{ detail.account.website }}</a>
                  <template v-else-if="detail.account.website">{{ detail.account.website }}</template>
                  <template v-else>{{ $t('Not given') }}</template>
                </td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Data source') }}</td>
                <td class="py-2 px-3">{{ detail.account.receives_test_data ? $t('Fixtures') : $t('Live') }}</td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Migrated') }}</td>
                <td class="py-2 px-3">{{ detail.account.migrated ? $t('Yes') : $t('No') }}</td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Email verified') }}</td>
                <td class="py-2 px-3">{{ detail.account.email_verified_at || $t('No') }}</td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Terms accepted') }}</td>
                <td class="py-2 px-3">
                  {{ detail.account.terms_accepted_at || $t('No') }}
                  <span v-if="detail.account.terms_version_accepted"> (v{{ detail.account.terms_version_accepted }})</span>
                </td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Active keys') }}</td>
                <td class="py-2 px-3">{{ detail.keys.length }}</td>
              </tr>
              <tr>
                <td class="py-2 px-3 text-sm">{{ $t('Stripe customer') }}</td>
                <td class="py-2 px-3">{{ detail.account.stripe_id || $t('None') }}</td>
              </tr>
            </tbody>
          </table>
        </api-admin-card>

        <api-admin-card :title="$t('Activity')" storage-key="account-activity" tight start-collapsed @open="openAccountActivity">
          <img
            v-if="!accountActivity"
            src="/images/logo/heroesprofilelogo.png"
            :alt="$t('Loading')"
            class="w-5 h-5 animate-spin"
          />

          <template v-else>
            <p class="text-sm text-gray-medium mb-4">
              {{ $t('From the request log: :calls calls in the last :days days, :errors of them errors. Last call :last_call_at.', { calls: formatNumber(accountActivity.calls), days: accountActivity.days, errors: formatNumber(accountActivity.errors), last_call_at: accountActivity.last_call_at || $t('never') }) }}
            </p>

            <h3 class="text-base mt-2 mb-2">{{ $t('Keys') }}</h3>
            <p v-if="!detail.keys.length" class="text-sm text-gray-medium mb-4">{{ $t('No active keys.') }}</p>
            <div v-else class="overflow-x-auto mb-4">
              <table class="w-full rounded-table">
                <thead>
                  <tr>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Name') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Created') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Last Used') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="key in detail.keys" :key="key.id">
                    <td class="py-2 px-3">{{ key.name }}</td>
                    <td class="py-2 px-3">{{ key.created_at }}</td>
                    <td class="py-2 px-3" :class="{ 'text-gray-medium': !key.last_used_at }">{{ key.last_used_at || $t('Never') }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <template v-if="accountActivity.calls">
              <h3 class="text-base mt-2 mb-2">{{ $t('Top Endpoints') }}</h3>
              <div class="overflow-x-auto mb-4">
                <table class="w-full rounded-table">
                  <thead>
                    <tr>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Endpoint') }}</th>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Calls') }}</th>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Errors') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in accountActivity.endpoints" :key="row.page">
                      <td class="py-2 px-3">{{ row.page }}</td>
                      <td class="py-2 px-3">{{ formatNumber(row.calls) }}</td>
                      <td class="py-2 px-3">
                        {{ formatNumber(row.errors) }}
                        <div v-if="row.error_statuses.length" class="text-xs text-gray-medium">
                          {{ row.error_statuses.map(s => s.status + ' × ' + formatNumber(s.calls)).join(' · ') }}
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <h3 class="text-base mt-2 mb-2">{{ $t('Where Calls Come From') }}</h3>
              <p class="text-sm text-gray-medium mb-3">
                {{ $t(':ip_count IP addresses and :user_agent_count user agents. The most used:', { ip_count: formatNumber(accountActivity.ip_count), user_agent_count: formatNumber(accountActivity.user_agent_count) }) }}
              </p>
              <div class="overflow-x-auto mb-4">
                <table class="w-full rounded-table">
                  <thead>
                    <tr>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('IP / User agent') }}</th>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Calls') }}</th>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Last Call') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in accountActivity.ips" :key="'ip-' + row.value">
                      <td class="py-2 px-3">{{ row.value || $t('Unknown') }}</td>
                      <td class="py-2 px-3">{{ formatNumber(row.calls) }}</td>
                      <td class="py-2 px-3">{{ row.last_at }}</td>
                    </tr>
                    <tr v-for="row in accountActivity.user_agents" :key="'ua-' + row.value">
                      <td class="py-2 px-3 text-sm break-all">{{ row.value || $t('Unknown') }}</td>
                      <td class="py-2 px-3">{{ formatNumber(row.calls) }}</td>
                      <td class="py-2 px-3">{{ row.last_at }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <h3 class="text-base mt-2 mb-2">{{ $t('Calls Per Day') }}</h3>
              <div class="overflow-x-auto mb-4">
                <table class="w-full rounded-table">
                  <thead>
                    <tr>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Day') }}</th>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Calls') }}</th>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Errors') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in accountActivity.per_day" :key="row.day">
                      <td class="py-2 px-3">{{ row.day }}</td>
                      <td class="py-2 px-3">{{ formatNumber(row.calls) }}</td>
                      <td class="py-2 px-3">{{ formatNumber(row.errors) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>

            <template v-if="accountActivity.recent.length">
              <h3 class="text-base mt-2 mb-2">{{ $t('Latest Requests') }}</h3>
              <div class="overflow-x-auto">
                <table class="w-full rounded-table">
                  <thead>
                    <tr>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Time') }}</th>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Endpoint') }}</th>
                      <th class="py-2 px-3 text-left text-sm">{{ $t('Status') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in accountActivity.recent" :key="row.id">
                      <td class="py-2 px-3 whitespace-nowrap">{{ row.at }}</td>
                      <td class="py-2 px-3">
                        {{ row.method }} {{ row.page }}
                        <div class="text-xs text-gray-medium break-all">{{ formatParams(row.params) }}</div>
                      </td>
                      <td class="py-2 px-3" :class="{ 'text-red': row.status >= 400 }">{{ row.status }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
          </template>
        </api-admin-card>

        <api-admin-card :title="$t('Approval')" storage-key="approval" tight>
          <p class="text-sm text-gray-medium mb-4">
            {{ $t('Records your approval of the project as described above, with your notes. Nothing is sent and their access is unchanged — grant access with the Comped Access checkboxes.') }}
          </p>

          <p class="text-sm mb-4">
            <template v-if="detail.last_approval">
              {{ $t('Last approved :at', { at: detail.last_approval.at }) }}<template v-if="detail.last_approval.by"> {{ $t('by :by', { by: detail.last_approval.by }) }}</template>.
            </template>
            <span v-else class="text-gray-medium">{{ $t('Never approved.') }}</span>
          </p>

          <label class="block text-sm mb-1">
            {{ $t('Approval notes') }} <span class="text-gray-medium">{{ $t('— never shown to them') }}</span>
          </label>
          <textarea
            v-model="approveNotes"
            rows="3"
            maxlength="2000"
            :placeholder="$t('What you checked and what you agreed to.')"
            class="w-full p-2 bg-darken mb-2"
          ></textarea>
          <button
            @click="approve"
            :disabled="busy"
            class="btn bg-blue hover:bg-lblue py-1 px-3 text-sm mb-4 disabled:bg-gray-medium"
          >
            <span class="btn-label">{{ $t('Approve') }}</span>
          </button>

          <h3 class="text-base mt-2 mb-2">{{ $t('Approval History') }}</h3>
          <p class="text-sm text-gray-medium mb-3">
            {{ $t('Approvals and Comped Access changes, each with the project description as it read at the time.') }}
          </p>

          <p v-if="!detail.approvals.length" class="text-sm text-gray-medium">{{ $t('Nothing on record.') }}</p>

          <table v-else class="w-full rounded-table">
            <thead>
              <tr>
                <th class="py-2 px-3 text-left text-sm">{{ $t('When') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('What') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Project at the time') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Notes') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('By') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in detail.approvals" :key="row.id">
                <td class="py-2 px-3">{{ row.at }}</td>
                <td class="py-2 px-3">
                  <strong v-if="row.type === 'approval'">{{ $t('Approved') }}</strong>
                  <template v-else>
                    {{ row.flag }}
                    <span class="text-gray-medium">— {{ row.granted ? $t('granted') : $t('removed') }}</span>
                  </template>
                </td>
                <td class="py-2 px-3">
                  <template v-if="row.project_name || row.project_description">
                    <strong v-if="row.project_name">{{ row.project_name }}</strong>
                    <div class="whitespace-pre-line">{{ row.project_description }}</div>
                    <div v-if="row.project_updated_at" class="text-sm text-gray-medium">{{ $t('Description last edited :project_updated_at', { project_updated_at: $formatDate(row.project_updated_at, { dateStyle: 'medium', timeStyle: 'short' }) }) }}</div>
                  </template>
                  <span v-else class="text-gray-medium">{{ $t('No description') }}</span>
                </td>
                <td class="py-2 px-3">
                  <template v-if="editingApprovalId === row.id">
                    <textarea v-model="approvalNotes" rows="3" maxlength="2000" class="w-full p-2 bg-darken"></textarea>
                    <div class="flex gap-2 mt-1">
                      <button type="button" class="underline text-sm" :disabled="busy" @click="saveApprovalNotes(row.id)">{{ $t('Save') }}</button>
                      <button type="button" class="underline text-sm" :disabled="busy" @click="editingApprovalId = null">{{ $t('Cancel') }}</button>
                    </div>
                  </template>
                  <template v-else>
                    <div class="whitespace-pre-line">{{ row.notes || '—' }}</div>
                    <button type="button" class="underline text-sm" :disabled="busy" @click="editApprovalNotes(row)">{{ $t('Edit') }}</button>
                  </template>
                </td>
                <td class="py-2 px-3">{{ row.by || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </api-admin-card>

        <api-admin-card :title="$t('Comped Access')" storage-key="comped" tight>
          <p class="text-sm text-gray-medium mb-4">
            {{ $t('Granted by hand, per partner or esports org. Takes effect on the next API call.') }}
          </p>

          <div class="flex flex-wrap gap-x-6 gap-y-3">
            <label v-for="(value, flag) in detail.flags" :key="flag" class="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                :checked="value"
                :disabled="busy"
                @change="setFlag(flag, $event.target.checked)"
              />
              {{ flag }}
            </label>
          </div>
        </api-admin-card>

        <api-admin-card :title="$t('Data Markers')" storage-key="poison" tight>
          <p class="text-sm text-gray-medium mb-4">
            {{ $t('Nudges a few win rates in their global stats by 0.05–0.15, the same way on every call, so numbers republished elsewhere can be traced to this key. Never shown to them.') }}
          </p>

          <label class="flex items-center gap-2 text-sm mb-4">
            <input
              type="checkbox"
              :checked="detail.poison.on"
              :disabled="busy"
              @change="setPoison($event.target.checked)"
            />
            {{ $t('Mark their global stats') }}
            <span v-if="detail.poison.since" class="text-gray-medium">{{ $t('— since :since', { since: $formatDate(detail.poison.since, { dateStyle: 'medium', timeStyle: 'short' }) }) }}</span>
          </label>

          <p class="text-sm mb-1">{{ $t('Heroes marked for this account:') }}</p>
          <p v-if="!detail.poison.heroes.length" class="text-sm text-gray-medium">{{ $t('None.') }}</p>
          <p v-else class="text-sm">
            <span v-for="(row, index) in detail.poison.heroes" :key="row.hero">
              {{ row.hero }} ({{ row.delta > 0 ? '+' : '' }}{{ row.delta.toFixed(2) }})<template v-if="index < detail.poison.heroes.length - 1">, </template>
            </span>
          </p>
          <p class="text-xs text-gray-medium mt-3">
            {{ $t('Talents, builds, maps, compositions, draft picks and party rows get their own markers the same way.') }}
          </p>

          <h3 class="text-base mt-6 mb-2">{{ $t('Sent') }}</h3>

          <p class="text-sm text-gray-medium mb-2">
            {{ $t('Every marked value they were sent, beside what the site had at the time. Newest 200, kept 90 days.') }}
          </p>

          <p v-if="!detail.poison.log.length" class="text-sm text-gray-medium">{{ $t('Nothing sent yet.') }}</p>

          <template v-else>
            <input
              v-model="poisonFilter"
              type="text"
              :placeholder="$t('Filter by hero, talent or map')"
              class="w-full p-2 bg-darken mb-2"
            />

            <div class="overflow-x-auto">
              <table class="w-full rounded-table">
                <thead>
                  <tr>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Row') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Endpoint') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Ours') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Sent') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Sent between') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in filteredPoisonLog" :key="row.id">
                    <td class="py-2 px-3">{{ row.label }}</td>
                    <td class="py-2 px-3">
                      {{ row.endpoint }}
                      <div class="text-xs text-gray-medium">{{ formatParams(row.params) }}</div>
                    </td>
                    <td class="py-2 px-3">{{ row.real_value }}</td>
                    <td class="py-2 px-3">{{ row.sent_value }}</td>
                    <td class="py-2 px-3">{{ $t(':first_sent_at – :last_sent_at (:times_sent×)', { first_sent_at: row.first_sent_at, last_sent_at: row.last_sent_at, times_sent: formatNumber(row.times_sent) }) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </api-admin-card>

        <api-admin-card :title="$t('Standing')" storage-key="standing" tight>
          <p class="text-sm text-gray-medium mb-4">
            {{ $t('Warn first. A suspension with nothing on record behind it is our word against theirs.') }}
          </p>

          <div v-if="detail.enforcement.suspended" class="border-l-4 border-red p-3 mb-4">
            <p class="text-sm mb-1">
              <strong>{{ detail.enforcement.terminated ? $t('Closed') : $t('Suspended') }}</strong>
              {{ $t('since :since.', { since: $formatDate(detail.enforcement.since, { dateStyle: 'medium', timeStyle: 'short' }) }) }}
            </p>
            <div class="text-sm text-gray-medium standing-text" v-html="detail.enforcement.reason"></div>
          </div>

          <div v-else-if="detail.enforcement.open_warning" class="border-l-4 border-yellow p-3 mb-4">
            <p class="text-sm mb-1">
              <strong>{{ $t('Warned') }}</strong> {{ $t(':sent_at · not read yet.', { sent_at: $formatDate(detail.enforcement.open_warning.sent_at, { dateStyle: 'medium', timeStyle: 'short' }) }) }}
              <span v-if="detail.enforcement.open_warning.respond_by">
                {{ $t('Asked to fix by :respond_by.', { respond_by: $formatDate(detail.enforcement.open_warning.respond_by) }) }}
              </span>
              <span v-if="detail.enforcement.open_warning.overdue" class="text-yellow">{{ $t('Overdue.') }}</span>
            </p>
            <div class="text-sm text-gray-medium standing-text" v-html="detail.enforcement.open_warning.reason"></div>
          </div>

          <p v-else class="text-sm mb-4">{{ $t('In good standing.') }}</p>

          <label class="block text-sm mb-1">{{ $t('What they are told') }}</label>
          <standing-editor v-model="actionReason"></standing-editor>

          <label class="block text-sm mb-1">
            {{ $t('Internal notes') }} <span class="text-gray-medium">{{ $t('— never shown to them') }}</span>
          </label>
          <textarea
            v-model="actionNotes"
            rows="2"
            :placeholder="$t('Where you saw it, call volumes, what was said and when.')"
            class="w-full p-2 bg-darken mb-2"
          ></textarea>
          <button
            @click="saveNote"
            :disabled="busy || !actionNotes.trim()"
            class="btn bg-blue hover:bg-lblue py-1 px-3 text-sm mb-4 disabled:bg-gray-medium"
          >
            <span class="btn-label">{{ $t('Save note only') }}</span>
          </button>

          <label class="block text-sm mb-1">
            {{ $t('Fix or reply by') }} <span class="text-gray-medium">{{ $t('— info requests and warnings, optional') }}</span>
          </label>
          <input v-model="actionRespondBy" type="date" class="p-2 bg-darken mb-4 block" />

          <label v-if="!detail.enforcement.suspended" class="flex items-center gap-2 text-sm mb-4">
            <input v-model="actionRefund" type="checkbox" :disabled="busy" />
            {{ $t('When suspending, also cancel their subscription, refund the unused time and remove d_approved') }}
          </label>

          <div class="flex flex-wrap gap-3">
            <button
              @click="act('info')"
              :disabled="busy"
              class="btn bg-teal hover:bg-lteal disabled:bg-gray-medium"
            >
              <span class="btn-label">{{ $t('Request info') }}</span>
            </button>
            <button
              @click="act('warn')"
              :disabled="busy"
              class="btn bg-yellow hover:bg-lyellow disabled:bg-gray-medium"
            >
              <span class="btn-label">{{ $t('Warn') }}</span>
            </button>
            <button
              v-if="!detail.enforcement.terminated"
              @click="act('suspend')"
              :disabled="busy"
              class="btn bg-red hover:bg-lred disabled:bg-gray-medium"
            >
              <span class="btn-label">{{ $t('Suspend') }}</span>
            </button>
            <button
              @click="act('terminate')"
              :disabled="busy"
              class="btn bg-red hover:bg-lred disabled:bg-gray-medium"
            >
              <span class="btn-label">{{ $t('Close account') }}</span>
            </button>
            <button
              v-if="detail.enforcement.suspended"
              @click="act('reinstate')"
              :disabled="busy"
              class="btn bg-teal hover:bg-lteal disabled:bg-gray-medium"
            >
              <span class="btn-label">{{ $t('Reinstate') }}</span>
            </button>
          </div>

          <p class="text-xs text-gray-medium mt-3">
            {{ $t('An info request only sends them an email asking about their project. A warning changes nothing about their access either. Suspending stops their keys on both sites and leaves billing running, unless you tick the refund box. Closing the account also cancels their subscription, and that cannot be restarted for them — they would have to subscribe again themselves.') }}
          </p>

          <h3 class="text-base mt-6 mb-2">{{ $t('History') }}</h3>

          <p v-if="!detail.history.length" class="text-sm text-gray-medium">{{ $t('Nothing on record.') }}</p>

          <table v-else class="w-full rounded-table">
            <thead>
              <tr>
                <th class="py-2 px-3 text-left text-sm">{{ $t('When') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Action') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Told them') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Notes') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('By') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in detail.history" :key="row.id">
                <td class="py-2 px-3">{{ row.at }}</td>
                <td class="py-2 px-3">
                  {{ row.action }}
                  <span v-if="row.acknowledged_at" class="text-gray-medium">{{ $t('— read :acknowledged_at', { acknowledged_at: $formatDate(row.acknowledged_at, { dateStyle: 'medium', timeStyle: 'short' }) }) }}</span>
                </td>
                <td class="py-2 px-3">
                  <div v-if="row.reason" class="standing-text" v-html="row.reason"></div>
                  <template v-else>—</template>
                </td>
                <td class="py-2 px-3">{{ row.notes || '—' }}</td>
                <td class="py-2 px-3">{{ row.by || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </api-admin-card>

        <api-admin-card :title="$t('Endpoint Limits')" storage-key="limits">
          <api-usage-table :usage="detail.usage" :show-cost="true"></api-usage-table>
        </api-admin-card>
      </Teleport>

      <api-admin-twitch></api-admin-twitch>

      <api-admin-polls></api-admin-polls>

      <api-admin-card :title="$t('Recent Subscription Activity')" storage-key="activity">

        <p v-if="!activity.length" class="text-sm text-gray-medium">{{ $t('Nothing yet.') }}</p>

        <div v-else class="overflow-x-auto">
          <table class="w-full rounded-table">
            <thead>
              <tr>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Email') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Status') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Started') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Last change') }}</th>
                <th class="py-2 px-3 text-left text-sm">{{ $t('Ends') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in activity" :key="row.id">
                <td class="py-2 px-3">{{ row.email }}</td>
                <td class="py-2 px-3">{{ row.status }}</td>
                <td class="py-2 px-3">{{ $formatDate(row.started_at, { dateStyle: 'medium', timeStyle: 'short' }) }}</td>
                <td class="py-2 px-3">{{ $formatDate(row.changed_at, { dateStyle: 'medium', timeStyle: 'short' }) }}</td>
                <td class="py-2 px-3">{{ row.ends_at ? $formatDate(row.ends_at, { dateStyle: 'medium', timeStyle: 'short' }) : '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </api-admin-card>
    </div>
  </div>
</template>

<script>
import { defineAsyncComponent } from 'vue';
import { formatNumber, formatBytes, formatDuration, formatCost } from '../../utils/apiFormat';

export default {
  name: 'ApiAdminConsole',
  components: {
    // Outside components/ so the editor ships with this page only, not every page.
    StandingEditor: defineAsyncComponent(() => import('../../admin/StandingEditor.vue')),
  },
  data(){
    return {
      infoText: "Look up an account, grant comped access, and see what subscriptions have moved recently.",
      term: '',
      results: [],
      truncated: false,
      searched: false,
      detail: null,
      activity: [],
      usage: [],
      pending: [],
      usageColumns: [
        { key: 'email', label: 'Email' },
        { key: 'calls', label: 'Calls' },
        { key: 'egress_bytes', label: 'Egress' },
        { key: 'compute_ms', label: 'Compute' },
        { key: 'db_ms', label: this.$t('DB Time') },
        { key: 'db_cost_usd', label: this.$t('DB Cost') },
        { key: 'cost_usd', label: 'Cost' },
        { key: 'approved_at', label: 'Approved' },
      ],
      usageSortKey: 'cost_usd',
      usageSortDir: 'desc',
      pendingColumns: [
        { key: 'email', label: this.$t('Email') },
        { key: 'project_name', label: this.$t('Project') },
        { key: 'approved_at', label: this.$t('Status') },
        { key: 'last_activity_at', label: this.$t('Last Activity') },
        { key: 'subscribed_at', label: this.$t('Subscribed') },
      ],
      // Null keeps the server's order: never approved first, then longest waiting.
      pendingSortKey: null,
      pendingSortDir: 'desc',
      loadingId: null,
      detailFrom: null,
      metrics: null,
      busy: false,
      error: null,
      notice: null,
      actionReason: '',
      actionNotes: '',
      actionRespondBy: '',
      actionRefund: false,
      approveNotes: '',
      editingApprovalId: null,
      approvalNotes: '',
      poisonFilter: '',
      traceLabel: '',
      traceValue: '',
      traceRows: [],
      traceTruncated: false,
      traced: false,
      accountActivity: null,
      accountActivityOpen: false,
    }
  },
  watch: {
    // Another account opened under an open Activity card.
    'detail.account.id'(id, oldId){
      if(id !== oldId){
        this.accountActivity = null;

        if(id && this.accountActivityOpen){
          this.loadAccountActivity();
        }
      }
    },
  },
  computed: {
    linkableWebsite(){
      const website = this.detail?.account?.website;

      return /^https?:\/\//i.test(website || '') ? website : null;
    },
    // The row being loaded takes the highlight straight away, not after the fetch.
    selectedUsageId(){
      return this.loadingId ?? this.detail?.account?.id ?? null;
    },
    detailTarget(){
      if(!this.detail || !this.detailFrom){
        return null;
      }

      // A new search can drop the row the detail was opened from.
      if(this.detailFrom === 'search' && !this.results.some(row => row.id === this.detail.account.id)){
        return null;
      }

      return '#admin-detail-' + this.detailFrom;
    },
    filteredPoisonLog(){
      const term = this.poisonFilter.trim().toLowerCase();

      return term
        ? this.detail.poison.log.filter(row => row.label.toLowerCase().includes(term))
        : this.detail.poison.log;
    },
    sortedUsage(){
      const key = this.usageSortKey;
      const direction = this.usageSortDir === 'asc' ? 1 : -1;

      // Never approved sorts as oldest.
      const value = (row) => key === 'email' ? (row.email || '').toLowerCase()
        : key === 'approved_at' ? (row.approved_at || '')
        : row[key];

      return this.usage.slice().sort((a, b) => {
        const valA = value(a);
        const valB = value(b);

        return valA < valB ? -direction : valA > valB ? direction : 0;
      });
    },
    sortedPending(){
      const key = this.pendingSortKey;

      if(!key){
        return this.pending;
      }

      const direction = this.pendingSortDir === 'asc' ? 1 : -1;

      // No activity and never approved sort as oldest.
      const value = (row) => key === 'email' || key === 'project_name' ? (row[key] || '').toLowerCase()
        : (row[key] || '');

      return this.pending.slice().sort((a, b) => {
        const valA = value(a);
        const valB = value(b);

        return valA < valB ? -direction : valA > valB ? direction : 0;
      });
    },
  },
  mounted(){
    this.loadMetrics();
    this.loadUsage();
    this.loadPending();
    this.loadActivity();
  },
  methods: {
    formatNumber,
    formatBytes,
    formatDuration,
    formatCost,
    async loadUsage(){
      try {
        const response = await this.$axios.get('/api/v1/admin/usage');
        this.usage = response.data.usage;
      } catch (error) {
        // As with metrics.
      }
    },
    async loadPending(){
      try {
        const response = await this.$axios.get('/api/v1/admin/approvals/pending');
        this.pending = response.data.pending;
      } catch (error) {
        // As with metrics.
      }
    },
    sortUsage(key){
      if(key === this.usageSortKey){
        this.usageSortDir = this.usageSortDir === 'asc' ? 'desc' : 'asc';
      } else {
        // Oldest approval first, so whoever has never been approved is at the top.
        this.usageSortDir = key === 'email' || key === 'approved_at' ? 'asc' : 'desc';
      }

      this.usageSortKey = key;
    },
    sortPending(key){
      if(key === this.pendingSortKey){
        this.pendingSortDir = this.pendingSortDir === 'asc' ? 'desc' : 'asc';
      } else {
        this.pendingSortDir = key === 'email' || key === 'project_name' || key === 'approved_at' ? 'asc' : 'desc';
      }

      this.pendingSortKey = key;
    },
    async loadMetrics(){
      try {
        const response = await this.$axios.get('/api/v1/admin/metrics');
        this.metrics = response.data;
      } catch (error) {
        // Counts are context, not the job. A failure here should not hide search.
      }
    },
    async loadActivity(){
      try {
        const response = await this.$axios.get('/api/v1/admin/activity');
        this.activity = response.data.activity;
      } catch (error) {
        // As above.
      }
    },
    async search(){
      const term = this.term.trim();
      if(term.length < 2 && !/^\d+$/.test(term)){
        this.error = this.$t('Enter at least two characters, or an account ID.');
        return;
      }

      this.error = null;

      try {
        const response = await this.$axios.post('/api/v1/admin/accounts/search', { term: this.term.trim() });
        this.results = response.data.accounts;
        this.truncated = response.data.truncated;
        this.searched = true;
      } catch (error) {
        this.error = this.messageFrom(error);
      }
    },
    // from is 'search', 'usage', 'pending' or 'trace'; reloads leave it out and stay where they are.
    async load(id, from = null){
      this.error = null;
      this.notice = null;
      // Text typed against the last account must not follow you to the next one.
      this.clearAction();
      this.poisonFilter = '';
      this.loadingId = id;

      try {
        const response = await this.$axios.get('/api/v1/admin/accounts/' + id);
        this.detail = response.data;

        if(from){
          this.detailFrom = from;
        }

        // The usage list can be long enough to push the detail off screen.
        if(from === 'usage' || from === 'pending' || from === 'trace'){
          this.$nextTick(() => this.$refs.detail?.$el.scrollIntoView({ behavior: 'smooth' }));
        }
      } catch (error) {
        this.error = this.messageFrom(error);
      } finally {
        // A slower earlier click must not clear the spinner of a later one.
        if(this.loadingId === id){
          this.loadingId = null;
        }
      }
    },
    editApprovalNotes(row){
      this.editingApprovalId = row.id;
      this.approvalNotes = row.notes || '';
    },
    async saveApprovalNotes(approvalId){
      this.busy = true;
      this.error = null;
      this.notice = null;

      try {
        const response = await this.$axios.post('/api/v1/admin/accounts/' + this.detail.account.id + '/approvals/' + approvalId + '/notes', {
          notes: this.approvalNotes.trim() || null,
        });

        this.detail.approvals = response.data.approvals;
        this.editingApprovalId = null;
        this.notice = this.$t('Approval notes saved.');
      } catch (error) {
        this.error = this.messageFrom(error);
      } finally {
        this.busy = false;
      }
    },
    async impersonate(){
      this.error = null;

      try {
        const response = await this.$axios.post('/Api/Admin/Impersonate/' + this.detail.account.id);
        window.location = response.data.redirect;
      } catch (error) {
        this.error = this.messageFrom(error);
      }
    },
    async setFlag(flag, value){
      this.busy = true;
      this.error = null;
      this.notice = null;

      try {
        const response = await this.$axios.post('/api/v1/admin/accounts/' + this.detail.account.id + '/flag', {
          flag: flag,
          value: value,
        });

        this.detail.flags = response.data.flags;
        this.notice = flag + (value ? ' granted.' : ' removed.');

        // The granted-tier list is derived from the flags, so it is now stale.
        await this.load(this.detail.account.id);
      } catch (error) {
        this.error = this.messageFrom(error);
        // Put the checkbox back where the server says it is.
        await this.load(this.detail.account.id);
      } finally {
        this.busy = false;
      }
    },
    async trace(){
      if(this.traceLabel.trim().length < 2){
        this.error = this.$t('Enter at least two characters of the hero, talent or map.');
        return;
      }

      this.error = null;

      try {
        const params = { label: this.traceLabel.trim() };

        if(this.traceValue.trim()){
          params.value = this.traceValue.trim();
        }

        const response = await this.$axios.get('/api/v1/admin/poison/trace', { params });
        this.traceRows = response.data.rows;
        this.traceTruncated = response.data.truncated;
        this.traced = true;
      } catch (error) {
        this.error = this.messageFrom(error);
      }
    },
    // Only queried once the card is open: the request log is big.
    openAccountActivity(){
      this.accountActivityOpen = true;

      if(!this.accountActivity){
        this.loadAccountActivity();
      }
    },
    async loadAccountActivity(){
      const id = this.detail?.account?.id;

      if(!id){
        return;
      }

      try {
        const response = await this.$axios.get('/api/v1/admin/accounts/' + id + '/activity');

        // A slower earlier account must not land on a later one.
        if(this.detail?.account?.id === id){
          this.accountActivity = response.data;
        }
      } catch (error) {
        this.error = this.messageFrom(error);
      }
    },
    formatParams(params){
      return Object.entries(params || {})
        .map(([key, value]) => key + '=' + (typeof value === 'object' ? JSON.stringify(value) : value))
        .join(', ');
    },
    async setPoison(value){
      this.busy = true;
      this.error = null;
      this.notice = null;

      try {
        const response = await this.$axios.post('/api/v1/admin/accounts/' + this.detail.account.id + '/poison', {
          value: value,
        });

        this.detail.poison = response.data.poison;
        this.detail.history = response.data.history;
        this.notice = value ? this.$t('Markers on.') : this.$t('Markers off.');
      } catch (error) {
        this.error = this.messageFrom(error);
        await this.load(this.detail.account.id);
      } finally {
        this.busy = false;
      }
    },
    // Every rung takes effect the moment it is pressed, and closing an account
    // cancels a subscription nobody here can restart — so each one asks first.
    confirmationFor(action){
      if(action === 'info'){
        return this.$t('Send this question? They get an email only. No banner, and nothing about their access changes.');
      }

      if(action === 'warn'){
        return this.$t('Send this warning? They get an email and a banner. Nothing about their access changes.');
      }

      if(action === 'suspend' && this.actionRefund){
        return this.$t('Suspend this account, cancel their subscription now and refund the unused part of their last payment? Their keys stop working on both sites immediately and d_approved is removed. You cannot restart the subscription for them.');
      }

      if(action === 'suspend'){
        return this.$t('Suspend this account? Their keys stop working on both sites immediately. Billing keeps running.');
      }

      if(action === 'terminate'){
        return this.$t('Close this account? Their keys stop working and their subscription is cancelled immediately. You cannot restart it for them.');
      }

      return this.$t('Reinstate this account? Their existing keys start working again.');
    },
    async act(action){
      const reason = this.actionReason.trim();

      if(action !== 'reinstate' && !reason){
        this.error = this.$t('Say what they are being told — the same words go in the email and on their account page.');
        return;
      }

      if(!confirm(this.confirmationFor(action))){
        return;
      }

      this.busy = true;
      this.error = null;
      this.notice = null;

      const payload = { notes: this.actionNotes.trim() || null };

      if(action !== 'reinstate'){
        payload.reason = reason;
      }

      if((action === 'warn' || action === 'info') && this.actionRespondBy){
        payload.respond_by = this.actionRespondBy;
      }

      if(action === 'suspend' && this.actionRefund){
        payload.refund = true;
      }

      try {
        const response = await this.$axios.post('/api/v1/admin/accounts/' + this.detail.account.id + '/' + action, payload);

        // Subscription and flags changed too, so reload the whole account.
        if(response.data.refund){
          await this.load(this.detail.account.id);
          this.notice = this.refundNotice(response.data.refund);
          return;
        }

        this.detail.enforcement = response.data.enforcement;
        this.detail.history = response.data.history;
        this.clearAction();

        this.notice = {
          info: this.$t('Question sent.'),
          warn: this.$t('Warning sent.'),
          suspend: this.$t('Account suspended and told why.'),
          terminate: this.$t('Account closed.'),
          reinstate: this.$t('Account reinstated.'),
        }[action];
      } catch (error) {
        this.error = this.messageFrom(error);
      } finally {
        this.busy = false;
      }
    },
    refundNotice(refund){
      if(!refund.cancelled){
        return refund.failed
          ? this.$t('Account suspended, but cancelling in Stripe failed. Their subscription is still running — cancel and refund it by hand.')
          : this.$t('Account suspended. They had no subscription to cancel.');
      }

      if(refund.failed){
        return this.$t('Account suspended and subscription cancelled, but the :amount refund failed in Stripe. Refund it by hand.', { amount: refund.refunded });
      }

      return refund.refunded
        ? this.$t('Account suspended, subscription cancelled and :amount refunded.', { amount: refund.refunded })
        : this.$t('Account suspended and subscription cancelled. Nothing was left to refund.');
    },
    async saveNote(){
      this.busy = true;
      this.error = null;
      this.notice = null;

      try {
        const response = await this.$axios.post('/api/v1/admin/accounts/' + this.detail.account.id + '/note', {
          notes: this.actionNotes.trim(),
        });

        this.detail.enforcement = response.data.enforcement;
        this.detail.history = response.data.history;
        this.actionNotes = '';
        this.notice = this.$t('Note saved. Nothing was sent.');
      } catch (error) {
        this.error = this.messageFrom(error);
      } finally {
        this.busy = false;
      }
    },
    async approve(){
      if(!confirm(this.$t('Record your approval of this project as currently described? Nothing is sent and their access does not change.'))){
        return;
      }

      this.busy = true;
      this.error = null;
      this.notice = null;

      try {
        const id = this.detail.account.id;
        const response = await this.$axios.post('/api/v1/admin/accounts/' + id + '/approve', {
          notes: this.approveNotes.trim() || null,
        });

        this.detail.approvals = response.data.approvals;
        this.detail.last_approval = response.data.last_approval;
        this.approveNotes = '';
        this.notice = this.$t('Approval recorded. Nothing was sent.');

        const row = this.usage.find(u => u.id === id);

        if(row && response.data.last_approval){
          row.approved_at = response.data.last_approval.at;
        }

        this.pending = this.pending.filter(p => p.id !== id);
      } catch (error) {
        this.error = this.messageFrom(error);
      } finally {
        this.busy = false;
      }
    },
    clearAction(){
      this.actionReason = '';
      this.actionNotes = '';
      this.actionRespondBy = '';
      this.actionRefund = false;
      this.approveNotes = '';
      this.editingApprovalId = null;
      this.approvalNotes = '';
    },
    messageFrom(error){
      return (error.response && error.response.data && error.response.data.error)
        ? error.response.data.error
        : this.$t('Something went wrong.');
    },
  },
}
</script>
