{{-- The logged-in (or main) player's own pages, as one list of nav-dropdown rows. Shown in the avatar menu when logged
     in (navUserMenu), and as its own nav menu for a main player saved without logging in. Analytics, a filled row,
     keeps a gap from the battletag section above it --}}
@if (Auth::check() && app(\App\Services\AnalyticsService::class)->isAllowed(Auth::user()))
<div class="nav-flyout-wrapper">
    <a data-nav-flyout-toggle href="/Analytics" class="flex justify-between items-center bg-blue hover:bg-teal [.nav-flyout-wrapper:hover>&]:bg-teal font-bold md:mt-1.5"><span><i class="fas fa-chart-line mr-2"></i>{{ __('Analytics') }}</span> <span class="nav-flyout-arrow ml-2">›</span><basil-icon name="arrow" class="nav-flyout-chevron md:hidden text-xs ml-2 transition-transform rotate-90" aria-hidden="true"></basil-icon></a>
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
<a href="/Analytics" class="bg-blue hover:bg-teal font-bold md:mt-1.5"><i class="fas fa-chart-line mr-2"></i>{{ __('Analytics') }}</a>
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
