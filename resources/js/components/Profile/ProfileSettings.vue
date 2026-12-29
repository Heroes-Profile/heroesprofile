<template>
  <div>
  <page-heading :heading="'Settings'"></page-heading>
  <!-- While a dropdown is open, a click anywhere just closes it (which saves) instead of opening another setting -->
  <div v-if="dropdownOpen" class="fixed inset-0 z-40"></div>
  <div class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
    <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
      <span class="uppercase text-gray-medium">{{ $t('Profile preferences') }}</span>
      <span class="flex items-center gap-2 text-sm text-subtext"><basil-icon name="check"></basil-icon>{{ $t('Changes are saved automatically') }}</span>
    </div>

    <div class="grid md:grid-cols-2 gap-6 [&>*]:min-w-0">
        <panel-box title="General" subtitle="Appearance, privacy and language." :divider="false" @click.capture="saveCard = 'general'">
          <template #right>
            <span v-if="saveState && saveCard === 'general'" class="ml-auto self-start flex items-center gap-2 text-sm text-subtext" aria-live="polite">
              <img v-if="saveState === 'saving'" class="logo-spin h-5 w-auto" src="/images/logo/heroesprofilelogo.png" alt="" />
              <basil-icon v-else name="check" class="text-lteal"></basil-icon>
              {{ saveState === 'saving' ? $t('Saving...') : $t('Saved') }}
            </span>
          </template>
          <div class="flex flex-col mt-2 divide-y divide-field [&>*]:py-4 [&>*:first-child]:pt-0 [&>*:last-child]:pb-0">
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Account Visibility') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Control whether your profile is visible to other users.') }}</p>
              </div>
              <tab-button class="shrink-0 self-start sm:self-auto" tab1text="Public" tab2text="Private" :small="true" :ignoreclick="true" @tab-click="accountvisibilitysetting" :overridedefaultside="accountVisibility === 'true' ? 'right' : 'left'"></tab-button>
            </div>
            <!-- Who sees the profile's Week Day / Time of Day win rates; a picture of the panel shows what's shared -->
            <div class="flex max-sm:flex-col sm:items-start justify-between gap-x-6 gap-y-2">
              <div class="min-w-0 flex flex-col gap-3">
                <div>
                  <h4 class="font-medium">{{ $t('Week Day and Time of Day Win Rates') }}</h4>
                  <p class="text-sm text-subtext">{{ $t('Choose who sees your win rates by day of the week and by hour on your profile.') }}</p>
                </div>
                <div class="grid sm:grid-cols-2 gap-3 max-w-[40rem]">
                  <img class="w-full rounded-control" src="/images/settings/weekday-preview.png" :alt="$t('Week Day Win Rates panel')" loading="lazy">
                  <img class="w-full rounded-control" src="/images/settings/time-of-day-preview.png" :alt="$t('Time of Day Win Rates panel')" loading="lazy">
                </div>
              </div>
              <tab-button class="shrink-0 self-start" tab1text="Only me" tab2text="Everyone" :small="true" :ignoreclick="true" @tab-click="weekdayvisibilitysetting" :overridedefaultside="publicWeekday ? 'right' : 'left'"></tab-button>
            </div>
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Language') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Interface language of the site.') }}</p>
              </div>
              <div class="w-full sm:w-2/5 sm:max-w-[20rem] shrink-0">
                <single-select-filter :compact="true" :hidelabel="true"
                  :values="localeOptions"
                  :text="'Language'"
                  @dropdown-closed="dropdownOpen = false; saveLocale()"
                  @input-changed="handleInputChange"
                  :defaultValue="userLocale"
                  :trackclosure="true"
                  @dropdown-opened="dropdownOpen = true"
                ></single-select-filter>
              </div>
            </div>
            <!-- Classic sends every page to old.heroesprofile.com; this page never redirects, so it can be switched back here -->
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Design') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Classic always takes you to the site as it looked before the redesign, on old.heroesprofile.com.') }}</p>
              </div>
              <tab-button class="shrink-0 self-start sm:self-auto" tab1text="New" tab2text="Classic" :small="true" :ignoreclick="true" @tab-click="setDesign" :overridedefaultside="design === 'classic' ? 'right' : 'left'"></tab-button>
            </div>
          </div>
        </panel-box>

        <panel-box title="Global Pages" subtitle="Defaults for hero, talent and global statistics pages." :divider="false" @click.capture="saveCard = 'global'">
          <template #right>
            <span v-if="saveState && saveCard === 'global'" class="ml-auto self-start flex items-center gap-2 text-sm text-subtext" aria-live="polite">
              <img v-if="saveState === 'saving'" class="logo-spin h-5 w-auto" src="/images/logo/heroesprofilelogo.png" alt="" />
              <basil-icon v-else name="check" class="text-lteal"></basil-icon>
              {{ saveState === 'saving' ? $t('Saving...') : $t('Saved') }}
            </span>
          </template>
          <div class="flex flex-col mt-2 divide-y divide-field [&>*]:py-4 [&>*:first-child]:pt-0 [&>*:last-child]:pb-0">
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Multi-Select Game Type') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Used on pages where several game types can be combined.') }}</p>
              </div>
              <div class="w-full sm:w-2/5 sm:max-w-[20rem] shrink-0">
                <multi-select-filter :compact="true" :hidelabel="true"
                  :values="filters.game_types_full"
                  :text="'Game Type'" :nosearch="true"
                  @dropdown-closed="dropdownOpen = false; saveSettings()"
                  @input-changed="handleInputChange"
                  :defaultValue="usermultigametype"
                  :trackclosure="true"
                  @dropdown-opened="dropdownOpen = true"
                ></multi-select-filter>
              </div>
            </div>
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Single Game Type') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Used on pages that show one game type at a time.') }}</p>
              </div>
              <div class="w-full sm:w-2/5 sm:max-w-[20rem] shrink-0">
                <single-select-filter :compact="true" :hidelabel="true"
                  :values="filters.game_types_full"
                  :text="'Game Type'"
                  @dropdown-closed="dropdownOpen = false; saveSettings()"
                  @input-changed="handleInputChange"
                  :defaultValue="usergametype"
                  :trackclosure="true"
                  @dropdown-opened="dropdownOpen = true"
                ></single-select-filter>
              </div>
            </div>
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Build Type') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Which talent builds are shown first.') }}</p>
              </div>
              <div class="w-full sm:w-2/5 sm:max-w-[20rem] shrink-0">
                <single-select-filter :compact="true" :hidelabel="true"
                  :values="filters.talent_build_types"
                  :text="'Talent Build Type'"
                  @dropdown-closed="dropdownOpen = false; saveSettings()"
                  @input-changed="handleInputChange"
                  :defaultValue="talentBuildType"
                  :trackclosure="true"
                  @dropdown-opened="dropdownOpen = true"
                ></single-select-filter>
              </div>
            </div>
            <label class="flex items-center justify-between gap-x-6 cursor-pointer">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Advanced Filtering') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Show advanced filter options by default.') }}</p>
              </div>
              <input type="checkbox" class="form-checkbox" :checked="advancedfiltering === 'true'" @change="advancedfiltering = $event.target.checked ? 'true' : 'false'; saveSettings()">
            </label>
          </div>
        </panel-box>

        <panel-box title="Player Pages" subtitle="Defaults for player profile and match history pages." :divider="false" @click.capture="saveCard = 'player'">
          <template #right>
            <span v-if="saveState && saveCard === 'player'" class="ml-auto self-start flex items-center gap-2 text-sm text-subtext" aria-live="polite">
              <img v-if="saveState === 'saving'" class="logo-spin h-5 w-auto" src="/images/logo/heroesprofilelogo.png" alt="" />
              <basil-icon v-else name="check" class="text-lteal"></basil-icon>
              {{ saveState === 'saving' ? $t('Saving...') : $t('Saved') }}
            </span>
          </template>
          <div class="flex flex-col mt-2 divide-y divide-field [&>*]:py-4 [&>*:first-child]:pt-0 [&>*:last-child]:pb-0">
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Match History Style') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Compact table or expanded game rows.') }}</p>
              </div>
              <!-- Labelled as on the Match History page -->
              <tab-button class="shrink-0 self-start sm:self-auto" tab1text="Compact" tab2text="Expanded" :small="true" :ignoreclick="true" @tab-click="playermatchhistorystylesetting" :overridedefaultside="playerhistorytable"></tab-button>
            </div>
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Default Game Type') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Nothing selected shows every game type. HP MMR uses the first one selected, or Storm League.') }}</p>
              </div>
              <div class="w-full sm:w-2/5 sm:max-w-[20rem] shrink-0">
                <multi-select-filter :compact="true" :hidelabel="true" placeholder="All game types"
                  :values="filters.game_types_full"
                  :text="'Player Game Type'" :nosearch="true"
                  @dropdown-closed="dropdownOpen = false; saveSettings()"
                  @input-changed="handleInputChange"
                  :defaultValue="playermultigametype"
                  :trackclosure="true"
                  @dropdown-opened="dropdownOpen = true"
                ></multi-select-filter>
              </div>
            </div>
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Initial Load Style') }}</h4>
                <p class="text-sm text-subtext">{{ $t('How player data is loaded when a profile opens.') }}</p>
              </div>
              <div class="w-full sm:w-2/5 sm:max-w-[20rem] shrink-0">
                <single-select-filter :compact="true" :hidelabel="true"
                  :values="playerdataloadstyles"
                  :text="'Player Load'"
                  @dropdown-closed="dropdownOpen = false; saveSettings()"
                  @input-changed="handleInputChange"
                  :defaultValue="playerload"
                  :trackclosure="true"
                  @dropdown-opened="dropdownOpen = true"
                ></single-select-filter>
              </div>
            </div>
            <label class="flex items-center justify-between gap-x-6 cursor-pointer">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Show Custom Games') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Applies to Match History only.') }}</p>
              </div>
              <input type="checkbox" class="form-checkbox" :checked="customgames" @change="customgames = $event.target.checked; saveSettings()">
            </label>
          </div>
        </panel-box>

        <panel-box title="Talents" subtitle="Talent builder and talent statistics on global pages." :divider="false" @click.capture="saveCard = 'talents'">
          <template #right>
            <span v-if="saveState && saveCard === 'talents'" class="ml-auto self-start flex items-center gap-2 text-sm text-subtext" aria-live="polite">
              <img v-if="saveState === 'saving'" class="logo-spin h-5 w-auto" src="/images/logo/heroesprofilelogo.png" alt="" />
              <basil-icon v-else name="check" class="text-lteal"></basil-icon>
              {{ saveState === 'saving' ? $t('Saving...') : $t('Saved') }}
            </span>
          </template>
          <div class="flex flex-col mt-2 divide-y divide-field [&>*]:py-4 [&>*:first-child]:pt-0 [&>*:last-child]:pb-0">
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <h4 class="font-medium">{{ $t('Talent Builder Layout') }}</h4>
              <tab-button class="shrink-0 self-start sm:self-auto" tab1text="Vertical" tab2text="Horizontal" :small="true" :ignoreclick="true" @tab-click="talentbuilderstylesetting" :overridedefaultside="talentbuilderstyle"></tab-button>
            </div>
            <!-- The Talents page's talent stats grid; the grid's own Layout switch saves the same setting -->
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <h4 class="font-medium">{{ $t('Talent Stats Layout') }}</h4>
              <tab-button class="shrink-0 self-start sm:self-auto" :tabs="talentStatsStyleTabs" :small="true" :ignoreclick="true" @tab-click="talentstatsstylesetting" :overridedefaultside="talentstatsstyle"></tab-button>
            </div>
            <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0">
                <h4 class="font-medium">{{ $t('Talent Builder Load') }}</h4>
                <p class="text-sm text-subtext">{{ $t('Load builds right away or only after applying filters.') }}</p>
              </div>
              <tab-button class="shrink-0 self-start sm:self-auto" tab1text="Auto Load" tab2text="On Filter" :small="true" :ignoreclick="true" @tab-click="talentbuilderloadsetting" :overridedefaultside="talentbuilderload"></tab-button>
            </div>
          </div>
        </panel-box>

        <panel-box v-if="flairOptions.length || availableBorders.length" title="Flair" subtitle="Choose which flair shows next to your BattleTag. Hidden flair is hidden for everyone." :divider="false" @click.capture="saveCard = 'flair'">
          <template #right>
            <span v-if="saveState && saveCard === 'flair'" class="ml-auto self-start flex items-center gap-2 text-sm text-subtext" aria-live="polite">
              <img v-if="saveState === 'saving'" class="logo-spin h-5 w-auto" src="/images/logo/heroesprofilelogo.png" alt="" />
              <basil-icon v-else name="check" class="text-lteal"></basil-icon>
              {{ saveState === 'saving' ? $t('Saving...') : $t('Saved') }}
            </span>
          </template>
          <div class="flex flex-col mt-2 divide-y divide-field [&>*]:py-4 [&>*:first-child]:pt-0 [&>*:last-child]:pb-0">
            <div v-if="availableBorders.length" class="flex flex-col gap-3">
              <div>
                <h4 class="font-medium">{{ $t('Avatar border') }}</h4>
                <p class="text-sm text-subtext">{{ $t('The border around your picture in the top bar.') }}</p>
              </div>
              <!-- Each choice drawn on the top bar's picture; click one to use it. Up to four, so pictures rather than the tab button. -->
              <div class="flex flex-wrap gap-4">
                <button v-for="option in borderOptions" :key="option.key" type="button" :aria-pressed="option.key === avatarBorder" @click="avatarbordersetting(option.key)"
                  :class="['flex flex-col items-center gap-3 w-[8.5rem] px-3 pt-4 pb-3 rounded border-2 transition-colors', option.key === avatarBorder ? 'bg-surface-1 border-teal text-white' : 'bg-surface-1 border-transparent text-subtext hover:bg-surface-2']">
                  <span class="relative block">
                    <span :class="['relative block w-14 h-14 rounded overflow-hidden', borderPreviewClass[option.key], option.key === avatarBorder ? '' : 'opacity-60']">
                      <img class="w-full h-full object-cover" src="/images/heroes/auto_select.jpg" alt="">
                    </span>
                    <owner-sparks v-if="option.key === 'owner'"></owner-sparks>
                  </span>
                  <span class="text-sm">{{ $t(option.label) }}</span>
                </button>
              </div>
            </div>
            <div v-for="flair in flairOptions" :key="flair.key" class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
              <div class="min-w-0 flex items-center gap-4">
                <i v-if="flair.icon" :class="['shrink-0', flair.icon, flair.iconClass]"></i>
                <div class="min-w-0">
                  <h4 class="font-medium">{{ flair.label }}</h4>
                  <p class="text-sm text-subtext">{{ flair.description }}</p>
                </div>
              </div>
              <tab-button class="shrink-0 self-start sm:self-auto" tab1text="Show" tab2text="Hide" :small="true" :ignoreclick="true" @tab-click="(side) => flairsetting(flair.key, side)" :overridedefaultside="flairSides[flair.key]"></tab-button>
            </div>
          </div>
        </panel-box>
  
        <panel-box title="Connections" subtitle="Linked accounts." :divider="false" class="self-start">
          <template #right>
            <span v-if="saveState && saveCard === 'connections'" class="ml-auto self-start flex items-center gap-2 text-sm text-subtext" aria-live="polite">
              <img v-if="saveState === 'saving'" class="logo-spin h-5 w-auto" src="/images/logo/heroesprofilelogo.png" alt="" />
              {{ $t('Removing Patreon...') }}
            </span>
          </template>
          <div class="flex flex-col mt-2 divide-y divide-field [&>*]:py-4 [&>*:first-child]:pt-0 [&>*:last-child]:pb-0">
          <div class="min-w-0">
            <h4 class="font-medium flex items-center gap-3">Battle.net <span class="bg-teal px-3 py-1 rounded text-sm font-normal">{{ $t('Connected') }}</span></h4>
            <p class="text-sm text-subtext">{{ user.battletag }}</p>
          </div>
          <div class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
            <div class="min-w-0">
              <h4 class="font-medium flex items-center gap-3">Patreon <span v-if="user.patreon_account" class="bg-teal px-3 py-1 rounded text-sm font-normal">{{ $t('Connected') }}</span></h4>
              <p v-if="user.patreon_account" class="text-sm text-subtext">{{ patreonEmail }}</p>
              <p v-else class="text-sm text-subtext">{{ $t('Link your Patreon account to unlock supporter features.') }}</p>
            </div>
            <div class="flex items-center gap-4 shrink-0 [&>a]:font-bold">
              <custom-button
                v-if="!user.patreon_account"
                :href="'/authenticate/patreon'"
                text="Login with Patreon"
                alt="Login with Patreon"
                size="medium"
                color="red"
              ></custom-button>
              <custom-button
                v-if="user.patreon_account"
                :ignoreclick="true"
                text="Remove Patreon"
                alt="Remove Patreon"
                size="medium"
                color="red"
                :loading="saveCard === 'connections' && saveState === 'saving'"
                :disabled="saveCard === 'connections' && saveState === 'saving'"
                @click="removePatreon()"
              ></custom-button>
            </div>
          </div>
          <!-- Uploaders signed in with this account, for the overlay's own stats -->
          <div v-for="uploader in signedInUploaders" :key="uploader.uploader_token_id" class="flex max-sm:flex-col sm:items-center justify-between gap-x-6 gap-y-2">
            <div class="min-w-0">
              <h4 class="font-medium flex items-center gap-3">{{ $t('Heroes Profile Uploader') }} <span class="bg-teal px-3 py-1 rounded text-sm font-normal">{{ $t('Signed in') }}</span></h4>
              <p class="text-sm text-subtext">{{ uploader.device_name || $t('Unnamed computer') }} · {{ $t('Last used :date', { date: $formatDate(uploader.last_used_at || uploader.created_at) }) }}</p>
            </div>
            <div class="flex items-center gap-4 shrink-0">
              <custom-button
                :ignoreclick="true"
                text="Sign out"
                alt="Sign out"
                size="medium"
                color="red"
                :loading="signingOut === uploader.uploader_token_id"
                :disabled="signingOut !== null"
                @click="signOutUploader(uploader)"
              ></custom-button>
            </div>
          </div>
          </div>
        </panel-box>
    </div>

    <div class="text-center text-sm text-subtext">
      To request new settings, please contact us directly at
      <a href="mailto:Zemill@heroesprofile.com" class="link-text">Zemill@heroesprofile.com</a>,
      or open a discussion on
      <a href="https://github.com/Heroes-Profile/heroesprofile/discussions" target="_blank" class="link-text">GitHub</a>.
    </div>
  </div>
  </div>

