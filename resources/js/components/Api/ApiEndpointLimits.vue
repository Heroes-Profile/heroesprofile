<template>
  <!-- As the API Migrating guide: 60px under the nav, the notes in the quest-edged callout, a card per endpoint group -->
  <div class="md:pt-[3.75rem] pb-16">
    <page-heading heading="Endpoint Limits" :subheading="infoText"></page-heading>

    <div class="api-guide max-w-[120rem] mx-auto mt-2 px-4 md:px-8 flex flex-col gap-8">
      <div class="bg-surface-1 border-l-4 border-quest rounded-control px-6 py-[1.125rem] flex flex-col gap-2 text-base leading-[1.55] text-subtext">
        <p>
          {{ $t('Allowances are per endpoint, per week, on a rolling seven-day window that starts at your first call to that endpoint rather than on a fixed calendar day.') }}
          <strong>{{ $t('Not included') }}</strong> {{ $t('means a call to that endpoint returns') }}
          <code class="text-lteal">403</code> {{ $t('on that tier.') }}
        </p>
        <p>
          {{ $t('Every tier also allows 60 calls a minute, or 120 on Developer, and a number of active jobs (below). A few endpoints differ from that, noted against them below — the ones answering a single replay allow far more, and the ones that fan a single call out into many queries allow far fewer.') }}
        </p>
        <p>
          <strong>{{ $t('Active jobs.') }}</strong> {{ $t('A call still running after 10 seconds answers') }}
          <code class="text-lteal">202</code> {{ $t('and moves to a job. The job is active until it finishes. Each account can have 3 active jobs on Basic, 5 on Intermediate and 10 on Developer. Starting another while you\'re at the limit returns') }} <code class="text-lteal">429</code> {{ $t('with the code') }}
          <code class="text-lteal">too_many_active_jobs</code> {{ $t('and isn\'t charged. Collect a running job from') }} <code class="text-lteal">/v1/jobs</code> {{ $t('and try again. Direct answers and job polling don\'t count towards this limit.') }}
        </p>
        <p>
          {{ $t('A job\'s query can run for at most 30 seconds. One that runs longer is stopped and answers') }} <code class="text-lteal">422</code> {{ $t('with the code') }}
          <code class="text-lteal">query_too_large</code>{{ $t('; narrow the call and try again. The same call is refused straight away for the next 24 hours.') }}
        </p>
        <p>
          {{ $t('Responses carry') }}
          <code class="text-lteal">X-HP-Quota-Limit</code>,
          <code class="text-lteal">X-HP-Quota-Remaining</code> {{ $t('and') }}
          <code class="text-lteal">X-HP-Quota-Reset</code> {{ $t('for the weekly allowance, and') }}
          <code class="text-lteal">X-RateLimit-*</code> {{ $t('for the per-minute one, so you can track both without guessing.') }}
        </p>
      </div>

      <section v-for="group in groups" :key="group.title" class="bg-surface rounded-panel p-4 md:p-8 flex flex-col gap-[1.125rem]">
        <h2 class="text-3xl font-bold leading-[1.17] text-white">{{ $t(group.title) }}</h2>
        <div class="overflow-x-auto">
          <!-- Fixed columns so every group's table lines up, whatever its endpoint names -->
          <table class="w-full rounded-table table-fixed">
            <colgroup>
              <col class="w-[40%]">
              <col v-for="plan in plans" :key="plan.key">
            </colgroup>
            <thead>
              <tr>
                <th class="text-left">{{ $t('Endpoint') }}</th>
                <th v-for="plan in plans" :key="plan.key" class="text-center">{{ plan.name }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="endpoint in group.endpoints" :key="endpoint.endpoint">
                <td>
                  <span class="font-semibold text-white">{{ endpoint.name }}</span>
                  <code class="block text-xs !text-subtext">{{ endpoint.endpoint }}</code>
                  <span v-if="endpoint.rate_note" class="block text-xs text-lteal">{{ endpoint.rate_note }}</span>
                </td>
                <td v-for="plan in plans" :key="plan.key" class="text-center">
                  {{ endpoint.limits[plan.key] }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <p class="text-sm text-subtext">
        {{ $t('NGS replay upload is granted per organisation rather than sold, so it is not listed here.') }}
        <a class="link-text text-lteal hover:text-white" href="/Api">{{ $t('Back to plans') }}</a>.
      </p>
    </div>
  </div>
</template>

<script>
export default {
  name: 'ApiEndpointLimits',
  props: {
    plans: {
      type: Array,
      default: () => [],
    },
    groups: {
      type: Array,
      default: () => [],
    },
  },
  data(){
    return {
      infoText: "What each subscription tier allows, endpoint by endpoint.",
    }
  },
}
</script>
