{{-- The nav's logo, a 96px copy written into the page: Firefox has no fade between pages and paints before a fetched
     image decodes, so a file flashed in on every page; this small one is there on the first paint --}}
@php
    $navLogo = once(fn () => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/logo/heroesprofilelogo-nav.png'))));
    // A shorter wording for the nav where a language has one ("Nav: Global Hero Stats" in its lang file), so long
    // languages keep the nav on one row; the string is shared with other pages, which keep the full wording
    $navLabel = fn (string $text) => Lang::has('Nav: '.$text) ? Lang::get('Nav: '.$text) : __($text);
@endphp
<div id="mobile-header" class="md:hidden max-md:bg-surface max-md:sticky max-md:top-0 max-md:order-first max-md:z-40 max-md:w-full">
    <div class="relative flex items-center py-2 px-4 justify-center">
{{-- The logo's words sit in boxes as wide as they are in the logo font, and the image has its size, so nothing moves while they load.
     decoding="sync": the image is decoded before the page is drawn, so the fade between pages doesn't catch a frame without it.
     h-11 as the open menu's logo row (#nav-logo), so the logo and button don't move when the menu opens --}}
<a id="mobile-logo" class="flex shrink-0 items-center h-11 whitespace-nowrap font-logo text-xl sm:text-2xl md:hidden" href="/">
                <span class="inline-block w-[4.09em] text-center">Heroes</span>
                <img class="w-11 sm:w-12 shrink-0 mx-2" src="{{ $navLogo }}" width="96" height="85" decoding="sync" alt="{{ __('Heroes Profile Logo') }}" />
                <span class="inline-block w-[4.32em] text-center">Profile</span>
        </a>
        <button  id="mobile-toggle" class="md:hidden absolute right-4 top-1/2 -translate-y-1/2 bg-blue rounded w-11 h-11 flex items-center justify-center text-2xl leading-none" aria-label="{{ __('Open menu') }}">=</button>
         
        
    </div>
</div>

<div id="main-menu" class="  main-navigation-wrapper"> <!-- max-md:hidden  - This needs to hide/show on click of the button but only on mobile - either detect mobile with vue, or have a class that is added/taken away that only applies to mobile -->
    {{-- Desktop: above the battletag row (z-[51]), which is above page dropdowns like filters (z-50). Mobile keeps z-50 so a battletag menu can open full screen over it. --}}
    <nav id="main-nav" class="bg-surface text-white z-50 md:z-[52] relative md:py-3 text-sm max-md:pt-2">
      <button  id="mobile-nav-close" class="hidden absolute right-4 top-2 z-10 bg-blue rounded w-11 h-11 items-center justify-center text-lg leading-none" aria-label="{{ __('Close menu') }}"><basil-icon name="cross" aria-hidden="true"></basil-icon></button>
       
        {{-- Padding inside the 120rem box, like the page content, so the logo and the right-hand buttons line up with it --}}
        <div class="flex items-start justify-center flex-wrap mx-auto max-md:flex-col max-md:items-stretch max-w-[120rem] md:px-8" >
             <div id="nav-left" class="flex justify-start items-start flex-wrap max-md:flex-col max-md:items-stretch grow mr-auto max-md:mr-0 max-md:w-full max-md:justify-center">
            {{-- On one row this box takes the same share as the buttons on the right, so the links sit in the page's centre (app.css) --}}
            <div id="nav-logo-wrap" class="contents">
            <a id="nav-logo"class="flex shrink-0 items-center whitespace-nowrap font-logo text-2xl md:mt-[0.375rem] max-md:self-center max-md:mb-2 max-md:h-11 max-sm:text-xl" href="/">
                <span class="inline-block w-[4.09em] text-center">Heroes</span>
                <img class="w-10 max-md:w-11 sm:max-md:w-12 shrink-0 mx-2" src="{{ $navLogo }}" width="96" height="85" decoding="sync" alt="{{ __('Heroes Profile Logo') }}" />
                <span class="inline-block w-[4.32em] text-center">Profile</span>
            </a>
            </div>
            <div id="nav-content" class="ml-auto flex justify-between flex-wrap  text-sm md:flex-1 max-md:flex-col max-md:ml-0 max-md:w-full">
                {{-- Its own group: equal space to the logo and to the buttons, as in the redesign; the padding is the least of it --}}
                <div id="nav-links" class="flex md:self-center md:space-x-5 md:mx-auto md:px-8 flex-wrap md:flex-nowrap max-md:flex-col max-md:w-full ">
                    
                    <div id="nav-global-stats" class="relative group inline-block nav-item">
                        <a class="cursor-pointer nav-menu-trigger" tabindex="0" role="button" aria-haspopup="true" aria-expanded="false">{{ $navLabel('Global Hero Stats') }}<basil-icon name="arrow" class="rotate-90 group-hover:-rotate-90 group-[.nav-open]:-rotate-90 transition-transform text-xs ml-2" aria-hidden="true"></basil-icon></a>
                        <div class="nav-dropdown ">
                            <div class="nav-dropdown-inner-wrapper ">
                                {{-- ... (Global Hero Stats dropdown items) --}}
                                <nav-search-flyout
                                    list="heroes"
                                    :label="'Hero Stats'"
                                    :all-label="'All Heroes'"
                                    :base-url-override="'/Global/Hero'"
                                ></nav-search-flyout>
                                <nav-search-flyout
                                    list="heroes"
                                    :label="'Talent Stats'"
                                    :all-label="'All Heroes'"
                                    :base-url-override="'/Global/Talents'"
                                ></nav-search-flyout>
                                <nav-search-flyout
                                    list="heroes"
                                    :label="'Map Stats'"
                                    :all-label="'All Heroes'"
                                    :base-url-override="'/Global/Hero/Maps'"
                                ></nav-search-flyout>
                                <nav-search-flyout
                                    list="heroes"
                                    :label="'Matchup Stats'"
                                    :all-label="'All Heroes'"
                                    :base-url-override="'/Global/Matchups'"
                                ></nav-search-flyout>
                                <a href="/Global/Matchups/Talents" >{{ __('Matchup Talent Stats') }}</a>
                                <a href="/Global/Compositions" >{{ __('Compositional Stats') }}</a>
                                <nav-search-flyout
                                    list="heroes"
                                    :label="'Draft Stats'"
                                    :all-label="'All Heroes'"
                                    :base-url-override="'/Global/Draft'"
                                ></nav-search-flyout>
                                <a href="/Global/Party" >{{ __('Party Stats') }}</a>
                                {{--<a href="/Global/Extra" >{{ __('Extra Stats') }}</a>--}}
                            </div>
                        </div>
                    </div>

                    <a id="nav-leaderboards" class="nav-item max-md:relative" href="/Global/Leaderboard"><span>{{ __('Leaderboards') }}</span><basil-icon name="arrow-small" class="md:hidden absolute right-4 top-1/2 -translate-y-1/2 text-xs" aria-hidden="true"></basil-icon></a>

                    <div id="nav-tools" class="relative group inline-block nav-item">
                        <a class="cursor-pointer nav-menu-trigger" tabindex="0" role="button" aria-haspopup="true" aria-expanded="false">{{ __('Tools') }}<basil-icon name="arrow" class="rotate-90 group-hover:-rotate-90 group-[.nav-open]:-rotate-90 transition-transform text-xs ml-2" aria-hidden="true"></basil-icon></a>
                        <div class="nav-dropdown ">
                            <div class=" nav-dropdown-inner-wrapper ">
                                <span class="nav-dropdown-label">{{ __('Tools') }}</span>
                                <a href="/Analytics" >{{ __('Analytics - Alpha') }}</a>
                                <a href="/Drafter" >{{ __('Drafter') }}</a>
                                <a href="/Match/Search" >{{ __('Replay Search') }}</a>
                                <a href="/Upload" >{{ __('Replay Uploader') }}</a>
                                <a href="/Global/Talents/Builder" >{{ __('Talent Builder') }}</a>

                                <span class="nav-dropdown-label">{{ __('Info') }}</span>
                                <a href="/Tools/Activity" >{{ __('Activity Graphs') }}</a>
                                <nav-search-flyout
                                    list="heroes"
                                    :label="'Heroes'"
                                    :all-label="'All Heroes'"
                                    :base-url-override="'/Heroes'"
                                ></nav-search-flyout>
                                @if (\App\Services\Twitch\TwitchAccess::visible())
                                <a href="/Twitch" >{{ __('Twitch Streamers (Beta)') }}</a>
                                @endif
                                <a href="/Redesign/2026" >{{ __('2026 Design & More') }}</a>

                                <span class="nav-dropdown-label">{{ __('Fun') }}</span>
                                <a href="/Tools/AutoBattler" >{{ __('Auto Battler') }}</a>
                                <a href="/Match/Prediction/Game" >{{ __('Match Prediction Game') }}</a>
                                <a href="/Tools/RandomizeMe" >{{ __('Randomize Me') }}</a>
                                @if (! empty($bladeGlobals['xalatathRecapAvailable']))
                                <a href="/Event/Xalatath" >{{ __("Xal'atath Recap") }}</a>
                                @endif

                            </div>
                        </div>
                    </div>

                    <a id="nav-esports" class="nav-item max-md:relative" href="/Esports"><span>{{ $navLabel('Community Esports') }}</span><basil-icon name="arrow-small" class="md:hidden absolute right-4 top-1/2 -translate-y-1/2 text-xs" aria-hidden="true"></basil-icon></a>

                    <div id="nav-help" class="relative group inline-block nav-item">
                        <a class="cursor-pointer nav-menu-trigger" tabindex="0" role="button" aria-haspopup="true" aria-expanded="false">{{ __('Help') }}<basil-icon name="arrow" class="rotate-90 group-hover:-rotate-90 group-[.nav-open]:-rotate-90 transition-transform text-xs ml-2" aria-hidden="true"></basil-icon></a>
                        <div class="nav-dropdown ">
                            <div class="nav-dropdown-inner-wrapper ">
                                 <a href="https://github.com/Heroes-Profile/heroesprofile/issues/new?assignees=&labels=&projects=&template=bug_report.md" target="_blank" >{{ __('Submit an Issue') }}</a>
                                 <a href="https://github.com/Heroes-Profile/heroesprofile/discussions/new?category=ideas" target="_blank" >{{ __('Submit a Request') }}</a>
                                 <a href="https://github.com/Heroes-Profile/heroesprofile/discussions" target="_blank" >{{ __('Discussions') }}</a>
                                 <a href="/Github/Change/Log">{{ __('Change Log') }}</a>
                                <a href="/FAQ">{{ __('FAQ') }}</a>
                                <a href="#" onclick="event.preventDefault(); window.dispatchEvent(new Event('open-help-chat'))">{{ __('Help Assistant') }}</a>
                                <a href="/Contact" >{{ __('Contact Us') }}</a>
                            </div>

             
                        </div>
                    </div>

                    

                    

                    <div id="nav-donate" class="relative group inline-block nav-item">
                        <a class="cursor-pointer nav-menu-trigger" tabindex="0" role="button" aria-haspopup="true" aria-expanded="false">{{ __('Donate') }}<basil-icon name="arrow" class="rotate-90 group-hover:-rotate-90 group-[.nav-open]:-rotate-90 transition-transform text-xs ml-2" aria-hidden="true"></basil-icon></a>
                        <div class="nav-dropdown ">
                            <div class="nav-dropdown-inner-wrapper ">
                                 <a href="https://www.patreon.com/heroesprofile" target="_blank" >{{ __('Patreon') }}</a>
                                 <a href="https://opencollective.com/heroes-profile" target="_blank" >{{ __('Open Collective') }}</a>
                            </div>

             
                        </div>
                    </div>

                    

                        @if(isset($mainSearchAccount))
                        <div id="nav-main-account" class="relative group inline-block nav-item ">
                            <a class="cursor-pointer nav-menu-trigger" tabindex="0" role="button" aria-haspopup="true" aria-expanded="false">
                            {{ $mainSearchAccount['battletag'] }} 
                            @if(isset($regions[$mainSearchAccount['region']]))
                                ({{ $regions[$mainSearchAccount['region']] }})
                            @else
                                ({{ __('Region not found, log out and back in') }})
                            @endif
                            <basil-icon name="arrow" class="rotate-90 group-hover:-rotate-90 group-[.nav-open]:-rotate-90 transition-transform text-xs ml-2" aria-hidden="true"></basil-icon>
                            </a>
                            <div class="nav-dropdown  ">
                                <div class="nav-dropdown-inner-wrapper ">
                                    {{-- ... (mainSearchAccount dropdown items) --}}
                                    @if (Auth::check() && app(\App\Services\AnalyticsService::class)->isAllowed(Auth::user()))
                                    <div class="nav-flyout-wrapper">
                                        <a data-nav-flyout-toggle href="/Analytics" class="flex justify-between items-center bg-blue hover:bg-teal [.nav-flyout-wrapper:hover>&]:bg-teal font-bold"><span><i class="fas fa-chart-line mr-2"></i>{{ __('Analytics') }}</span> <span class="nav-flyout-arrow ml-2">›</span><basil-icon name="arrow" class="nav-flyout-chevron md:hidden text-xs ml-2 transition-transform rotate-90" aria-hidden="true"></basil-icon></a>
                                        <div class="nav-flyout">
                                            <div class="nav-dropdown-inner-wrapper rounded-b rounded-r">
                                                <a href="/Analytics">{{ __('Summary') }}</a>
                                                <a href="/Analytics/Deaths">{{ __('Deaths') }}</a>
                                                <a href="/Analytics/Map">{{ __('Map & Positions') }}</a>
                                                <a href="/Analytics/Positioning">{{ __('Positioning') }}</a>
                                                <a href="/Analytics/Timelines">{{ __('Timelines & Objectives') }}</a>
                                                <a href="/Analytics/Activity">{{ __('Activity') }}</a>
                                                <a href="/Analytics/Sessions">{{ __('Sessions') }}</a>
                                                <a href="/Analytics/Coaching">{{ __('Coaching') }}</a>
                                                <a href="/Analytics/Stacks">{{ __('Stacks') }}</a>
                                                <a href="/Analytics/Match/History">{{ __('Match History') }}</a>
                                            </div>
                                        </div>
                                    </div>
                                    @else
                                    <a href="/Analytics" class="bg-blue hover:bg-teal font-bold"><i class="fas fa-chart-line mr-2"></i>{{ __('Analytics') }}</a>
                                    @endif
                                    <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}" >{{ __('Profile') }}</a>
                                    <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/FriendFoe" >{{ __('Friends and Foes') }}</a>
                                    <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Party" >{{ __('Party') }}</a>
                                    <nav-search-flyout
                                        :battletag="'{{ $mainSearchAccount['battletag'] }}'"
                                        :blizz-id="{{ $mainSearchAccount['blizz_id'] }}"
                                        :region="{{ $mainSearchAccount['region'] }}"
                                        list="heroes"
                                        :label="'Heroes'"
                                        :subpath="'Hero'"
                                        :all-label="'All Heroes'"
                                    ></nav-search-flyout>
                                    <div class="nav-flyout-wrapper">
                                        <a data-nav-flyout-toggle href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Role" class="flex justify-between items-center">{{ __('Roles') }} <span class="nav-flyout-arrow ml-2">›</span><basil-icon name="arrow" class="nav-flyout-chevron md:hidden text-xs ml-2 transition-transform rotate-90" aria-hidden="true"></basil-icon></a>
                                        <div class="nav-flyout">
                                            <div class="nav-dropdown-inner-wrapper rounded-b rounded-r">
                                                <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Role">{{ __('All Roles') }}</a>
                                                <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Role/Bruiser">{{ __('Bruiser') }}</a>
                                                <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Role/Healer">{{ __('Healer') }}</a>
                                                <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Role/Melee%20Assassin">{{ __('Melee Assassin') }}</a>
                                                <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Role/Ranged%20Assassin">{{ __('Ranged Assassin') }}</a>
                                                <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Role/Support">{{ __('Support') }}</a>
                                                <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Role/Tank">{{ __('Tank') }}</a>
                                            </div>
                                        </div>
                                    </div>
                                    <nav-search-flyout
                                        :battletag="'{{ $mainSearchAccount['battletag'] }}'"
                                        :blizz-id="{{ $mainSearchAccount['blizz_id'] }}"
                                        :region="{{ $mainSearchAccount['region'] }}"
                                        list="maps"
                                        :label="'Maps'"
                                        :subpath="'Map'"
                                        :all-label="'All Maps'"
                                    ></nav-search-flyout>
                                    <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Matchups" >{{ __('Matchups') }}</a>
                                    <nav-search-flyout
                                        :battletag="'{{ $mainSearchAccount['battletag'] }}'"
                                        :blizz-id="{{ $mainSearchAccount['blizz_id'] }}"
                                        :region="{{ $mainSearchAccount['region'] }}"
                                        list="heroes"
                                        :label="'Talents'"
                                        :subpath="'Talents'"
                                        :all-label="'All Talents'"
                                    ></nav-search-flyout>
                                    <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/MMR" >{{ __('HP MMR Breakdown') }}</a>
                                    <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Awards" >{{ __('Awards') }}</a>
                                    <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Match/History" >{{ __('Match History') }}</a>
                                    <a href="/Player/{{ $mainSearchAccount['battletag'] }}/{{ $mainSearchAccount['blizz_id'] }}/{{ $mainSearchAccount['region'] }}/Match/Latest" >{{ __('Latest Match') }}</a>
                                </div>
                            </div>
                        </div>
                        @endif
                    
                </div>
             
              
            </div>
</div>
              <div id="right-nav-wrapper" class="flex max-md:flex-wrap max-md:items-center justify-center flex-none mx-auto md:mx-0 max-md:w-full">

                {{-- Phones: flat full-width rows under the menu, below the logged-in player's row, with a chevron like a menu link --}}
                <div id="nav-buttons" class="flex gap-3 max-md:gap-0 max-md:w-full max-md:flex-col">
                    <custom-button id="nav-api-button" class="btn bg-teal hover:bg-lteal inline-flex items-center min-h-11 font-semibold max-md:relative max-md:w-full max-md:justify-center max-md:rounded-none max-md:border-b max-md:border-white/20 max-md:text-sm max-md:px-4 max-md:py-1.5" :href="'/Api'" :text="'API'" :alt="'API'" :color="'teal'">{{ __('API') }}<basil-icon name="arrow-small" class="md:hidden absolute right-4 top-1/2 -translate-y-1/2 text-xs" aria-hidden="true"></basil-icon></custom-button>
                    <custom-button id="nav-uploader-button" class="btn bg-teal hover:bg-lteal inline-flex items-center min-h-11 font-semibold max-md:relative max-md:w-full max-md:justify-center max-md:rounded-none max-md:border-b max-md:border-white/20 max-md:text-sm max-md:px-4 max-md:py-1.5" :href="'/Upload'" :text="'Replay Uploader'" :alt="'Replay Uploader'" :color="'teal'">{{ $navLabel('Replay Uploader') }}<basil-icon name="arrow-small" class="md:hidden absolute right-4 top-1/2 -translate-y-1/2 text-xs" aria-hidden="true"></basil-icon></custom-button>
                    <custom-button id="nav-patreon-button" class="btn bg-red hover:bg-lred inline-flex items-center min-h-11 font-semibold max-md:relative max-md:w-full max-md:justify-center max-md:rounded-none max-md:border-b max-md:border-white/20 max-md:text-sm max-md:px-4 max-md:py-1.5" :href="'https://www.patreon.com/heroesprofile'" :targetblank="true" :text="'Remove Ads / Patreon'" :alt="'Patreon'" :color="'red'">{{ __('Remove Ads / Patreon') }}<basil-icon name="arrow-small" class="md:hidden absolute right-4 top-1/2 -translate-y-1/2 text-xs" aria-hidden="true"></basil-icon></custom-button>
                </div>


                @php
                  [$navLanguage, $navRegion] = array_pad(explode('-', str_replace('_', '-', app()->getLocale())), 2, null);
                  $navLanguageBadge = strtoupper(in_array($navLanguage, ['es', 'zh']) && $navRegion ? $navRegion : $navLanguage);
                @endphp
                {{-- Phones show the language button and avatar beside the saved players instead (alt-account-nav). The nav's
                     component tags hold plain copies of their buttons, picker and search, shown until Vue draws them --}}
                <language-picker id="nav-language-picker" class="max-md:hidden" :locale="'{{ app()->getLocale() }}'" :locales="{{ json_encode(config('app.supported_locales')) }}" :authenticated="{{ json_encode($isAuthenticated) }}"><span class="relative flex md:ml-4 max-md:mr-1.5"><span class="relative flex w-11 h-11 bg-teal rounded"><span class="w-full h-full rounded flex items-center justify-center text-surface">@include('globeIcon', ['class' => 'text-xl'])</span><span class="absolute -top-1.5 -right-1.5 px-1 rounded bg-surface text-white text-[0.625rem] font-bold leading-[0.875rem]" aria-hidden="true">{{ $navLanguageBadge }}</span></span></span></language-picker>

                @if($isAuthenticated)
                    @include('navUserMenu', ['menuId' => 'nav-user-menu', 'menuClass' => 'md:ml-4 max-md:hidden'])
                @else
                    <custom-button id="nav-login-button" class="btn bg-teal hover:bg-lteal inline-flex items-center min-h-11 md:ml-4 max-md:hidden font-semibold" :href="'/Authenticate/Battlenet'" :text="'Login'" :alt="'Login'" :color="'teal'">{{ __('Login') }}</custom-button>
                @endif
                </div>
                {{-- Phones only: straight under the buttons, edge to edge --}}
                <search-component id="nav-search" :type="'alt'" :square="true" :buttonText="'Find Player'" :labelText="'Enter a BattleTag'" class="!mt-0 !py-0 md:hidden"><div class="search-component mt-auto py-4"><div class="flex items-stretch"><div class="relative flex-1"><basil-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-lteal pointer-events-none"></basil-icon><input type="text" class="variable-text px-4 py-3 pl-10 w-full" placeholder="{{ __('Enter a BattleTag') }}" readonly tabindex="-1" aria-hidden="true"></div><button type="button" class="btn bg-blue hover:bg-lblue rounded-none font-semibold" tabindex="-1" aria-hidden="true">{{ __('Find Player') }}</button></div></div></search-component>
        </div>
    </nav>
    
<nav id="alt-account-nav" class="relative md:z-[51] flex justify-end items-center md:gap-4 max-md:justify-center max-md:gap-2 max-md:px-3 max-md:pb-6 max-md:mt-4 w-full max-w-[120rem] mx-auto md:px-8 md:py-4 alt-acct-nav max-md:flex-wrap">
  {{-- League row colours, from each league's logo --}}
  @php($esportRowColours = ['NGS' => 'bg-[#f26b30]', 'CCL' => 'bg-[#d42a0e]', 'MastersClash' => 'bg-[#5a5ad6]', 'hi' => 'bg-[#6b6b6b]', 'hi_nc' => 'bg-[#6b6b6b]', 'Other' => 'bg-lblue'])
  {{-- Other series, each from its own logo; any series not listed keeps Other's colour --}}
  @php($esportSeriesColours = ['Agon League' => 'bg-[#c4161c]', 'All Hallows Cup' => 'bg-[#e5531a]', 'Bloodlust' => 'bg-[#a3121b]', 'Brazilian Championship' => 'bg-[#009c3b]', 'DreamHack' => 'bg-[#e4572e]', 'Gold Series' => 'bg-[#a8790f]', 'HeroesHype' => 'bg-[#6a4fb3]', 'HGC' => 'bg-[#1f5fae]', 'King of the Storm' => 'bg-[#6b2fa3]', 'Machines of War Showdown' => 'bg-[#1e6fc4]', 'Nexus Contest' => 'bg-[#1d3f8f]', 'Nexus Games' => 'bg-[#1565c0]', 'Toasty and Gladman' => 'bg-[#2a8fb8]', 'ZOTAC Cup' => 'bg-[#f39a1e]'])
  {{-- Phones show only the first two saved players --}}
  @php($phoneAltKeys = collect($altSearchAccounts)->filter()->keys()->take(2)->all())
  @foreach($altSearchAccounts as $index => $account)
    @if($account && isset($account['esport_nav']))
      @php($esportNav = $account['esport_nav'])
      @php($esportPlayerUrl = $esportNav['url'])
      @php($esportQuery = $esportNav['query'])
      {{-- The row colour as a plain background, for the menu's hover --}}
      @php($esportRowClass = $esportNav['key'] === 'Other' ? ($esportSeriesColours[$esportNav['name']] ?? $esportRowColours['Other']) : $esportRowColours[$esportNav['key']])
      {{-- The league logo's own size, so the chip is its full width before the image loads and the row doesn't move --}}
      @php($esportLogoSize = @getimagesize(public_path(ltrim(rawurldecode(parse_url($esportNav['logo'], PHP_URL_PATH) ?? ''), '/'))) ?: null)
      @php($esportHover = preg_match('/#[0-9a-f]{6}/i', $esportRowClass, $hex) ? $hex[0] : '#315bb6')
      <div id="alt-account-{{ $index }}" class="relative group inline-block text-sm {{ in_array($index, $phoneAltKeys, true) ? '' : 'max-md:hidden' }}">
        <a data-battletag="{{ $account['battletag'] }} {{ $esportNav['name'] }}" class="mobile-secondary-nav-open nav-menu-trigger btn bg-teal hover:bg-lteal inline-flex items-center" tabindex="0" role="button" aria-haspopup="true" aria-expanded="false">{{ $account['battletag'] }}<span class="ml-2 inline-flex items-center"><img src="{{ $esportNav['logo'] }}" @if($esportLogoSize) width="{{ $esportLogoSize[0] }}" height="{{ $esportLogoSize[1] }}" @endif alt="{{ $esportNav['name'] }}" class="h-[1.4em] w-auto {{ $esportNav['key'] === 'Other' ? 'rounded-sm' : 'brightness-0 invert' }}"></span></a>
        <div data-battletag="{{ $account['battletag'] }} {{ $esportNav['name'] }}" style="--esport-hover: {{ $esportHover }};" class="nav-dropdown esport-nav-dropdown absolute hidden z-50 md:pt-3 md:right-0 md:min-w-[12.5rem] max-md:top-0 max-md:fixed max-md:w-full nav-dropdown-secondary-nav max-md:bg-gray-dark max-md:h-full">
            <div class="nav-dropdown-inner-wrapper">
              <div class="mobile-secondary-nav-name flex justify-between items-center md:hidden p-3 pl-4 bg-teal"><span class="inline-flex items-center">{{ $account['battletag'] }}<img src="{{ $esportNav['logo'] }}" @if($esportLogoSize) width="{{ $esportLogoSize[0] }}" height="{{ $esportLogoSize[1] }}" @endif alt="{{ $esportNav['name'] }}" class="h-[1.4em] w-auto ml-2 {{ $esportNav['key'] === 'Other' ? 'rounded-sm' : 'brightness-0 invert' }}"></span> <button class="close-secondary-nav bg-blue rounded px-3 py-1 min-w-[2.75rem] min-h-[2.5rem] text-lg" aria-label="{{ __('Close menu') }}">x</button></div>
              <!-- The league's own pages, where a player's menu has Analytics -->
              <div class="nav-flyout-wrapper">
                <a data-nav-flyout-toggle href="{{ $esportNav['main'] }}" class="flex justify-between items-center {{ $esportNav['key'] === 'Other' ? ($esportSeriesColours[$esportNav['name']] ?? $esportRowColours['Other']) : $esportRowColours[$esportNav['key']] }} font-bold"><span class="whitespace-nowrap"><img src="{{ $esportNav['logo'] }}" @if($esportLogoSize) width="{{ $esportLogoSize[0] }}" height="{{ $esportLogoSize[1] }}" @endif alt="{{ $esportNav['name'] }}" class="inline-block align-middle h-[1.1em] w-auto {{ $esportNav['key'] === 'Other' ? 'rounded-sm' : 'brightness-0 invert' }}">@if($esportNav['label'])<span class="ml-2 inline-block max-w-[9rem] max-md:max-w-none truncate align-middle" title="{{ $esportNav['name'] }}">{{ $esportNav['name'] }}</span>@endif</span> <span class="nav-flyout-arrow ml-2">›</span><basil-icon name="arrow" class="nav-flyout-chevron md:hidden text-xs ml-2 transition-transform rotate-90" aria-hidden="true"></basil-icon></a>
                <div class="nav-flyout">
                  <div class="nav-dropdown-inner-wrapper rounded-b rounded-r">
                    {{-- The full name, which the row cuts short --}}
                    {{-- Phones open this list with a tap on the row, so it always starts with the league's page --}}
                    <a href="{{ $esportNav['main'] }}" class="font-bold{{ $esportNav['label'] ? '' : ' md:hidden' }}">{{ $esportNav['name'] }}</a>
                    @foreach($esportNav['tabs'] as $tabUrl => $tabLabel)
                    <a href="{{ $tabUrl }}">{{ __($tabLabel) }}</a>
                    @endforeach
                  </div>
                </div>
              </div>
              <a href="{{ $esportPlayerUrl }}{{ $esportQuery }}">{{ __('Profile') }}</a>
              <a href="{{ $esportPlayerUrl }}/FriendFoe{{ $esportQuery }}">{{ __('Friends and Foes') }}</a>
              <nav-search-flyout
                list="heroes"
                :label="'Heroes'"
                :base-url-override="'{{ $esportPlayerUrl }}/Hero'"
                query="{{ $esportQuery }}"
                :all-label="'All Heroes'"
              ></nav-search-flyout>
              <div class="nav-flyout-wrapper">
                <a data-nav-flyout-toggle href="{{ $esportPlayerUrl }}/Role{{ $esportQuery }}" class="flex justify-between items-center">{{ __('Roles') }} <span class="nav-flyout-arrow ml-2">›</span><basil-icon name="arrow" class="nav-flyout-chevron md:hidden text-xs ml-2 transition-transform rotate-90" aria-hidden="true"></basil-icon></a>
                <div class="nav-flyout">
                  <div class="nav-dropdown-inner-wrapper rounded">
                    <a href="{{ $esportPlayerUrl }}/Role{{ $esportQuery }}">{{ __('All Roles') }}</a>
                    <a href="{{ $esportPlayerUrl }}/Role/Bruiser{{ $esportQuery }}">{{ __('Bruiser') }}</a>
                    <a href="{{ $esportPlayerUrl }}/Role/Healer{{ $esportQuery }}">{{ __('Healer') }}</a>
                    <a href="{{ $esportPlayerUrl }}/Role/Melee%20Assassin{{ $esportQuery }}">{{ __('Melee Assassin') }}</a>
                    <a href="{{ $esportPlayerUrl }}/Role/Ranged%20Assassin{{ $esportQuery }}">{{ __('Ranged Assassin') }}</a>
                    <a href="{{ $esportPlayerUrl }}/Role/Support{{ $esportQuery }}">{{ __('Support') }}</a>
                    <a href="{{ $esportPlayerUrl }}/Role/Tank{{ $esportQuery }}">{{ __('Tank') }}</a>
                  </div>
                </div>
              </div>
              <nav-search-flyout
                list="maps"
                :label="'Maps'"
                :base-url-override="'{{ $esportPlayerUrl }}/Map'"
                query="{{ $esportQuery }}"
                :all-label="'All Maps'"
              ></nav-search-flyout>
              <a href="{{ $esportPlayerUrl }}/Matchups{{ $esportQuery }}">{{ __('Matchups') }}</a>
              <nav-search-flyout
                list="heroes"
                :label="'Talents'"
                :base-url-override="'{{ $esportPlayerUrl }}/Talents'"
                query="{{ $esportQuery }}"
                :all-label="'All Talents'"
              ></nav-search-flyout>
              <a href="{{ $esportPlayerUrl }}/Match/History{{ $esportQuery }}">{{ __('Match History') }}</a>
              <a href="{{ $esportPlayerUrl }}/Match/Latest{{ $esportQuery }}">{{ __('Latest Match') }}</a>
              <remove-battletag-nav :index="{{ $index }}" class="remove-account text-right bg-surface-3"></remove-battletag-nav>
            </div>
        </div>
      </div>
    @elseif($account)
      <div id="alt-account-{{ $index }}" class="relative group inline-block text-sm {{ in_array($index, $phoneAltKeys, true) ? '' : 'max-md:hidden' }}">
        <a data-battletag="{{ $account['battletag'] }}" class="mobile-secondary-nav-open nav-menu-trigger btn bg-teal hover:bg-lteal " tabindex="0" role="button" aria-haspopup="true" aria-expanded="false">{{ $account['battletag'] }}@if(isset($regions[$account['region']]))<span class="ml-1 self-start text-xs font-bold leading-none">{{ $regions[$account['region']] }}</span>@endif</a>
        <div data-battletag="{{ $account['battletag'] }}" class="nav-dropdown absolute hidden z-50 md:pt-3 md:right-0 md:min-w-[12.5rem] max-md:top-0 max-md:fixed max-md:w-full nav-dropdown-secondary-nav max-md:bg-gray-dark max-md:h-full">
            <div class="nav-dropdown-inner-wrapper">
              <div class="mobile-secondary-nav-name flex justify-between items-center md:hidden p-3 pl-4 bg-teal">{{ $account['battletag'] }}@if(isset($regions[$account['region']])) ({{ $regions[$account['region']] }})@endif <button class="close-secondary-nav bg-blue rounded px-3 py-1 min-w-[2.75rem] min-h-[2.5rem] text-lg" aria-label="{{ __('Close menu') }}">x</button></div>
              <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}" >{{ __('Profile') }}</a>
              <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/FriendFoe" >{{ __('Friends and Foes') }}</a>
              <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Party" >{{ __('Party') }}</a>
              <nav-search-flyout
                :battletag="'{{ $account['battletag'] }}'"
                :blizz-id="{{ $account['blizz_id'] }}"
                :region="{{ $account['region'] }}"
                list="heroes"
                :label="'Heroes'"
                :subpath="'Hero'"
                :all-label="'All Heroes'"
              ></nav-search-flyout>
              <div class="nav-flyout-wrapper">
                <a data-nav-flyout-toggle href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Role" class="flex justify-between items-center">{{ __('Roles') }} <span class="nav-flyout-arrow ml-2">›</span><basil-icon name="arrow" class="nav-flyout-chevron md:hidden text-xs ml-2 transition-transform rotate-90" aria-hidden="true"></basil-icon></a>
                <div class="nav-flyout">
                  <div class="nav-dropdown-inner-wrapper rounded">
                    <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Role">{{ __('All Roles') }}</a>
                    <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Role/Bruiser">{{ __('Bruiser') }}</a>
                    <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Role/Healer">{{ __('Healer') }}</a>
                    <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Role/Melee%20Assassin">{{ __('Melee Assassin') }}</a>
                    <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Role/Ranged%20Assassin">{{ __('Ranged Assassin') }}</a>
                    <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Role/Support">{{ __('Support') }}</a>
                    <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Role/Tank">{{ __('Tank') }}</a>
                  </div>
                </div>
              </div>
              <nav-search-flyout
                :battletag="'{{ $account['battletag'] }}'"
                :blizz-id="{{ $account['blizz_id'] }}"
                :region="{{ $account['region'] }}"
                list="maps"
                :label="'Maps'"
                :subpath="'Map'"
                :all-label="'All Maps'"
              ></nav-search-flyout>
              <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Matchups">{{ __('Matchups') }}</a>
              <nav-search-flyout
                :battletag="'{{ $account['battletag'] }}'"
                :blizz-id="{{ $account['blizz_id'] }}"
                :region="{{ $account['region'] }}"
                list="heroes"
                :label="'Talents'"
                :subpath="'Talents'"
                :all-label="'All Talents'"
              ></nav-search-flyout>
              <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/MMR">{{ __('HP MMR Breakdown') }}</a>
              <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Awards">{{ __('Awards') }}</a>
              <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Match/History">{{ __('Match History') }}</a>
              <a href="/Player/{{ $account['battletag'] }}/{{ $account['blizz_id'] }}/{{ $account['region'] }}/Match/Latest">{{ __('Latest Match') }}</a>
              <remove-battletag-nav :index="{{ $index }}" class="remove-account text-right bg-surface-3"></remove-battletag-nav>
            </div>
        </div>
      </div>
    @endif
  @endforeach
  {{-- Phones: the language button and avatar follow the saved players --}}
  <language-picker id="nav-language-picker-phone" menu-key="nav-language-menu-phone" class="md:hidden" :locale="'{{ app()->getLocale() }}'" :locales="{{ json_encode(config('app.supported_locales')) }}" :authenticated="{{ json_encode($isAuthenticated) }}"><span class="relative flex md:ml-4 max-md:mr-1.5"><span class="relative flex w-11 h-11 bg-teal rounded"><span class="w-full h-full rounded flex items-center justify-center text-surface">@include('globeIcon', ['class' => 'text-xl'])</span><span class="absolute -top-1.5 -right-1.5 px-1 rounded bg-surface text-white text-[0.625rem] font-bold leading-[0.875rem]" aria-hidden="true">{{ $navLanguageBadge }}</span></span></span></language-picker>
  @if($isAuthenticated)
    @include('navUserMenu', ['menuId' => 'nav-user-menu-phone', 'menuClass' => 'md:hidden'])
  @else
    <custom-button id="nav-login-button-phone" class="btn bg-teal hover:bg-lteal inline-flex items-center min-h-11 md:hidden font-semibold text-sm px-4 py-1.5" :href="'/Authenticate/Battlenet'" :text="'Login'" :alt="'Login'" :color="'teal'">{{ __('Login') }}</custom-button>
  @endif
  <search-component :type="'alt'" :buttonText="'Find Player'" :labelText="'Enter a BattleTag'" class="max-md:hidden"><div class="search-component mt-auto py-4"><div class="flex items-stretch"><div class="relative flex-1"><basil-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-lteal pointer-events-none"></basil-icon><input type="text" class="variable-text px-4 py-3 pl-10 w-full rounded-l" placeholder="{{ __('Enter a BattleTag') }}" readonly tabindex="-1" aria-hidden="true"></div><button type="button" class="btn bg-blue hover:bg-lblue rounded-none font-semibold rounded-r" tabindex="-1" aria-hidden="true">{{ __('Find Player') }}</button></div></div></search-component>
</nav>
</div>
<mobile-nav-hack></mobile-nav-hack>