</template>

<script>
import Cookies from 'js-cookie';

export default {
  name: 'ProfileSettings',
  props: {
    user: Object,
    filters: Object,
    locale: { type: String, default: 'en' },
    locales: { type: Object, default: () => ({}) },
    availableFlair: {
      type: Array,
      default: () => [],
    },
    // Avatar borders this account has earned: 'owner', 'patreon', 'void_eye'
    availableBorders: {
      type: Array,
      default: () => [],
    },
    patreonEmail: { type: String, default: null },
    uploaders: { type: Array, default: () => [] },
  },
  data() {
    return {
      dropdownOpen: false,
      signedInUploaders: this.uploaders,
      signingOut: null,
      // null, 'saving' or 'saved', shown in the top right of the card the change was made in
      saveState: null,
      // The card last clicked in: general, global, player, talents, flair or connections
      saveCard: null,
      savedTimer: null,
      // 'left' = show, 'right' = hide
      flairSides: { owner: 'left', patreon: 'left', void_eye: 'left' },
      flairHide: {},
      // The nav avatar's border: 'owner', 'patreon', 'void_eye' or 'none'
      avatarBorder: null,
      borderChange: {},

      usergametype: null,
      playermultigametype: null,
      saveplayermultigametype: null,
      usermultigametype: null,
      savemultigametype: null,
      advancedfiltering: null,
      talentBuildType: null,
      talentbuilderstyle: 'left',
      talentstatsstyle: 'table',
      talentStatsStyleTabs: [{ key: 'vertical', text: 'Vertical' }, { key: 'horizontal', text: 'Horizontal' }, { key: 'table', text: 'Table' }],
      talentbuilderload: 'left',
      userLocale: this.locale,
      playerhistorytable: 'left',
      playerload: 'true',
      customgames: false,
      design: 'new',
      accountVisibility: 'false',
      publicWeekday: false,

      playerdataloadstyles: [
        { code: 'true',  name: 'Standard' },
        { code: 'false', name: 'No Load' },
      ],
    };
  },
  created() {
    this.accountVisibility = this.user.private == 1 ? 'true' : 'false';
    this.publicWeekday = this.user.user_settings.find(item => item.setting === 'public_weekday')?.value == 1;
    this.usergametype = this.defaultGameType;
    this.playermultigametype = this.defaultPlayerMultiGameType;
    this.saveplayermultigametype = this.playermultigametype;
    this.usermultigametype = this.defaultMultiGameType;
    this.savemultigametype = this.usermultigametype;
    this.advancedfiltering = this.defaultAdvancedFiltering;
    this.talentBuildType = this.defaultBuildType;
    this.talentbuilderstyle = this.defaultTalentBuilderStyle;
    // Table until one is picked, as GlobalDataService::getTalentStatsStyle
    const talentStatsStyle = this.user.user_settings.find(item => item.setting === 'talentstatsstyle');
    this.talentstatsstyle = talentStatsStyle && ['vertical', 'horizontal'].includes(talentStatsStyle.value) ? talentStatsStyle.value : 'table';
    this.talentbuilderload = this.user.user_settings.some(item => item.setting === 'talentbuilderload' && item.value === 'filter') ? 'right' : 'left';
    this.playerhistorytable = this.defaultPlayerhistorytable;
    this.customgames = this.defaultCustomGames;
    this.design = this.user.user_settings.find(item => item.setting === 'design')?.value || 'new';
    this.playerload = this.defaultPlayerLoad;
    const border = this.user.user_settings.find(item => item.setting === 'avatar_border');
    this.avatarBorder = border && (border.value === 'none' || this.availableBorders.includes(border.value)) ? border.value : (this.availableBorders[0] || 'none');
    ['owner', 'patreon', 'void_eye'].forEach((key) => {
      const setting = this.user.user_settings.find(item => item.setting === `flair_hide_${key}`);
      this.flairSides[key] = setting && setting.value == 1 ? 'right' : 'left';
    });
  },
  computed: {
    localeOptions() {
      return Object.entries(this.locales).map(([code, name]) => ({ code, name }));
    },
    // The same classes the nav gives the picture (nav.blade.php)
    borderPreviewClass() {
      return { owner: 'border-2 owner-glow', patreon: 'border-2 border-gold patreon-glow', void_eye: 'border-2 border-[#a77bf3] void-glow', none: '' };
    },
    // The earned borders, then None, in the tab button's order
    borderOptions() {
      const labels = { owner: 'Site Owner', patreon: 'Patreon', void_eye: 'Mark of the Void' };
      return [...this.availableBorders.map(key => ({ key, label: labels[key] })), { key: 'none', label: 'None' }];
    },
    flairOptions() {
      const all = [
        { key: 'owner', label: 'Site Owner', description: 'The crown shown for the Heroes Profile owner.', icon: 'fas fa-crown owner-crown' },
        { key: 'patreon', label: 'Patreon', description: 'The star shown for Patreon supporters.', icon: 'fas fa-star', iconClass: 'text-gold' },
        { key: 'void_eye', label: 'Mark of the Void', description: "Earned by finding Xal'atath's eye. Hiding it does not affect your ad-free time.", icon: 'void-eye-img' },
      ];
      return all.filter(flair => this.availableFlair.includes(flair.key));
    },
    defaultMultiGameType() {
      if (this.user.user_settings.length > 0) {
        let setting = this.user.user_settings.find(item => item.setting === 'multi_game_type');
        if (setting && setting.value.trim() !== '') {
          return setting.value.split(',').map(v => v.trim());
        }
      }
      return ['sl'];
    },
    defaultGameType() {
      if (this.user.user_settings.length > 0) {
        let setting = this.user.user_settings.find(item => item.setting === 'game_type');
        return setting ? setting.value : 'sl';
      }
      return 'sl';
    },
    defaultPlayerMultiGameType() {
      let setting = this.user.user_settings.find(item => item.setting === 'player_multi_game_type');
      if (setting && setting.value.trim() !== '') {
        return setting.value.split(',').map(v => v.trim());
      }
      return [];
    },
    defaultBuildType() {
      if (this.user.user_settings.length > 0) {
        let setting = this.user.user_settings.find(item => item.setting === 'talentbuildtype');
        return setting ? setting.value : this.filters.talent_build_types[0].code;
      }
      return this.filters.talent_build_types[0].code;
    },
    defaultAdvancedFiltering() {
      if (this.user.user_settings.length > 0) {
        let setting = this.user.user_settings.find(item => item.setting === 'advancedfiltering');
        return setting ? setting.value : 'false';
      }
      return 'false';
    },
    defaultTalentBuilderStyle() {
      if (this.user.user_settings.length > 0) {
        let setting = this.user.user_settings.find(item => item.setting === 'talentbuilderstyle');
        return (setting && setting.value === 'horizontal') ? 'right' : 'left';
      }
      return 'left';
    },
    defaultPlayerhistorytable() {
      if (this.user.user_settings.length > 0) {
        let setting = this.user.user_settings.find(item => item.setting === 'playerhistorytable');
        return (setting && setting.value == 1) ? 'right' : 'left';
      }
      return 'left';
    },
    defaultCustomGames() {
      if (this.user.user_settings.length > 0) {
        let setting = this.user.user_settings.find(item => item.setting === 'customgames');
        return setting ? (setting.value == 1 ? true : false) : false;
      }
      return false;
    },
    defaultPlayerLoad() {
      if (this.user.user_settings.length > 0) {
        let setting = this.user.user_settings.find(item => item.setting === 'playerload');
        return setting ? setting.value : 'true';
      }
      return 'true';
    },
  },
  methods: {
    // Runs a save with the note showing Saving..., then Saved for a moment
    async withSaveState(save) {
      clearTimeout(this.savedTimer);
      this.saveState = 'saving';
      try {
        await save();
        this.saveState = 'saved';
        this.savedTimer = setTimeout(() => { this.saveState = null; }, 3000);
      } catch (error) {
        this.saveState = null;
      }
    },
    setDesign(side) {
      this.design = side === 'right' ? 'classic' : 'new';
      this.saveCard = 'general';
      this.withSaveState(() => this.$axios.post('/api/v1/profile/save/settings', { design: this.design }));
    },
    saveSettings() {
      return this.withSaveState(() => this.postSettings());
    },
    async postSettings() {
      let playerhistorytableinput = this.playerhistorytable === 'right' ? true : false;

      await this.$axios.post('/api/v1/profile/save/settings', {
        usergametype: this.usergametype,
        playermultigametype: this.saveplayermultigametype,
        usermultigametype: this.savemultigametype,
        advancedfiltering: this.advancedfiltering,
        talentbuildtype: this.talentBuildType,
        talentbuilderstyle: this.talentbuilderstyle === 'right' ? 'horizontal' : 'vertical',
        talentstatsstyle: this.talentstatsstyle,
        talentbuilderload: this.talentbuilderload === 'right' ? 'filter' : 'auto',
        playerload: this.playerload,
        customgames: this.customgames,
        playerhistorytable: playerhistorytableinput,
        ...this.flairHide,
        ...this.borderChange,
      });
      this.flairHide = {};
      this.borderChange = {};
      this.usermultigametype = this.savemultigametype;
      this.playermultigametype = this.saveplayermultigametype;
    },
    async saveLocale() {
      if (this.userLocale === this.locale) {
        return;
      }

      Cookies.set('locale', this.userLocale, { expires: 365, path: '/' });
      await this.$axios.post('/api/v1/profile/save/settings', { locale: this.userLocale }).catch(() => {});
      window.location.reload();
    },
    accountvisibilitysetting(side) {
      this.accountVisibility = side === 'right' ? 'true' : 'false';
      this.withSaveState(() => this.$axios.post('/api/v1/profile/set/account/visibility', {
        accountVisibility: this.accountVisibility,
      }));
    },
    weekdayvisibilitysetting(side) {
      this.publicWeekday = side === 'right';
      this.withSaveState(() => this.$axios.post('/api/v1/profile/save/settings', { public_weekday: this.publicWeekday }));
    },
    // Signs one uploader out; it stops getting this account's stats and has to sign in again
    async signOutUploader(uploader) {
      if (this.signingOut !== null) return;
      this.signingOut = uploader.uploader_token_id;
      try {
        await this.$axios.post('/Uploader/SignOut/' + uploader.uploader_token_id, {});
        this.signedInUploaders = this.signedInUploaders.filter(row => row.uploader_token_id !== uploader.uploader_token_id);
      } catch (error) {
        // Left listed; the button can be pressed again
      } finally {
        this.signingOut = null;
      }
    },
    // Shows "Removing Patreon..." in the card until the page reloads with the account unlinked
    async removePatreon() {
      if (this.saveCard === 'connections' && this.saveState === 'saving') return;
      this.saveCard = 'connections';
      this.saveState = 'saving';
      try {
        await this.$axios.post('/api/v1/profile/remove/patreon', {});
        window.location.href = '/Profile/Settings';
      } catch (error) {
        this.saveState = null;
      }
    },
    handleInputChange(eventPayload) {
      if (eventPayload.type === 'single') {
        const { field, value } = eventPayload;
        if (field === 'Talent Build Type') {
          this.talentBuildType = value;
        } else if (field === 'Game Type') {
          this.usergametype = value;
        } else if (field === 'Player Load') {
          this.playerload = value;
        } else if (field === 'Language') {
          this.userLocale = value;
        }
      } else if (eventPayload.type === 'multi') {
        if (eventPayload.field === 'Game Type') {
          this.savemultigametype = eventPayload.value;
        } else if (eventPayload.field === 'Player Game Type') {
          this.saveplayermultigametype = [...eventPayload.value];
        }
      }
    },
    talentbuilderstylesetting(side) {
      this.talentbuilderstyle = side;
      this.saveSettings();
    },
    talentstatsstylesetting(key) {
      this.talentstatsstyle = key;
      // The grid reads the cookie first on pages that don't pass the account setting, so keep it in step
      Cookies.set('talentstatsstyle', key, { expires: 365, path: '/' });
      this.saveSettings();
    },
    talentbuilderloadsetting(side) {
      this.talentbuilderload = side;
      this.saveSettings();
    },
    playermatchhistorystylesetting(side) {
      this.playerhistorytable = side;
      this.saveSettings();
    },
    avatarbordersetting(key) {
      this.avatarBorder = key;
      this.borderChange = { avatar_border: this.avatarBorder };
      this.saveSettings();
    },
    flairsetting(key, side) {
      this.flairSides[key] = side;
      this.flairHide = { [`flair_hide_${key}`]: side === 'right' };
      this.saveSettings();
    },
  },
};
</script>

