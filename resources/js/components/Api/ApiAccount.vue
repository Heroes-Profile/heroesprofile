<template>
  <!-- As Migrating: 60px under the nav, a numbered sidebar beside the cards -->
  <div class="md:pt-[3.75rem] pb-16">
    <page-heading :subheading="infoText" heading="Account"></page-heading>

    <div class="max-w-[120rem] mx-auto mt-2 px-4 md:px-8 flex gap-8 items-start">
    <!-- Remounted when Change emails appears, so it watches the new section -->
    <api-on-this-page :key="projectFirst" :topics="sectionTopics"></api-on-this-page>

    <div class="grow min-w-0 flex flex-col gap-6">
      <!-- Above everything else: if access has been withdrawn, nothing further down
           the page explains why the keys stopped working. -->
      <div
        v-if="currentStanding"
        class="bg-surface rounded-panel p-4 md:p-8 border-l-4"
        :class="currentStanding.type === 'warning' ? 'border-yellow' : 'border-red'"
      >
        <h2 class="text-3xl font-bold mb-3">{{ standingHeading }}</h2>

        <div class="text-sm mb-3 standing-text" v-html="currentStanding.reason"></div>

        <p v-if="currentStanding.respond_by" class="text-sm text-yellow mb-3">
          {{ $t('Please sort this out by :respond_by.', { respond_by: $formatDate(currentStanding.respond_by) }) }}
        </p>

        <p v-if="currentStanding.type === 'warning'" class="text-sm text-subtext mb-3">
          {{ $t('Nothing has been restricted. Your keys are working normally.') }}
        </p>
        <p v-else-if="currentStanding.type === 'suspension'" class="text-sm text-subtext mb-3">
          {{ $t('Your keys have stopped working. Your subscription is still running and nothing has been deleted — access comes straight back once this is resolved.') }}
        </p>
        <p v-else class="text-sm text-subtext mb-3">
          {{ $t('Your keys have stopped working and your subscription has been cancelled. Section 3 of the terms asks you to stop using data you have already retrieved.') }}
        </p>

        <p class="text-sm text-subtext">
          {{ $t('Write to') }} <a class="link-text" href="mailto:zemill@heroesprofile.com">zemill@heroesprofile.com</a>
          {{ $t('if you think this is wrong, or you are not sure what we are asking for.') }}
        </p>

        <button
          v-if="currentStanding.dismissible"
          @click="dismissStanding"
          :disabled="dismissing"
          class="btn mt-4 bg-teal hover:bg-lteal disabled:opacity-60"
        >
          <span class="btn-label">{{ dismissing ? $t('Saving…') : $t('Got it') }}</span>
        </button>
      </div>

      <div v-if="receivesTestData" class="bg-surface rounded-panel p-4 md:p-8 border-l-4 border-yellow">
        <h2 class="text-3xl font-bold mb-3">{{ $t('You Are Receiving Test Data') }}</h2>
        <p class="text-sm mb-2">
          {{ $t('Calls to the API return fixed example responses with the correct shape but placeholder values. They do not count against your quota, so you can build and test freely. Rate limits still apply.') }}
        </p>
        <p v-if="!migrated" class="text-sm text-subtext">
          {{ $t('Activating live data will expire your existing API key on the old site. Do that once your integration is ready.') }}
        </p>
      </div>

      <div v-if="account.admin" id="admin-mode" class="bg-surface rounded-panel p-4 md:p-8 border-l-4 border-teal scroll-mt-4">
        <h2 class="text-3xl font-bold mb-3">{{ $t('Admin Mode') }} <span class="text-sm text-lteal">{{ adminMode ? $t('on') : $t('off') }}</span></h2>
        <p class="text-sm text-subtext mb-4">
          {{ $t('While on, calls ignore quota, need no key, and are not held back by migration status. Turn it off to be treated as an ordinary account — the grant stays, so you can switch back.') }}
        </p>
        <tab-button
          tab1text="On"
          tab2text="Off"
          tab1alt="Ignore quota, keys and migration status"
          tab2alt="Be treated as an ordinary account"
          :ignoreclick="true"
          :overridedefaultside="adminMode ? 'left' : 'right'"
          @tab-click="setAdminMode"
        ></tab-button>
      </div>

      <!-- Admins see this whether or not they have migrated: admin mode ignores
           the migration gate, so the live/test switch is meaningful either way. -->
      <div v-if="migrated || account.admin" id="data-mode" class="bg-surface rounded-panel p-4 md:p-8 scroll-mt-4">
        <h2 class="text-3xl font-bold mb-3">{{ $t('Data Mode') }}</h2>

        <template v-if="account.can_use_live_data">
          <p class="text-sm text-subtext mb-4">
            {{ $t('Switch to test data whenever you are building or debugging. Responses become fixed examples and stop counting against your weekly quota.') }}
          </p>
          <tab-button
            tab1text="Live Data"
            tab2text="Test Data"
            tab1alt="Return real data and use quota"
            tab2alt="Return example data and use no quota"
            :ignoreclick="true"
            :overridedefaultside="testMode ? 'right' : 'left'"
            @tab-click="setTestMode"
          ></tab-button>
        </template>

        <template v-else>
          <p class="text-sm text-subtext mb-4">
            {{ $t('You are on test data. Responses are fixed examples and cost no quota, so you can build against the API before paying for it.') }}
            <strong class="text-white">{{ $t('Live data needs an active subscription') }}</strong> {{ $t('— this switch unlocks once you have one.') }}
          </p>
          <custom-button href="/Api/Account/Billing" text="Choose a plan" alt="Choose a plan" class="inline-block"></custom-button>
        </template>
      </div>

      <div v-if="!migrated" id="activate" class="bg-surface rounded-panel p-4 md:p-8 border-l-4 border-teal scroll-mt-4">
        <h2 class="text-3xl font-bold mb-3">{{ activateHeading }}</h2>
        <p class="text-sm mb-2">
          {{ $t('Your calls currently return example data. Activating switches them to real results, and every call starts counting against your weekly quota.') }}
        </p>
        <p v-if="account.has_legacy_token" class="text-sm text-yellow mb-3">
          {{ $t('This immediately expires your existing key on the old API site. It cannot be undone. Do it once your integration is ready to move.') }}
        </p>
        <p v-else class="text-sm text-subtext mb-3">
          {{ $t('You can switch back to example data at any time using the test data toggle.') }}
        </p>

        <button
          :disabled="!keys.length || activating"
          @click="activate"
          class="btn bg-teal hover:bg-lteal disabled:opacity-60"
        >
          <span class="btn-label">{{ activating ? $t('Activating…') : activateHeading }}</span>
        </button>

        <p v-if="!keys.length" class="text-sm text-subtext mt-2">
          {{ $t('Create an API key below first — activating expires your old one.') }}
        </p>
      </div>

      <div v-if="linkerror" class="bg-red/20 text-white rounded px-4 py-3 mb-4">{{ linkerror }}</div>
      <div v-if="notice" class="bg-teal/20 text-white rounded px-4 py-3 mb-4">{{ notice }}</div>
      <div v-if="error" class="bg-red/20 text-white rounded px-4 py-3 mb-4">{{ error }}</div>

      <div id="details" class="bg-surface rounded-panel p-4 md:p-8 scroll-mt-4">
        <h2 class="text-3xl font-bold mb-5">{{ $t('Account Details') }}</h2>

        <table class="w-full rounded-table mb-6">
          <tbody>
            <tr>
              <td class="py-2 px-3 text-sm">{{ $t('Email') }}</td>
              <td class="py-2 px-3">
                {{ account.email }}
                <span v-if="account.email_verified" class="text-sm text-lteal ml-2">{{ $t('Verified') }}</span>
                <template v-else>
                  <span class="text-sm text-yellow ml-2">{{ $t('Not verified') }}</span>
                  <button
                    v-if="!verificationSent"
                    @click="resendVerification"
                    :disabled="sendingVerification"
                    class="link text-sm ml-2"
                  >
                    {{ sendingVerification ? $t('Sending…') : $t('Resend verification email') }}
                  </button>
                  <span v-else class="text-sm text-lteal ml-2">{{ $t('Sent. Check your inbox.') }}</span>
                </template>
              </td>
            </tr>
            <tr>
              <td class="py-2 px-3 text-sm">{{ $t('Member since') }}</td>
              <td class="py-2 px-3">{{ account.member_since ? $formatDate(account.member_since) : $t('Unknown') }}</td>
            </tr>
            <tr>
              <td class="py-2 px-3 text-sm">{{ $t('Plan') }}</td>
              <td class="py-2 px-3">
                {{ account.plans.length ? account.plans.join(', ') : $t('None') }}
                <a href="/Api/Account/Billing" class="inline-flex items-center text-sm ml-2 link-row">{{ $t('Billing') }}</a>
              </td>
            </tr>
          </tbody>
        </table>
        <p v-if="verificationError" class="text-sm text-red mb-4">{{ verificationError }}</p>

        <label class="block text-sm mb-1" for="account-name">{{ $t('Name') }}</label>
        <input
          id="account-name"
          v-model="name"
          type="text"
          maxlength="255"
          class="w-full bg-field text-white rounded px-4 h-12 mb-4"
        />

        <button
          @click="saveName"
          :disabled="savingName"
          class="btn bg-teal hover:bg-lteal disabled:opacity-60"
        >
          <span class="btn-label">{{ savingName ? $t('Saving…') : $t('Save') }}</span>
        </button>

        <p v-if="nameError" class="text-sm text-red mt-2">{{ nameError }}</p>
        <p v-if="nameSaved" class="text-sm text-lteal mt-2">{{ $t('Saved.') }}</p>

        <label class="block text-sm mt-6 mb-1" for="header-display">{{ $t('Show in header') }}</label>
        <select
          id="header-display"
          v-model="headerDisplay"
          @change="saveHeaderDisplay"
          :disabled="savingHeaderDisplay"
          class="bg-field text-white rounded px-4 h-12 border-r-[0.75rem] border-transparent"
        >
          <option value="email">{{ $t('Email') }}</option>
          <option value="name">{{ $t('Name') }}</option>
          <option value="none">{{ $t('Nothing') }}</option>
        </select>

        <p v-if="headerDisplayError" class="text-sm text-red mt-2">{{ headerDisplayError }}</p>
        <p v-if="headerDisplaySaved" class="text-sm text-lteal mt-2">{{ $t('Saved. The header updates on your next page load.') }}</p>

        <h3 class="text-xl font-bold mt-8 mb-2">{{ $t('Change Password') }}</h3>
        <p class="text-sm text-subtext mb-4">
          {{ $t('Forgotten it?') }} <a class="link-text" href="/Api/Password/Forgot">{{ $t('Reset it by email') }}</a> {{ $t('instead.') }}
        </p>

        <label class="block text-sm mb-1" for="current-password">{{ $t('Current password') }}</label>
        <input
          id="current-password"
          v-model="currentPassword"
          type="password"
          autocomplete="current-password"
          class="w-full bg-field text-white rounded px-4 h-12 mb-4"
        />

        <label class="block text-sm mb-1" for="new-password">{{ $t('New password') }}</label>
        <input
          id="new-password"
          v-model="newPassword"
          type="password"
          autocomplete="new-password"
          class="w-full bg-field text-white rounded px-4 h-12 mb-4"
        />

        <label class="block text-sm mb-1" for="new-password-confirmation">{{ $t('Confirm new password') }}</label>
        <input
          id="new-password-confirmation"
          v-model="newPasswordConfirmation"
          type="password"
          autocomplete="new-password"
          class="w-full bg-field text-white rounded px-4 h-12 mb-4"
        />

        <button
          @click="changePassword"
          :disabled="changingPassword"
          class="btn bg-teal hover:bg-lteal disabled:opacity-60"
        >
          <span class="btn-label">{{ changingPassword ? $t('Saving…') : $t('Change password') }}</span>
        </button>

        <p v-if="passwordError" class="text-sm text-red mt-2">{{ passwordError }}</p>
        <p v-if="passwordChanged" class="text-sm text-lteal mt-2">{{ $t('Password changed.') }}</p>
      </div>

      <div id="project" class="bg-surface rounded-panel p-4 md:p-8 scroll-mt-4" :class="{ 'border-l-4 border-yellow': projectRequired }">
        <h2 class="text-3xl font-bold mb-3">{{ $t('Your Project') }}</h2>
        <p v-if="projectRequired" class="mb-4">
          {{ $t('Tell us about your project to carry on using the API.') }}
          <template v-if="account.project_enforce_from">
            {{ $t('From :project_enforce_from, calls from accounts without a project description are refused.', { project_enforce_from: $formatDate(account.project_enforce_from, { dateStyle: 'long' }) }) }}
          </template>
          <template v-else>{{ $t('Until you do, calls made with your keys are refused.') }}</template>
        </p>
        <p class="text-sm text-subtext mb-4">
          {{ $t('What you are building with the API. Required before subscribing, and it is the project the licence in our') }} <a class="link-text" href="/Api/Terms">{{ $t('terms') }}</a> {{ $t('covers — if it changes significantly, update it here. The website is optional: a site, an overlay, a bot\'s page — anywhere our data ends up.') }}
        </p>

        <label class="block text-sm mb-1" for="project-name">{{ $t('Project name') }}</label>
        <input
          id="project-name"
          v-model="projectName"
          type="text"
          maxlength="100"
          class="w-full bg-field text-white rounded px-4 h-12 mb-4"
        />

        <p class="block text-sm mb-1">{{ $t('What it does, who uses it, and how it uses our data') }}</p>
        <standing-editor
          v-model="projectDescription"
          class="project-description"
          :placeholder="$t('For example: a Discord bot for our team\'s server that posts each member\'s recent Storm League matches after they play. Around 15 users, no ads, no paid features.')"
        ></standing-editor>

        <label class="block text-sm mb-1" for="project-website">{{ $t('Website (optional)') }}</label>
        <input
          id="project-website"
          v-model="website"
          type="text"
          placeholder="https://your-project.com"
          class="w-full bg-field text-white rounded px-4 h-12 mb-4"
        />

        <!-- Asked once, with the first description; the Change emails section changes it after -->
        <template v-if="projectFirst">
          <div class="text-sm mb-1">{{ $t('Emails about API changes') }}</div>
          <tab-button
            tab1text="Opt in"
            tab2text="Opt out"
            tab1alt="Get an email when the API changes"
            tab2alt="No emails about API changes"
            :noDefault="true"
            @tab-click="side => changeEmailsChoice = side === 'left'"
          ></tab-button>
          <p class="text-xs text-subtext mt-1 mb-4">{{ $t('An email when we change something you send to or get back from the API. You can change this later under Change emails on this page.') }}</p>
        </template>

        <button
          @click="saveProject"
          :disabled="savingProject"
          class="btn bg-teal hover:bg-lteal disabled:opacity-60"
        >
          <span class="btn-label">{{ savingProject ? $t('Saving…') : $t('Save') }}</span>
        </button>

        <p v-if="projectError" class="text-sm text-red mt-2">{{ projectError }}</p>
        <p v-if="projectSaved" class="text-sm text-lteal mt-2">{{ $t('Saved.') }}</p>
      </div>

      <!-- Until the first project is saved, its form asks instead -->
      <div v-if="!projectFirst" id="change-emails" class="bg-surface rounded-panel p-4 md:p-8 scroll-mt-4">
        <h2 class="text-3xl font-bold mb-3">{{ $t('Change emails') }}</h2>
        <p class="text-sm text-subtext mb-4">
          {{ $t('An email when we change something you send to or get back from the API. Changes to the API as a whole always come; the rest can be limited to the endpoints you use. Every change is also in the') }}
          <a class="link-text" href="/Api/Docs#changelog">{{ $t('change log') }}</a>.
        </p>
        <!-- The choice is kept either way; the digest only goes with plan access -->
        <p v-if="!changeEmailsState.plan_access" class="text-sm text-quest mb-4">{{ $t('Emails start once your account has a plan.') }}</p>

        <tab-button
          tab1text="On"
          tab2text="Off"
          tab1alt="Get an email when the API changes"
          tab2alt="No emails about API changes"
          :overridedefaultside="changeSubscribed ? 'left' : 'right'"
          @tab-click="side => changeSubscribed = side === 'left'"
        ></tab-button>

        <template v-if="changeSubscribed">
          <div class="text-sm mt-4 mb-1">{{ $t('About') }}</div>
          <tab-button
            tab1text="Every endpoint"
            tab2text="Chosen endpoints"
            tab1alt="Changes to every endpoint"
            tab2alt="Only changes to the endpoints you pick"
            :overridedefaultside="changeAllEndpoints ? 'left' : 'right'"
            @tab-click="side => changeAllEndpoints = side === 'left'"
          ></tab-button>

          <div v-if="changeAllEndpoints" class="mt-4">
            <div class="text-sm mb-2">{{ $t('Which changes') }}</div>
            <api-change-filter v-model="changeFilter" :types="changeEmailsState.types"></api-change-filter>
          </div>

          <div v-else class="mt-4">
            <div class="flex flex-wrap items-center gap-3 mb-3">
              <search-input v-model="changeEndpointSearch" placeholder="Filter endpoints" class="w-full sm:w-[20rem]"></search-input>
              <span class="text-sm text-subtext">{{ $t(':count chosen. Each gets every change until you customize it.', { count: Object.keys(changeEndpoints).length }) }}</span>
            </div>
            <!-- In the API docs' sections, in their order -->
            <div class="flex flex-col gap-5 max-h-[32rem] overflow-y-auto">
              <div v-for="group in filteredChangeEndpointGroups" :key="group.name">
                <h3 class="pb-1.5 text-xs leading-[1.17] font-bold uppercase tracking-[0.08em] text-subtext">{{ $t(group.name) }}</h3>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2 items-start">
                  <div v-for="path in group.paths" :key="path" :class="changeCustomizing === path ? 'sm:col-span-2 lg:col-span-3 bg-surface-1 rounded-control p-3' : ''">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                      <label class="flex items-center gap-2">
                        <input type="checkbox" :checked="!!changeEndpoints[path]" @change="toggleChangeEndpoint(path, $event.target.checked)" />
                        <code class="font-mono text-white break-all">{{ path }}</code>
                      </label>
                      <!-- Ticked endpoints get every change until customized -->
                      <button v-if="changeEndpoints[path]" type="button" class="link-text text-xs text-subtext hover:text-lteal" @click="changeCustomizing = changeCustomizing === path ? null : path">{{ changeFilterSummary(changeEndpoints[path]) }}</button>
                    </div>
                    <api-change-filter v-if="changeCustomizing === path && changeEndpoints[path]" v-model="changeEndpoints[path]" :types="changeEmailsState.types" class="mt-3"></api-change-filter>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </template>

        <button
          @click="saveChangeEmails"
          :disabled="savingChangeEmails"
          class="btn bg-teal hover:bg-lteal disabled:opacity-60 mt-4"
        >
          <span class="btn-label">{{ savingChangeEmails ? $t('Saving…') : $t('Save') }}</span>
        </button>

        <p v-if="changeEmailsError" class="text-sm text-red mt-2">{{ changeEmailsError }}</p>
        <p v-if="changeEmailsSaved" class="text-sm text-lteal mt-2">{{ $t('Saved.') }}</p>
      </div>

      <div id="patreon" class="bg-surface rounded-panel p-4 md:p-8 scroll-mt-4">
        <h2 class="text-3xl font-bold mb-5">{{ $t('Patreon') }}</h2>

        <template v-if="patreonLinked">
          <p v-if="account.patreon_plan" class="text-sm mb-4">
            {{ $t('Linked. Your pledge includes the') }} <strong>{{ account.patreon_plan }}</strong> {{ $t('tier at no extra cost — it stacks with any plan you buy, and each endpoint uses whichever allowance is higher.') }}
          </p>
          <p v-else class="text-sm text-subtext mb-4">
            {{ $t('Linked, but your current pledge does not reach a tier that includes API access.') }}
          </p>

          <custom-button @click="unlinkPatreon" :text="'Unlink Patreon'" :alt="'Unlink Patreon'" :size="'small'" :ignoreclick="true"></custom-button>
        </template>

        <template v-else>
          <p class="text-sm text-subtext mb-4">
            {{ $t('Already supporting Heroes Profile on Patreon? Link your account and your pledge includes API access — no need to pay twice.') }}
          </p>

          <a href="/Api/Patreon/Link" class="link">{{ $t('Link Patreon') }}</a>
        </template>
      </div>

      <!-- Player Analytics: any paid plan unlocks it for one linked Battle.net account. The
           Battle.net sign-in returns to #analytics. -->
      <div id="analytics" class="bg-surface rounded-panel p-4 md:p-8 scroll-mt-4">
        <h2 class="text-3xl font-bold mb-3">{{ $t('Player Analytics') }}</h2>
        <p class="text-sm text-subtext mb-4">
          {{ $t('Any paid plan, or a Patreon pledge that includes API access, also unlocks') }}
          <a href="/Analytics" class="link-text">{{ $t('Player Analytics') }}</a> {{ $t('on heroesprofile.com for one Battle.net account: deep replay analysis of that player\'s season games. Link the account you play on.') }}
        </p>

        <div v-if="analyticserror" class="bg-red/20 text-white rounded px-4 py-3 mb-4">{{ analyticserror }}</div>
        <div v-if="analyticsnotice" class="bg-teal/20 text-white rounded px-4 py-3 mb-4">{{ analyticsnotice }}</div>

        <template v-if="analyticsLink.battletag">
          <p class="text-sm mb-2">
            {{ $t('Linked to') }} <strong>{{ analyticsLink.battletag }}</strong> ({{ analyticsLink.region_name }}).
          </p>
          <p class="text-sm mb-4" :class="analyticsLink.paid_plan ? '' : 'text-subtext'">
            {{ analyticsLink.paid_plan
              ? $t('Player Analytics is unlocked for this account while your plan is active.')
              : $t('Player Analytics unlocks for this account once you hold a paid plan.') }}
          </p>
          <custom-button @click="unlinkAnalytics" :text="'Unlink Battle.net'" :alt="'Unlink Battle.net'" :size="'small'" :ignoreclick="true"></custom-button>
        </template>

        <template v-else>
          <!-- No link here: the Battle.net account connected for the Twitch extension is used -->
          <p v-if="analyticsLink.twitch_battletag" class="text-sm mb-2">
            {{ $t('Using') }} <strong>{{ analyticsLink.twitch_battletag }}</strong> {{ $t('(:twitch_region_name), the Battle.net account connected for your Twitch extension.', { twitch_region_name: analyticsLink.twitch_region_name }) }}
          </p>
          <p v-if="analyticsLink.twitch_battletag" class="text-sm mb-4" :class="analyticsLink.paid_plan ? '' : 'text-subtext'">
            {{ analyticsLink.paid_plan
              ? $t('Player Analytics is unlocked for this account while your plan is active. To use a different account, link it below.')
              : $t('Player Analytics unlocks for this account once you hold a paid plan. To use a different account, link it below.') }}
          </p>
        <form action="/Api/Analytics/Battlenet/Link" method="GET" class="flex flex-wrap gap-2 items-end">
          <div class="flex flex-col">
            <label class="text-sm mb-1" for="analytics-region">{{ $t('Region you play in') }}</label>
            <!-- The clear right border moves the browser's arrow in from the edge; padding doesn't -->
            <select id="analytics-region" name="region" v-model="analyticsRegion" class="bg-field text-white rounded px-4 h-12 border-r-[0.75rem] border-transparent">
              <option v-for="(name, id) in analyticsLink.regions" :key="id" :value="id">{{ name }}</option>
            </select>
          </div>
          <button type="submit" class="btn bg-blue hover:bg-lblue">
            <span class="btn-label">{{ analyticsLink.twitch_battletag ? $t('Link a different Battle.net account') : $t('Link Battle.net') }}</span>
          </button>
        </form>
        </template>
      </div>

      <div v-if="newKey" class="bg-surface rounded-panel p-4 md:p-8 bg-teal/20 border-l-4 border-teal">
        <h2 class="text-3xl font-bold mb-3">{{ $t('Copy Your New Key Now') }}</h2>
        <p class="text-sm mb-3">
          {{ $t('This is the only time it will be shown. We store a hash of it, so it cannot be retrieved again. If you lose it, revoke the key and create another.') }}
        </p>
        <div class="flex flex-wrap gap-2 items-center">
          <code class="bg-surface-1 rounded px-3 py-2 break-all grow">{{ newKey.plain_text }}</code>
          <custom-button @click="copyKey" :text="copied ? $t('Copied') : $t('Copy')" :alt="'Copy key'" :size="'small'" :ignoreclick="true"></custom-button>
        </div>
      </div>

      <div id="keys" class="bg-surface rounded-panel p-4 md:p-8 scroll-mt-4">
        <h2 class="text-3xl font-bold mb-5">{{ $t('API Keys') }}</h2>

        <form @submit.prevent="createKey" class="flex flex-wrap gap-2 items-end mb-6">
          <div class="flex flex-col grow">
            <label for="keyname" class="text-sm mb-1">{{ $t('Name this key') }}</label>
            <input
              class="w-full bg-field text-white rounded px-4 h-12"
              type="text"
              id="keyname"
              v-model="keyName"
              :placeholder="$t('e.g. my-dashboard')"
              maxlength="255"
              required
            >
          </div>
          <button
            :disabled="isLoading || !keyName"
            type="submit"
            class="btn bg-blue hover:bg-lblue disabled:opacity-60"
          >
            <span class="btn-label">{{ $t('Create Key') }}</span>
          </button>
        </form>

        <p v-if="!keys.length" class="text-sm text-subtext">
          {{ $t('You have no active keys. Create one above to start using the API.') }}
        </p>
        <table v-else class="w-full rounded-table">
          <thead>
            <tr>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Name') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Created') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Last Used') }}</th>
              <th class="py-2 px-3 text-left text-sm"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="key in keys" :key="key.id">
              <td class="py-2 px-3">{{ key.name }}</td>
              <td class="py-2 px-3">{{ $formatDate(key.created_at) }}</td>
              <td class="py-2 px-3">{{ key.last_used_at || $t('Never') }}</td>
              <td class="py-2 px-3 text-right">
                <custom-button @click="revokeKey(key)" :text="'Revoke'" :alt="'Revoke key'" :size="'small'" :color="'red'" :ignoreclick="true"></custom-button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div id="usage" class="bg-surface rounded-panel p-4 md:p-8 scroll-mt-4">
        <h2 class="text-3xl font-bold mb-5">{{ $t('This Week\'s Usage') }}</h2>
        <api-usage-table :usage="usage" :compact="true"></api-usage-table>
      </div>

      <api-twitch-settings
        v-if="twitch"
        :initialchannel="twitch.channel"
        :regions="twitch.regions"
        :maxdelay="twitch.max_delay"
        :listingdays="twitch.directory_active_days"
        :notice="twitchnotice"
        :linkerror="twitcherror"
      ></api-twitch-settings>

      <div v-else id="twitch" class="bg-surface rounded-panel p-4 md:p-8 border-l-4 border-yellow scroll-mt-4">
        <h2 class="text-3xl font-bold mb-3">{{ $t('Twitch Extension — Coming Soon') }}</h2>
        <p class="text-sm mb-2">
          {{ $t('Our Twitch extension is waiting on review by Twitch before it can go live. Please do not subscribe just for the extension until we announce it, or until its settings appear in this section.') }}
        </p>
        <p class="text-sm text-subtext">
          {{ $t('The extension comes with a free trial, so once it is live you will be able to try it from here before paying.') }}
        </p>
      </div>
    </div>
    </div>
  </div>
