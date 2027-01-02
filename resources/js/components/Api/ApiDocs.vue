<template>
  <!-- 60px above the header, as the Figma; the main site gets it from the saved-players bar, which the API has none of -->
  <div class="md:pt-[3.75rem] pb-16">
    <scroll-to-top></scroll-to-top>

    <page-heading heading="Docs" subheading="Every endpoint, generated from the routes"></page-heading>

    <div v-if="!spec" class="mx-auto max-w-[56.25rem] px-4 mt-8">
      <div class="bg-surface rounded-panel p-8">
        <h2 class="text-lg mb-2">{{ $t('The specification has not been built yet') }}</h2>
        <p class="text-sm mb-4">{{ $t('Run') }} <code class="text-lteal">php artisan api:build-spec</code> {{ $t('and reload.') }}</p>
      </div>
    </div>

    <!-- As the Figma's API Docs: a sidebar card beside the main column, both on the page's 120rem grid -->
    <div v-else class="max-w-[120rem] mx-auto mt-2 px-4 md:px-8 flex gap-8 items-start">

      <!--
        Bounded to the viewport and scrollable in its own right. Sticky alone
        pins it, and anything past the fold then has nothing left to scroll.
      -->
      <nav class="hidden md:flex flex-col gap-5 w-[23.75rem] shrink-0 sticky top-4 max-h-[calc(100vh-2rem)] overflow-y-auto bg-surface rounded-panel px-4 py-6">
        <label class="flex items-center gap-3 h-[3.75rem] w-full max-w-[20rem] px-4 rounded bg-surface-3 shrink-0 cursor-text">
          <basil-icon name="search" class="text-2xl text-lteal"></basil-icon>
          <input
            v-model="search"
            type="text"
            :placeholder="$t('Filter endpoints')"
            class="min-w-0 flex-1 bg-transparent text-xl text-white placeholder:text-subtext outline-none"
          />
        </label>

        <!-- The section being read is marked (activeId, kept by the observer in mounted) -->
        <div v-if="!search" class="flex flex-col gap-0.5">
          <a href="#getting-started" :class="navRowClass('getting-started')" @click="pickSection('getting-started')">{{ $t('Getting started') }}</a>
          <a v-if="changelog.length" href="#changelog" :class="navRowClass('changelog')" @click="pickSection('changelog'); $refs.changelog.show()">{{ $t('Change log') }}</a>
          <a v-if="variables.length" href="#variables" :class="navRowClass('variables')" @click="pickSection('variables')">{{ $t('Variables') }}</a>
        </div>

        <div v-for="group in groups" :key="group.name" class="flex flex-col gap-0.5">
          <h3 class="pl-3 pb-1.5 text-xs leading-[1.17] font-bold uppercase tracking-[0.08em] text-subtext">{{ $t(group.name) }}</h3>
          <a v-for="op in group.operations" :key="op.id" :href="'#' + op.id" @click="pickSection(op.id)" :class="[navRowClass(op.id), 'font-mono !leading-[1.33] break-all']">{{ op.path }}</a>
        </div>
      </nav>

      <div class="grow min-w-0 flex flex-col gap-8">

        <!--
          Admins only. Both switches exist on the account page too; they are
          mirrored here because this is where calls are actually run, and going
          back and forth to change what a call returns is the whole friction.
        -->
        <div v-if="state && state.admin" class="bg-surface rounded-panel p-6 flex flex-wrap items-center gap-6">
          <div>
            <div class="text-sm mb-1">{{ $t('Admin mode') }}</div>
            <tab-button
              tab1text="On"
              tab2text="Off"
              tab1alt="Ignore quota, keys and migration status"
              tab2alt="Be treated as an ordinary account"
              :ignoreclick="true"
              :overridedefaultside="state.admin_mode ? 'left' : 'right'"
              @tab-click="setAdminMode"
            ></tab-button>
          </div>

          <div>
            <div class="text-sm mb-1">{{ $t('Data') }}</div>
            <tab-button
              tab1text="Live"
              tab2text="Test"
              tab1alt="Return real data"
              tab2alt="Return example data"
              :ignoreclick="true"
              :overridedefaultside="state.test_mode ? 'right' : 'left'"
              @tab-click="setTestMode"
            ></tab-button>
          </div>

          <p class="text-xs text-gray-medium max-w-[26.25rem]">
            <template v-if="state.admin_mode">
              {{ $t('Calls skip quota and need no key. Turn admin mode off to see exactly what a customer on your plan would get.') }}
            </template>
            <template v-else>
              {{ $t('Being treated as an ordinary account — quota, key and migration status all apply.') }}
            </template>
          </p>
        </div>

        <p v-if="!groups.length" class="text-sm text-gray-medium">{{ $t('Nothing matches ":search".', { search: search }) }}</p>

        <section v-if="!search" id="getting-started" class="bg-surface rounded-panel p-8 flex flex-col gap-5 scroll-mt-4 text-[max(1.0625rem,16px)] leading-[1.55] text-subtext">
          <h2 class="text-3xl font-bold text-white leading-[1.17]">{{ $t('Getting started') }}</h2>

          <h3 class="text-xl font-bold text-white leading-[1.17]">{{ $t('Base URL') }}</h3>
          <p>
            {{ $t('Every endpoint on this page is relative to') }}
            <code class="font-mono text-base text-lteal break-all">{{ baseUrl }}</code>.
          </p>
          <p>
            <code class="font-mono text-base text-white">/heroes</code> {{ $t('means') }} <code class="font-mono text-base text-white break-all">{{ baseUrl }}/heroes</code> {{ $t('— not') }}
            <code class="font-mono text-base text-white break-all">https://www.heroesprofile.com/heroes</code>{{ $t(', which is the website.') }}
          </p>

          <h3 class="text-xl font-bold text-white leading-[1.17]">{{ $t('Authentication') }}</h3>
          <p>
            {{ $t('Create a key on your') }} <a href="/Api/Account" class="link-text text-lteal hover:text-white">{{ $t('account page') }}</a> {{ $t('and send it with every call as') }} <code class="font-mono text-base text-lteal">Authorization: Bearer &lt;key&gt;</code>{{ $t('. Endpoints marked') }} <span class="text-base font-semibold text-quest">{{ $t('no key needed') }}</span>
            {{ $t('are the exception.') }}
          </p>

          <h3 class="text-xl font-bold text-white leading-[1.17]">{{ $t('Language') }}</h3>
          <p>
            {{ $t('Add') }} <code class="font-mono text-base text-lteal">lang</code> {{ $t('to any call, such as') }} <code class="font-mono text-base text-lteal">?lang=ko</code>{{ $t(', for names and error messages in that language. Hero, map, talent, role, game type and award names keep their English field and gain a') }} <code class="font-mono text-base text-lteal">_localized</code> {{ $t('one beside it, such as') }} <code class="font-mono text-base text-lteal">hero</code> {{ $t('and') }} <code class="font-mono text-base text-lteal">hero_localized</code>{{ $t('. Send the English names back as parameters. Error codes never change.') }}
          </p>

          <h3 class="text-xl font-bold text-white leading-[1.17]">{{ $t('Patches') }}</h3>
          <p>
            {{ $t('Global statistics cover the last two major patches: the current one and the one before it. When a new major patch comes out, the oldest drops off. Asking for anything older answers') }} <code class="font-mono text-base text-lteal">timeframe_unavailable</code>{{ $t('. The website has every patch back to 2014.') }}
            <code class="font-mono text-base text-lteal">/patches</code> {{ $t('lists the patches, and its') }} <code class="font-mono text-base text-lteal">oldest_patch</code> {{ $t('the first build each endpoint accepts today.') }}
          </p>

          <h3 class="text-xl font-bold text-white leading-[1.17]">{{ $t('Example') }}</h3>
          <pre class="bg-surface-1 border border-surface-3 rounded-control px-6 py-[1.125rem] font-mono text-[max(0.9375rem,14px)] leading-[1.65] text-white overflow-x-auto"><span class="text-quest">curl</span> -H <span class="text-win">"Authorization: Bearer &lt;key&gt;"</span>   <span class="text-win">"{{ baseUrl }}/heroes"</span></pre>

          <h3 class="text-xl font-bold text-white leading-[1.17]">{{ $t('Use with an AI assistant') }}</h3>
          <p>{{ $t('This whole page as one Markdown file. Give it to an AI assistant and ask it to write your API calls. The OpenAPI file is for developer tools such as Postman, and is too large for most AI assistants.') }}</p>
          <div class="flex flex-wrap gap-3">
            <custom-button href="/Api/Docs/llm.md?download=1" :text="$t('Download Markdown')" :alt="$t('Download Markdown')" size="small" color="teal"></custom-button>
            <custom-button :text="copied === 'llm' ? $t('Copied') : $t('Copy Markdown link')" :alt="$t('Copy Markdown link')" size="small" color="blue" :ignoreclick="true" @click="copyText(markdownUrl, 'llm')"></custom-button>
            <custom-button href="/Api/Docs/openapi.json" :text="$t('Download OpenAPI JSON')" :alt="$t('Download OpenAPI JSON')" size="small" color="blue"></custom-button>
          </div>
        </section>

        <api-changelog
          v-if="changelog.length && !search"
          ref="changelog"
          :entries="changelog"
          :operations="operations"
        ></api-changelog>

        <api-variables
          v-if="variables.length && !search"
          :variables="variables"
          :linked-from="linkedFrom"
        ></api-variables>

        <!-- Endpoints aren't in the Figma yet: each group is a card like Variables, each endpoint a card inside it -->
        <section v-for="group in groups" :key="group.name" class="bg-surface rounded-panel p-8 flex flex-col gap-5">
          <h2 class="text-3xl leading-[1.17] font-bold">{{ $t(group.name) }}</h2>

          <article
            v-for="op in group.operations"
            :key="op.id"
            :id="op.id"
            class="bg-surface-1 rounded-control px-7 py-6 scroll-mt-4"
          >
            <div class="flex flex-wrap items-baseline gap-3 mb-2">
              <span class="bg-teal text-white rounded-md px-2.5 py-[0.1875rem] text-[max(0.8125rem,12px)] font-medium uppercase">{{ op.method }}</span>
              <code class="font-mono font-medium text-lg text-white break-all">{{ baseUrl }}{{ op.path }}</code>
              <span v-if="!op.secured" class="text-base font-semibold text-quest">{{ $t('no key needed') }}</span>
            </div>

            <p class="text-[max(1.0625rem,16px)] leading-[1.55] text-subtext mb-4">{{ $t(op.summary) }}</p>

            <!-- The page this endpoint answers for. Faster than any description at
                 showing what the data is — go and look at it.

                 Player and match pages are addressed by BattleTag or replay ID, so
                 those are shown as a pattern rather than linked: a link with the
                 placeholders still in it would just 404. -->
            <p v-if="op.sitePage" class="text-sm mb-4">
              {{ $t('Powers') }}
              <a
                v-if="!op.sitePage.includes('{')"
                :href="op.sitePage"
                target="_blank"
                rel="noopener"
                class="link break-all"
              >heroesprofile.com{{ op.sitePage }}</a>
              <code v-else class="text-lteal break-all">heroesprofile.com{{ op.sitePage }}</code>
              {{ $t('— the same data, filtered the same way.') }}
            </p>

            <p v-if="op.quotaKey" class="text-xs text-gray-medium mb-4">
              {{ $t('Counts against your') }} <code class="text-lteal">{{ op.quotaKey }}</code> {{ $t('allowance.') }}
            </p>

            <p v-if="op.rateLimit" class="text-xs text-gray-medium mb-4">
              {{ $t(op.rateLimit) }}
            </p>

            <template v-if="op.parameters.length">
              <h3 class="text-xl font-bold mb-3">{{ $t('Parameters') }}</h3>
              <table class="w-full rounded-table mb-4">
                <thead>
                  <tr>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Name') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('In') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Type') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Description') }}</th>
                    <th class="py-2 px-3 text-left text-sm">{{ $t('Value') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="p in op.parameters" :key="p.name">
                    <td class="py-2 px-3">
                      {{ p.name }}
                      <div v-if="p.required" class="text-xs">{{ $t('required') }}</div>
                    </td>
                    <td class="py-2 px-3">{{ p.in }}</td>
                    <td class="py-2 px-3">
                      {{ p.schema && p.schema.type }}
                      <template v-if="p.schema && p.schema.enum">
                        <a
                          v-if="listedInVariables(p)"
                          :href="'#variable-' + p.name" class="inline-flex items-center text-xs link-row">{{ $t(':length values — see Variables', { length: p.schema.enum.length }) }}</a>
                        <div v-else class="text-xs break-all max-w-[15rem]">{{ p.schema.enum.join(', ') }}</div>
                      </template>
                    </td>
                    <td class="py-2 px-3">
                      {{ $t(p.description) }}
                      <div v-if="p.example !== undefined" class="text-xs">{{ $t('e.g.') }} {{ p.example }}</div>
                    </td>
                    <td class="py-2 px-3">
                      <select
                        v-if="p.schema && p.schema.enum"
                        v-model="values[op.id][p.name]"
                        class="w-full min-w-[12.5rem] text-black rounded p-1 text-sm"
                      >
                        <option value=""></option>
                        <option v-for="choice in p.schema.enum" :key="choice" :value="choice">{{ choice }}</option>
                      </select>
                      <input
                        v-else
                        v-model="values[op.id][p.name]"
                        type="text"
                        :placeholder="p.example !== undefined ? String(p.example) : ''"
                        class="w-full min-w-[12.5rem] text-black rounded p-1 text-sm"
                      />
                    </td>
                  </tr>
                </tbody>
              </table>
            </template>

            <div class="mb-4">
              <div v-if="!authenticated" class="text-sm text-gray-medium">
                <a href="/Api/Login" class="link-text">{{ $t('Sign in') }}</a> {{ $t('to run this endpoint from here.') }}
              </div>

              <!-- The Try endpoint only issues GET. -->
              <div v-else-if="op.method !== 'get'" class="text-sm text-gray-medium">
                {{ $t('This endpoint changes data, so it cannot be run from here.') }}
              </div>

              <template v-else>
                <div class="flex flex-wrap items-center gap-3 mb-2">
                  <custom-button
                    :text="running === op.id ? $t('Running…') : $t('Execute')"
                    :alt="'Run ' + op.path"
                    size="small"
                    color="teal"
                    :ignoreclick="true"
                    :disabled="running === op.id"
                    @click="execute(op)"
                  ></custom-button>
                  <span class="text-xs text-gray-medium">
                    <template v-if="state && state.admin_mode">{{ $t('Runs as admin — no key, no quota.') }}</template>
                    <template v-else>{{ $t('Runs against your account and spends one call.') }}</template>
                  </span>
                </div>

                <div v-if="running === op.id" class="mt-3">
                  <loading-component :compact="true" :textoverride="true">
                    {{ $t('Calling :path', { path: op.path }) }}
                  </loading-component>
                </div>

                <div v-else-if="results[op.id]" class="mt-3">
                  <div class="flex flex-wrap items-baseline gap-3 text-sm mb-1">
                    <span :class="results[op.id].status < 300 ? 'text-lteal' : 'text-lred'">
                      {{ $t('HTTP :status', { status: results[op.id].status }) }}
                    </span>
                    <span v-if="results[op.id].headers['x-hp-data-source'] === 'fixture'" class="bg-yellow text-black rounded px-2 py-1 text-xs">
                      {{ $t('example data — your account is on test data') }}
                    </span>
                  </div>

                  <p v-if="results[op.id].public_url" class="text-xs break-all mb-2">
                    <span class="text-gray-medium">{{ $t('Request URL') }}</span>
                    <!-- Carries its own scheme: it comes from the spec's declared
                         server, so it is exactly the base URL the docs advertise. -->
                    <code class="text-lteal break-all">{{ results[op.id].public_url }}</code>
                  </p>

                  <div class="relative">
                    <button
                      class="absolute top-2 right-8 bg-lighten hover:bg-teal transition-colors rounded px-2 py-1 text-xs"
                      :title="copied === op.id ? $t('Copied') : $t('Copy response')"
                      :aria-label="copied === op.id ? $t('Copied') : $t('Copy response')"
                      @click="copy(op)"
                    >
                      <basil-icon :name="copied === op.id ? 'check' : 'share'"></basil-icon>
                    </button>

                    <pre class="bg-surface border border-surface-3 rounded-control p-4 pr-20 font-mono text-xs overflow-x-auto max-h-96">{{ pretty(results[op.id].body) }}</pre>
                  </div>
                </div>
              </template>
            </div>

            <h3 class="text-xl font-bold mb-3">{{ $t('Responses') }}</h3>
            <div v-for="response in op.responses" :key="response.status" class="mb-3">
              <div class="flex flex-wrap items-baseline gap-2 text-sm">
                <span :class="response.status.startsWith('2') ? 'text-lteal' : 'text-yellow'">{{ response.status }}</span>
                <span class="text-gray-medium">{{ response.contentType }}</span>
              </div>
              <p class="text-sm">{{ $t(response.description) }}</p>
              <api-schema-tree v-if="response.schema" :schema="response.schema"></api-schema-tree>
            </div>

            <!-- This endpoint's entries from the change log, closed like its rows -->
            <div v-if="changesByPath[op.path]" class="mt-5 pt-4 border-t border-gray-dark">
              <button type="button" :aria-expanded="!!openChanges[op.id]" class="w-full text-left flex items-center gap-4 font-medium hover:text-lteal transition-colors" @click="openChanges = { ...openChanges, [op.id]: !openChanges[op.id] }">
                <span class="flex-1 min-w-0 text-xl font-bold">{{ $t('Changes') }}</span>
                <span class="text-sm font-normal text-subtext whitespace-nowrap">{{ $t(':count changes, latest :date', { count: changesByPath[op.path].length, date: $formatDate(changesByPath[op.path][0].date) }) }}</span>
                <basil-icon name="arrow-small" :class="['text-sm shrink-0 transition-transform', openChanges[op.id] ? '-rotate-90' : 'rotate-90']"></basil-icon>
              </button>
              <transition name="drop">
                <api-change-list v-show="openChanges[op.id]" :entries="changesByPath[op.path]" class="mt-4"></api-change-list>
              </transition>
            </div>
          </article>
        </section>
      </div>
    </div>
  </div>
</template>

<script>
/*
 * Renders the generated OpenAPI document. Read-only: firing requests is the test
 * client, which builds on this same parsing.
 *
 * Sections come from the document's tags, which the spec builder emits from
 * config rather than deriving from the URL — grouping by path segment leaves
 * `party` and `draft` stranded in sections of their own.
 */
export default {
  name: 'ApiDocs',
  props: {
    spec: {
      type: Object,
      default: null,
    },
    authenticated: Boolean,
    account: {
      type: Object,
      default: null,
    },
    variables: {
      type: Array,
      default: () => [],
    },
    // config/api_changelog.php, newest first
    changelog: {
      type: Array,
      default: () => [],
    },
  },
  data() {
    return {
      search: '',
      values: {},
      results: {},
      running: null,
      copied: null,
      openChanges: {},
      // Local copy: the switches below change it without a page reload.
      state: this.account,
      // The section or endpoint at the top of the screen, marked in the sidebar
      activeId: 'getting-started',
    }
  },
  mounted() {
    this.watchSections();
    // Scrolling by hand hands the mark back, and the next scroll re-picks: the section now at the top may have been
    // there all along, so the observer has nothing new to report
    this.release = () => { this.picked = false; };
    this.onScroll = () => this.updateActive();
    ['wheel', 'touchstart', 'keydown'].forEach(type => window.addEventListener(type, this.release, { passive: true }));
    window.addEventListener('scroll', this.onScroll, { passive: true });
  },
  beforeUnmount() {
    if (this.sectionObserver) this.sectionObserver.disconnect();
    ['wheel', 'touchstart', 'keydown'].forEach(type => window.removeEventListener(type, this.release));
    window.removeEventListener('scroll', this.onScroll);
  },
  watch: {
    // Filtering adds and removes endpoints, so the observer starts over on what's shown
    search() {
      this.$nextTick(() => this.watchSections());
    },
  },
  created() {
    // Seed only what a call cannot go without: the required parameters, plus the
    // timeframe pair that every global endpoint needs to mean anything.
    //
    // Optional filters are deliberately left empty. Pre-filling them made Execute
    // return a narrow slice — one hero, one map, one region — which reads as the
    // endpoint's normal answer rather than as a filter someone else chose. The
    // example still shows as placeholder text.
    this.operations.forEach(op => {
      const seeded = {};

      op.parameters.forEach(p => {
        const seed = p.required || p.name === 'timeframe_type' || p.name === 'timeframe';

        seeded[p.name] = seed && p.example !== undefined ? String(p.example) : '';
      });

      this.values[op.id] = seeded;
    });
  },
  computed: {
    changesByPath() {
      const byPath = {};
      this.changelog.forEach(entry => (entry.endpoints || []).forEach(path => (byPath[path] = byPath[path] || []).push(entry)));
      return byPath;
    },

    // Endpoints that link to each variable, so Variables can link back to all of them.
    linkedFrom() {
      const linked = {};

      this.operations.forEach(op => {
        op.parameters
          .filter(p => p.schema && p.schema.enum && this.listedInVariables(p))
          .forEach(p => {
            (linked[p.name] = linked[p.name] || []).push({ id: op.id, path: op.path });
          });
      });

      Object.values(linked).forEach(ops => ops.sort((a, b) => a.path.localeCompare(b.path)));

      return linked;
    },

    baseUrl() {
      const server = this.spec && this.spec.servers && this.spec.servers[0];

      return server ? server.url.replace(/\/+$/, '') : '';
    },

    markdownUrl() {
      return `${window.location.origin}/Api/Docs/llm.md`;
    },

    operations() {
      if (!this.spec || !this.spec.paths) return [];

      const rows = [];

      Object.keys(this.spec.paths).forEach(path => {
        const methods = this.spec.paths[path];

        Object.keys(methods).forEach(method => {
          const op = methods[method];

          rows.push({
            id: (op.operationId || path).replace(/[^\w.-]/g, '-'),
            // The proxy takes a route name, never a URL. Kept separate from `id`,
            // which is only an anchor and is free to be mangled for the DOM.
            routeName: op.operationId || null,
            group: (op.tags && op.tags[0]) || 'Other',
            path,
            method,
            summary: op.summary || '',
            quotaKey: op['x-endpoint-key'] || null,
            rateLimit: op['x-rate-limit'] || null,
            sitePage: op['x-site-page'] || null,
            // An empty security array on the operation overrides the document
            // default, which is how the keyless uploader routes are marked.
            secured: !(op.security && op.security.length === 0),
            parameters: op.parameters || [],
            responses: this.responses(op.responses || {}),
          });
        });
      });

      return rows;
    },

    /*
     * Sections come from the spec's tags, in the order it declares them —
     * Reference first, then the big ones. Endpoints sort alphabetically inside.
     */
    groups() {
      const term = this.search.trim().toLowerCase();
      const grouped = {};

      this.operations
        .filter(op => !term || op.path.toLowerCase().includes(term) || op.summary.toLowerCase().includes(term) || this.$t(op.summary).toLowerCase().includes(term))
        .forEach(op => {
          (grouped[op.group] = grouped[op.group] || []).push(op);
        });

      const declared = (this.spec.tags || []).map(tag => tag.name);
      const found = Object.keys(grouped);

      // Anything the spec did not tag keeps its place rather than vanishing.
      const order = declared
        .filter(name => found.includes(name))
        .concat(found.filter(name => !declared.includes(name)).sort());

      return order.map(name => ({
        name,
        operations: grouped[name].sort((a, b) => a.path.localeCompare(b.path)),
      }));
    },
  },
  methods: {
    // A sidebar row; the section being read gets the Figma's lvl-2 fill and teal text
    navRowClass(id) {
      return ['block px-3 py-[0.4375rem] rounded-lg text-[max(0.9375rem,14px)] leading-[1.2] transition-colors',
        this.activeId === id ? 'bg-surface-1 font-semibold text-lteal' : 'text-white hover:bg-surface-1'];
    },

    updateActive() {
      if (this.picked || !this.visibleSections) return;
      const top = [...this.visibleSections].sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top)[0];
      if (top) this.activeId = top.id;
    },

    // A clicked row is marked even when its section can't reach the top (the last endpoints, at the end of the
    // page), and stays marked until the page is scrolled by hand
    pickSection(id) {
      this.activeId = id;
      this.picked = true;
    },

    // The topmost section crossing the upper part of the screen is the one being read
    watchSections() {
      if (this.sectionObserver) this.sectionObserver.disconnect();
      if (!window.IntersectionObserver) return;

      this.visibleSections = new Set();
      this.sectionObserver = new IntersectionObserver(entries => {
        entries.forEach(entry => (entry.isIntersecting ? this.visibleSections.add(entry.target) : this.visibleSections.delete(entry.target)));
        this.updateActive();
      }, { rootMargin: '0px 0px -70% 0px' });

      this.$el.querySelectorAll('#getting-started, #changelog, #variables, article[id]:not([id^="variable-"])')
        .forEach(element => this.sectionObserver.observe(element));
    },

    // Long enums are listed once in Variables instead of in every table.
    listedInVariables(p) {
      return p.schema.enum.length > 10 && this.variables.some(variable => variable.name === p.name);
    },

    /*
     * The call is made by the portal, not the browser: keys are hashed, so there
     * is nothing here to send. The server resolves the account's own key, charges
     * it, and returns what came back.
     */
    /* Both write through to the account, and both are admin-only server-side. */
    async setAdminMode(side) {
      await this.setMode('/api/v1/account/admin-mode', { admin_mode: side === 'left' });
    },

    async setTestMode(side) {
      await this.setMode('/api/v1/account/test-mode', { test_mode: side === 'right' });
    },

    async setMode(url, payload) {
      try {
        const response = await this.$axios.post(url, payload);
        this.state = Object.assign({}, this.state, response.data);
      } catch (error) {
        // Left as it was; the switch reflects the server, not the click.
      }
    },

    async execute(op) {
      this.running = op.id;

      try {
        const response = await this.$axios.post('/Api/Docs/Try', {
          route: op.routeName,
          parameters: this.values[op.id] || {},
        });

        this.results[op.id] = response.data;
      } catch (error) {
        const body = error.response && error.response.data;

        // 419 is always a dead session here, and Laravel words it as "CSRF token
        // mismatch" — accurate, and no help to someone who has simply been logged
        // out while the page stayed open.
        if (error.response && error.response.status === 419) {
          this.results[op.id] = {
            status: 419,
            headers: {},
            body: this.$t('Your session has expired. Sign in again and reload this page to keep testing.'),
            public_url: null,
          };

          return;
        }

        // A page of HTML is not from us: a browser check in front of the site stopped
        // the request, and only a full page load can pass it.
        if (typeof body === 'string' && /^\s*<(!doctype|html)/i.test(body)) {
          this.results[op.id] = {
            status: error.response.status,
            headers: {},
            body: this.$t('Reload the page and try again.'),
            public_url: null,
          };

          return;
        }

        // Our own errors use `error`; Laravel's use `message` — a 500 from the
        // delegated controller, a 422 from validation. Showing only the first turned
        // both into one unhelpful sentence, hiding the actual cause. Fall through to
        // whatever is there, and keep the whole body when it is neither.
        this.results[op.id] = {
          status: error.response ? error.response.status : 0,
          headers: {},
          body: (body && (body.error || body.message || body))
            || this.$t('The request could not be made — no response from the server.'),
          public_url: null,
        };
      } finally {
        this.running = null;
      }
    },

    pretty(body) {
      return typeof body === 'string' ? body : JSON.stringify(body, null, 2);
    },

    copy(op) {
      return this.copyText(this.pretty(this.results[op.id].body), op.id);
    },

    // `key` marks the button that was pressed as copied
    async copyText(text, key) {
      try {
        // Only available over https and on localhost, so a LAN address in
        // development falls back rather than silently doing nothing.
        if (navigator.clipboard && window.isSecureContext) {
          await navigator.clipboard.writeText(text);
        } else {
          const field = document.createElement('textarea');
          field.value = text;
          field.style.position = 'fixed';
          field.style.opacity = '0';
          document.body.appendChild(field);
          field.select();
          document.execCommand('copy');
          document.body.removeChild(field);
        }

        this.copied = key;
        setTimeout(() => {
          if (this.copied === key) this.copied = null;
        }, 2000);
      } catch (error) {
        this.copied = null;
      }
    },

    responses(responses) {
      return Object.keys(responses).sort().map(status => {
        const response = responses[status] || {};
        const contentType = Object.keys(response.content || {})[0] || null;

        return {
          status,
          description: response.description || '',
          contentType,
          schema: contentType ? (response.content[contentType] || {}).schema : null,
        }
      });
    },
  },
}
</script>