</template>

<script>
import { defineAsyncComponent } from 'vue';
import { RETURN_SECTION_KEY } from './ApiLogin.vue';

export default {
  name: 'ApiAccount',
  components: {
    StandingEditor: defineAsyncComponent(() => import('../../admin/StandingEditor.vue')),
  },
  props: {
    account: {
      type: Object,
      required: true
    },
    initialkeys: {
      type: Array,
      default: () => [],
    },
    usage: {
      type: Array,
      default: () => [],
    },
    notice: {
      type: String,
      default: null,
    },
    // A warning, suspension or termination — at most one, and null when the account
    // is in good standing.
    standing: {
      type: Object,
      default: null,
    },
    linkerror: {
      type: String,
      default: null,
    },
    // The Twitch extension section: channel, regions and delay ceiling. Null while
    // the extension is not open to everyone, which hides the section.
    twitch: {
      type: Object,
      default: null,
    },
    twitchnotice: {
      type: String,
      default: null,
    },
    twitcherror: {
      type: String,
      default: null,
    },
    // The Player Analytics section: linked Battle.net account, regions, and whether a paid plan unlocks it
    analytics: {
      type: Object,
      default: () => ({ regions: {} }),
    },
    analyticsnotice: {
      type: String,
      default: null,
    },
    analyticserror: {
      type: String,
      default: null,
    },
    // The API change email opt-in (ChangeEmailsController::section)
    changeEmails: {
      type: Object,
      default: () => ({ plan_access: false, subscribed: false, all_endpoints: true, filter: null, endpoints: {}, types: [], endpoint_groups: [] }),
    },
  },
  data(){
    return {
      infoText: this.account.email,
      keys: [...this.initialkeys],
      keyName: '',
      newKey: null,
      isLoading: false,
      copied: false,
      error: null,
      testMode: this.account.test_mode,
      patreonLinked: this.account.patreon_linked,
      analyticsLink: { ...this.analytics },
      analyticsRegion: this.analytics.region ? String(this.analytics.region) : '1',
      adminMode: this.account.admin_mode,
      receivesTestData: this.account.receives_test_data,
      migrated: this.account.migrated,
      activating: false,
      currentStanding: this.standing,
      dismissing: false,
      website: this.account.website || '',
      projectName: this.account.project_name || '',
      projectDescription: this.account.project_description || '',
      projectRequired: this.account.project_required,
      savingProject: false,
      projectSaved: false,
      projectError: null,
      projectFirst: !(this.account.project_name && this.account.project_description),
      changeEmailsChoice: null,
      changeEmailsState: { ...this.changeEmails },
      changeSubscribed: this.changeEmails.subscribed,
      changeAllEndpoints: this.changeEmails.all_endpoints,
      changeEndpoints: this.cloneEndpointFilters(this.changeEmails.endpoints),
      changeFilter: { ...(this.changeEmails.filter || this.allChangesFilter()) },
      changeCustomizing: null,
      changeEndpointSearch: '',
      savingChangeEmails: false,
      changeEmailsSaved: false,
      changeEmailsError: null,
      name: this.account.name || '',
      savingName: false,
      nameSaved: false,
      nameError: null,
      headerDisplay: this.account.header_display,
      savingHeaderDisplay: false,
      headerDisplaySaved: false,
      headerDisplayError: null,
      currentPassword: '',
      newPassword: '',
      newPasswordConfirmation: '',
      changingPassword: false,
      passwordChanged: false,
      passwordError: null,
      sendingVerification: false,
      verificationSent: false,
      verificationError: null,
    }
  },
  computed: {
    // The cards listed in the sidebar, in page order
    sectionTopics() {
      return [
        this.account.admin && { id: 'admin-mode', label: 'Admin Mode' },
        (this.migrated || this.account.admin) && { id: 'data-mode', label: 'Data Mode' },
        !this.migrated && { id: 'activate', label: this.activateHeading },
        { id: 'details', label: 'Account Details' },
        { id: 'project', label: 'Your Project' },
        !this.projectFirst && { id: 'change-emails', label: 'Change emails' },
        { id: 'patreon', label: 'Patreon' },
        { id: 'analytics', label: 'Player Analytics' },
        { id: 'keys', label: 'API Keys' },
        { id: 'usage', label: 'This Week\'s Usage' },
        { id: 'twitch', label: 'Twitch Extension' },
      ].filter(Boolean);
    },
    filteredChangeEndpointGroups() {
      const term = this.changeEndpointSearch.trim().toLowerCase();
      const groups = this.changeEmailsState.endpoint_groups || [];
      if (!term) return groups;
      return groups
        .map(group => ({ ...group, paths: group.paths.filter(path => path.toLowerCase().includes(term)) }))
        .filter(group => group.paths.length);
    },
    // Accounts registered here have no old key, so there is nothing to migrate.
    activateHeading(){
      return this.account.has_legacy_token ? this.$t('Migrate Account') : this.$t('Activate Live Data');
    },
    standingHeading(){
      if(!this.currentStanding){
        return '';
      }

      if(this.currentStanding.type === 'warning'){
        return this.$t('Action Needed');
      }

      return this.currentStanding.type === 'termination'
        ? this.$t('Your API Access Has Been Closed')
        : this.$t('Your API Access Is Suspended');
    },
  },
  // Signed in from /Api/Login#twitch (or another section): open that section, as the link meant to
  mounted() {
    let section = null;
    try {
      section = sessionStorage.getItem(RETURN_SECTION_KEY);
      sessionStorage.removeItem(RETURN_SECTION_KEY);
    } catch (error) {
      return;
    }
    if (!section || window.location.hash) {
      return;
    }
    const target = document.getElementById(section);
    if (target) {
      history.replaceState(null, '', '#' + section);
      this.$nextTick(() => target.scrollIntoView());
    }
  },
  methods: {
    async saveName(){
      this.savingName = true;
      this.nameError = null;
      this.nameSaved = false;

      try {
        const response = await this.$axios.post('/api/v1/account/name', { name: this.name });
        this.name = response.data.name;
        this.nameSaved = true;
      } catch (error) {
        this.nameError = this.firstError(error);
      } finally {
        this.savingName = false;
      }
    },
    async saveHeaderDisplay(){
      this.savingHeaderDisplay = true;
      this.headerDisplayError = null;
      this.headerDisplaySaved = false;

      try {
        const response = await this.$axios.post('/api/v1/account/header-display', { header_display: this.headerDisplay });
        this.headerDisplay = response.data.header_display;
        this.headerDisplaySaved = true;
      } catch (error) {
        this.headerDisplayError = this.firstError(error);
      } finally {
        this.savingHeaderDisplay = false;
      }
    },
    async changePassword(){
      this.changingPassword = true;
      this.passwordError = null;
      this.passwordChanged = false;

      try {
        await this.$axios.post('/api/v1/account/password', {
          current_password: this.currentPassword,
          password: this.newPassword,
          password_confirmation: this.newPasswordConfirmation,
        });
        this.currentPassword = '';
        this.newPassword = '';
        this.newPasswordConfirmation = '';
        this.passwordChanged = true;
      } catch (error) {
        this.passwordError = this.firstError(error);
      } finally {
        this.changingPassword = false;
      }
    },
    async resendVerification(){
      this.sendingVerification = true;
      this.verificationError = null;

      try {
        await this.$axios.post('/api/v1/account/email/resend');
        this.verificationSent = true;
      } catch (error) {
        this.verificationError = this.firstError(error);
      } finally {
        this.sendingVerification = false;
      }
    },
    firstError(error){
      if(error.response?.status === 429){
        return this.$t('Too many attempts. Wait a minute and try again.');
      }

      const errors = error.response?.data?.errors;

      return errors
        ? Object.values(errors).flat()[0]
        : (error.response?.data?.error || this.$t('Could not save that. Please try again.'));
    },
    async saveProject(){
      this.savingProject = true;
      this.projectError = null;
      this.projectSaved = false;

      if (this.projectFirst && this.changeEmailsChoice === null) {
        this.projectError = this.$t('Choose whether to get emails about API changes.');
        this.savingProject = false;
        return;
      }

      try {
        const response = await this.$axios.post('/api/v1/account/project', {
          project_name: this.projectName,
          project_description: this.projectDescription,
          website: this.website,
          ...(this.projectFirst ? { change_emails: this.changeEmailsChoice } : {}),
        });
        // Echoed back so the boxes show what was actually stored, trimming included.
        this.projectName = response.data.project_name || '';
        this.projectDescription = response.data.project_description || '';
        this.website = response.data.website || '';
        this.projectRequired = false;
        this.projectSaved = true;
        if (this.projectFirst) {
          this.projectFirst = false;
          this.applyChangeEmails(response.data.change_emails);
        }
      } catch (error) {
        const errors = error.response?.data?.errors;
        this.projectError = errors
          ? Object.values(errors).flat()[0]
          : (error.response?.data?.error || this.$t('Could not save that. Please try again.'));
      } finally {
        this.savingProject = false;
      }
    },
    allChangesFilter(){
      return { types: [...(this.changeEmails.types || [])], breaking_only: false };
    },
    cloneEndpointFilters(endpoints){
      return Object.fromEntries(Object.entries(endpoints || {}).map(([path, filter]) => [path, { types: [...filter.types], breaking_only: filter.breaking_only }]));
    },
    toggleChangeEndpoint(path, on){
      const next = { ...this.changeEndpoints };
      if (on) {
        next[path] = this.allChangesFilter();
      } else {
        delete next[path];
        if (this.changeCustomizing === path) this.changeCustomizing = null;
      }
      this.changeEndpoints = next;
    },
    // The link beside a ticked endpoint: what it gets, and opens the choice
    changeFilterSummary(filter){
      const all = filter.types.length === (this.changeEmailsState.types || []).length;
      if (all && !filter.breaking_only) return this.$t('Every change · customize');
      if (all) return this.$t('Breaking changes · customize');
      const kinds = this.$t(':count kinds', { count: filter.types.length });
      return (filter.breaking_only ? this.$t('Breaking, :kinds', { kinds }) : kinds) + ' · ' + this.$t('customize');
    },
    applyChangeEmails(state){
      this.changeEmailsState = { ...state };
      this.changeSubscribed = state.subscribed;
      this.changeAllEndpoints = state.all_endpoints;
      this.changeEndpoints = this.cloneEndpointFilters(state.endpoints);
      this.changeFilter = { ...state.filter };
      this.changeCustomizing = null;
    },
    async saveChangeEmails(){
      this.savingChangeEmails = true;
      this.changeEmailsError = null;
      this.changeEmailsSaved = false;

      try {
        const response = await this.$axios.post('/api/v1/account/change-emails', {
          subscribed: this.changeSubscribed,
          all_endpoints: this.changeAllEndpoints,
          filter: this.changeAllEndpoints ? this.changeFilter : null,
          endpoints: this.changeAllEndpoints ? [] : Object.entries(this.changeEndpoints).map(([path, filter]) => ({ path, ...filter })),
        });
        this.applyChangeEmails(response.data);
        this.changeEmailsSaved = true;
      } catch (error) {
        const errors = error.response?.data?.errors;
        this.changeEmailsError = errors
          ? Object.values(errors).flat()[0]
          : (error.response?.data?.message || this.$t('Could not save that. Please try again.'));
      } finally {
        this.savingChangeEmails = false;
      }
    },
    // Only warnings can be dismissed. The banner clears optimistically — a failed
    // write means they see it again next visit, which is the harmless direction.
    async dismissStanding(){
      this.dismissing = true;

      try {
        await this.$axios.post('/api/v1/account/warning/acknowledge');
        this.currentStanding = null;
      } catch (error) {
        this.error = this.$t('Could not dismiss that. Please try again.');
      } finally {
        this.dismissing = false;
      }
    },
    async unlinkAnalytics(){
      this.error = null;

      try {
        await this.$axios.post('/Api/Analytics/Battlenet/Unlink');
        this.analyticsLink = { ...this.analyticsLink, battletag: null, region: null, region_name: null };
      } catch (error) {
        this.error = this.$t('Could not unlink Battle.net. Please try again.');
      }
    },
    async unlinkPatreon(){
      this.error = null;

      try {
        await this.$axios.post('/Api/Patreon/Unlink');
        this.patreonLinked = false;
        // The granted tier came from the pledge, so the page's copy is now wrong.
        window.location.reload();
      } catch (error) {
        this.error = this.$t('Could not unlink Patreon. Please try again.');
      }
    },
    async activate(){
      const warning = this.account.has_legacy_token
        ? this.$t('Activate live data? This expires your existing key on the old API site immediately and cannot be undone.')
        : this.$t('Activate live data? Calls will return real results and start using your weekly quota.');

      if(!confirm(warning)){
        return;
      }

      this.activating = true;
      this.error = null;

      try {
        const response = await this.$axios.post('/api/v1/account/migrate');

        this.migrated = response.data.migrated;
        this.receivesTestData = response.data.receives_test_data;
      } catch (e) {
        this.error = e.response?.data?.error || this.$t('Could not activate live data. Please try again.');
      }

      this.activating = false;
    },
    async setAdminMode(side) {
      const enabled = side === 'left';

      if (enabled === this.adminMode) {
        return;
      }

      try {
        const response = await this.$axios.post('/api/v1/account/admin-mode', {
          admin_mode: enabled,
        });

        this.adminMode = response.data.admin_mode;
      } catch (error) {
        // Left as it was; the switch reflects the server, not the click.
      }
    },

    async setTestMode(side){
      const enabled = side === 'right';

      if(enabled === this.testMode){
        return;
      }

      this.error = null;

      try {
        const response = await this.$axios.post('/api/v1/account/test-mode', {
          test_mode: enabled,
        });

        this.testMode = response.data.test_mode;
        this.receivesTestData = response.data.receives_test_data;
      } catch (error) {
        // The server refuses live data without a plan. Say why rather than
        // offering a retry that cannot succeed.
        this.error = error.response?.data?.error || this.$t('Could not change data mode. Please try again.');
      }
    },
    async createKey(){
      this.isLoading = true;
      this.error = null;

      try {
        const response = await this.$axios.post('/api/v1/account/keys', {
          name: this.keyName,
        });

        this.newKey = response.data.key;
        this.keys.unshift(response.data.key);
        this.keyName = '';
        this.copied = false;
      } catch (error) {
        this.error = error.response?.data?.error
          || error.response?.data?.message
          || this.$t('Could not create the key. Please try again.');
      }

      this.isLoading = false;
    },
    async revokeKey(key){
      if(!confirm(this.$t('Revoke ":name"? Anything using it will stop working immediately.', { name: key.name }))){
        return;
      }

      this.error = null;

      try {
        await this.$axios.post('/api/v1/account/keys/revoke', { id: key.id });
        this.keys = this.keys.filter(k => k.id !== key.id);

        if(this.newKey && this.newKey.id === key.id){
          this.newKey = null;
        }
      } catch (error) {
        this.error = error.response?.data?.error || this.$t('Could not revoke the key. Please try again.');
      }
    },
    copyKey(){
      navigator.clipboard.writeText(this.newKey.plain_text).then(() => {
        this.copied = true;
        setTimeout(() => { this.copied = false; }, 3000);
      });
    },
  },
}
</script>
