<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" >
  <head>
    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=G-XTN5LVP358"></script>
    <script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag('js', new Date());

    gtag('config', 'G-XTN5LVP358');
    </script>
    {{-- Read by resources/js/utils/adBlocker.js --}}
    <script>
      function setAdManagerState(state) {
        window.adManagerState = state;
        window.dispatchEvent(new Event('ad-manager-state'));
      }
      // An ad blocker seen in the last day (utils/adBlocker.js): marked before the page draws, so the top banner's
      // space is the notice's, not the ad's, from the first paint
      try {
        var adBlockerSeen = JSON.parse(localStorage.getItem('ad-blocker-detected'));
        if (adBlockerSeen && Date.now() - adBlockerSeen.at < 86400000) {
          document.documentElement.classList.add('ad-blocked');
        }
      } catch (e) {}
    </script>

    {{-- Pages with @section('no_ads') (error pages, the home page) load no ads at all --}}
    @sectionMissing('no_ads')
    <script src="https://hb.vntsm.com/v3/live/ad-manager.min.js" type="text/javascript" data-site-id="60f587eddd63d722e7e57bc1" data-mode="scan" async onload="setAdManagerState('loaded')" onerror="setAdManagerState('blocked')"></script>
    @endif

    <!-- Favicons -->
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/logo/heroesprofilelogo.png') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/logo/heroesprofilelogo.png') }}">
    <link rel="icon" type="image/png" sizes="96x96" href="{{ asset('images/logo/heroesprofilelogo.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/logo/heroesprofilelogo.png') }}">
    <link rel="icon" type="image/png" sizes="512x512" href="{{ asset('images/logo/heroesprofilelogo.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/logo/heroesprofilelogo.png') }}">
    <meta name="msapplication-TileImage" content="{{ asset('images/logo/heroesprofilelogo.png') }}">
    <meta name="theme-color" content="#000000">
    <link rel="manifest" href="/manifest.webmanifest">

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1,  user-scalable=yes">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="global-debug-banner" content="{{ config('global.debug_banner') ? 1 : 0 }}">
    {{-- Read here, before the layout's own queries below --}}
    @php
      $pageDataSource = config('global.debug_banner') && \App\Support\DataSourceDebug::allowed() ? \App\Support\DataSourceDebug::summary() : null;
    @endphp

    <title>@yield('title') | Heroes Profile</title>
    <meta name = "keywords" content = "@yield('meta_keywords')" />
    <meta name = "description" content = "@yield('meta_description')" />
    {{-- Pages that shouldn't be in search results (signed-in pages) set this --}}
    @hasSection('robots')
    <meta name="robots" content="@yield('robots')">
    @endif

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="@yield('canonical', config('app.canonical_url').request()->getPathInfo())">
    <meta property="og:title" content="@yield('title') | Heroes Profile">
    <meta property="og:description" content="@yield('meta_description')">
    <meta property="og:image" content="@yield('og_image', asset('images/logo/heroesprofilelogo.png'))">
    <meta property="og:site_name" content="Heroes Profile">

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('title') | Heroes Profile">
    <meta name="twitter:description" content="@yield('meta_description')">
    <meta name="twitter:image" content="@yield('og_image', asset('images/logo/heroesprofilelogo.png'))">

    <!-- Canonical URL -->
    {{-- The path without its query, unless the page names its own (one that is a query, like a Heroes International tournament) --}}
    <link rel="canonical" href="@yield('canonical', config('app.canonical_url').request()->getPathInfo())">

    @include('layouts.fonts')

    <!-- Korean and Chinese pages: their own Noto Sans, which the font stack in app.css puts after Roboto.
         Google splits it into small pieces by character, so a page only downloads the characters it uses. -->
    @php
      $languageFont = ['ko' => 'Noto+Sans+KR', 'zh-CN' => 'Noto+Sans+SC', 'zh-TW' => 'Noto+Sans+TC'][str_replace('_', '-', app()->getLocale())] ?? null;
    @endphp
    @if($languageFont)
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family={{ $languageFont }}:wght@400;500;700&display=swap">
    @endif

    <!-- Preconnect to external domains -->
    <link rel="preconnect" href="https://www.googletagmanager.com">
    <link rel="preconnect" href="https://www.google-analytics.com">
    <link rel="preconnect" href="https://hb.vntsm.com">

    <!-- Organization structured data for Google search branding -->{{-- Its "context" key is written with @@: Blade reads a single @ before it as its own context directive --}}
    <script type="application/ld+json">
    {
      "@@context": "https://schema.org",
      "@type": "Organization",
      "name": "Heroes Profile",
      "url": "https://www.heroesprofile.com",
      "logo": "https://www.heroesprofile.com/images/logo/heroesprofilelogo.png",
      "sameAs": [
        "https://x.com/HeroesProfile",
        "https://www.reddit.com/r/heroesprofile/",
        "https://www.patreon.com/heroesprofile",
        "https://opencollective.com/heroes-profile",
        "https://github.com/Heroes-Profile/heroesprofile"
      ]
    }
    </script>

    {{-- What this page is, from its own title and description, so search engines get the page's summary without it
         being on screen. Section content comes back HTML-escaped, so it's decoded before going into JSON. --}}
    @php
      $seoText = fn ($section) => trim(html_entity_decode($__env->yieldContent($section), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
      $webPage = array_filter([
          '@context' => 'https://schema.org',
          '@type' => 'WebPage',
          'name' => $seoText('title'),
          'description' => $seoText('meta_description'),
          'url' => trim($__env->yieldContent('canonical', config('app.canonical_url').request()->getPathInfo())),
          'inLanguage' => str_replace('_', '-', app()->getLocale()),
          'isPartOf' => ['@type' => 'WebSite', 'name' => 'Heroes Profile', 'url' => 'https://www.heroesprofile.com'],
      ]);
    @endphp
    <script type="application/ld+json">{!! json_encode($webPage, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    {{-- A page's own structured data, e.g. a player's profile and breadcrumbs --}}
    @stack('structured_data')

    {{-- The nav flyouts' lists, once per page rather than inline in every flyout. --}}
    @php
      $navLists = [
        'heroes' => collect($bladeGlobals['heroes'] ?? [])->map(fn ($hero) => ['id' => $hero->id, 'name' => $hero->name, 'short_name' => $hero->short_name])->values(),
        'maps' => collect($bladeGlobals['maps'] ?? [])->map(fn ($map) => ['id' => $map->map_id, 'name' => $map->name])->values(),
      ];
    @endphp
    {{-- Who has the void eye, and whether the owner crown is hidden. Read by voidEye.js. --}}
    @php
      $globalDataService = app(\App\Services\GlobalDataService::class);
      $flairState = [
        'void_eye' => $globalDataService->getVoidEyeHolders(),
        'owner_hidden' => $globalDataService->isFlairHidden('owner', 67280, 1),
      ];
    @endphp
    <script>
      window.navLists = {!! json_encode($navLists, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};
      window.flairState = {!! json_encode($flairState, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};
      {{-- Battle.net login lifts the global pages' two-major-patch limit --}}
      window.loggedIn = {{ json_encode(Auth::check()) }};
      @if (app()->getLocale() !== 'en')
      {{-- English hero/map name => name in the chosen language, read by $heroName / $mapName --}}
      window.gameStrings = {!! json_encode(app(\App\Services\LocalizedGameStrings::class)->names(app()->getLocale()), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_FORCE_OBJECT) !!};
      @endif
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- lang/{locale}.json, read by $t: app.js loads it, fetched alongside app.js --}}
    {!! \App\Support\PageChunkPreload::language(app()->getLocale()) !!}
    {{-- The page's own component chunks, fetched alongside app.js rather than after it --}}
    {!! \App\Support\PageChunkPreload::links($__env->yieldContent('content')) !!}
    <style>.void-eye-img{ background-image: url('{{ asset('images/event/xalatath/void-eye.svg') }}'); }</style>

</head>
<body class="bg-page page-background text-white dark-mode @yield('body_class')">
  {{-- The text size scales with 100vw (app.css). Chrome first works that out without the scrollbar's gutter and only
       redoes it when <html> next changes (the ad check, a menu), so the page shrank a little after loading. A layout
       and a class change here settle it before anything is drawn --}}
  <script>document.documentElement.offsetWidth; document.documentElement.classList.add('vw-ready');</script>
  <div id="app" class="relative flex flex-col" style="min-height:100vh; ">
    {{-- Keyboard users jump past the nav; hidden until it has focus --}}
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[10000] focus:bg-teal focus:text-white focus:px-4 focus:py-2 focus:rounded">{{ __('Skip to content') }}</a>
    @sectionMissing('no_ads')
    @unless(session('patreonSubscriberAdFree'))
    {{-- The ad-blocker notice is plain page markup, shown by html.ad-blocked (set in the head when a blocker was seen
         in the last day, or by utils/adBlocker.js when one is found), so it is the same from the first paint on --}}
    <div class="ad-blocker-notice">
      <div class="bg-teal px-20 py-2 text-xs text-center max-md:hidden">{{ __('Heroes Profile uses ads to help fund site running costs.') }} {{ __('Please consider allowing ads or support us through patreon at') }} <a class="link-text break-all" href="https://www.patreon.com/heroesprofile" target="_blank">https://www.patreon.com/heroesprofile</a></div>
      <details class="group bg-teal px-4 py-2 text-sm text-center md:hidden">
        <summary class="cursor-pointer list-none">{{ __('Heroes Profile uses ads to help fund the site.') }} <span class="link group-open:hidden">{{ __('Read more') }}</span></summary>
        {{ __('Please consider allowing ads or support us through patreon at') }} <a class="link-text break-all" href="https://www.patreon.com/heroesprofile" target="_blank">https://www.patreon.com/heroesprofile</a>
      </details>
    </div>
    @endunless
    {{-- The top ad. Until Vue draws it, its tag holds the ad's space (none with an ad blocker) --}}
    <horizontal-banner-ad :patreon-user="{{ json_encode(session('patreonSubscriberAdFree')) }}" >
      @unless(session('patreonSubscriberAdFree'))
      <div class="ad-banner-placeholder"></div>
      @endunless
    </horizontal-banner-ad>
    @endif


    {{-- The header alert (header_alert): a bar across the top, above the nav, as on the old design. Admin-written HTML, so
         it can carry links; not dismissible. Phones get one line that opens it --}}
    @if(isset($headeralert) && $headeralert !== null)
      <div class="bg-red text-sm text-center px-4 py-1.5 max-md:hidden [&_a]:underline">{!! $headeralert !!}</div>
      <details class="group bg-red text-sm text-center px-4 py-2 md:hidden [&_a]:underline">
        <summary class="cursor-pointer list-none">{{ __('Site update.') }} <span class="underline group-open:hidden">{{ __('Read more') }}</span></summary>
        {!! $headeralert !!}
      </details>
    @endif

    {{-- The notices under the nav: the admin one (site_notice), and a new uploader release's for UPLOADER_NOTICE_DAYS.
         Each is closed on its own, by its own cookie. The uploader's is in the classic design banner's colours, not the admin red --}}
    @php($siteNotices = collect([
      isset($sitenotice) && $sitenotice !== null ? ['alert' => $sitenotice, 'dismissKey' => md5($sitenotice), 'cookie' => 'site_notice_dismissed', 'background' => 'bg-red'] : null,
      isset($uploadernotice) && $uploadernotice !== null ? ['alert' => e(__('Uploader :version is out.', ['version' => $uploadernotice['version']])).' <a href="/Upload" class="link-text text-lteal hover:text-white">'.e(__('Download it')).'</a> '.e(__('or update directly in the uploader.')), 'dismissKey' => $uploadernotice['version'], 'cookie' => 'uploader_notice_dismissed', 'background' => 'bg-surface-3'] : null,
    ])->filter(fn ($notice) => $notice !== null && request()->cookie($notice['cookie']) !== $notice['dismissKey'])->values())
    @php($siteNoticeShowing = $siteNotices->isNotEmpty())
    @include('nav', [
    'isAuthenticated' => Auth::check(),
    'mainSearchAccount' => $main_search_account,
    'altSearchAccounts' => [$alt_search_account1, $alt_search_account2, $alt_search_account3],
    'regions' => $bladeGlobals["regions"],
    ])


    {{-- Phones: the site notice (site_notice) floats over the page under the header.
         Desktop shows it centred in the strip under the nav (nav.blade.php) --}}
    @if($siteNoticeShowing)
      <site-notice class="md:hidden" :notices="{{ json_encode($siteNotices) }}"></site-notice>
    @endif

    

    @sectionMissing('no_ads')
    <rich-media-ad :patreon-user="{{ json_encode(session('patreonSubscriberAdFree')) }}"></rich-media-ad>
    @endif

    {{-- display: contents, so the page's own blocks stay children of #app's column as before --}}
    <main class="contents">
    {{-- The skip link's target: main itself has no box to scroll to --}}
    <div id="main-content" tabindex="-1" class="outline-none"></div>
    @if($pageDataSource !== null)
    <data-source-debug-banner :page-source="{{ json_encode($pageDataSource) }}"></data-source-debug-banner>
    @endif
    <global-refresh-notice></global-refresh-notice>
    @yield('content')
    </main>

    {{-- Pages with their own bottom section place this ad themselves --}}
    @if (! $__env->hasSection('own_bottom_ad') && ! $__env->hasSection('no_ads'))
    <dynamic-banner-ad  :patreon-user="{{ json_encode(session('patreonSubscriberAdFree')) }}" :index="{{ json_encode(0) }}" :mobile-override="{{ json_encode(false) }}"></dynamic-banner-ad>
    @endif

    {{-- Phones: room above the footer for the help button, which sits there once the page reaches the bottom, so it doesn't cover the last of the content.
         Pages with @section('no_footer') (the dashboard's full-screen canvas) keep only its popups --}}
    @php($noFooter = $__env->hasSection('no_footer'))
    <footer class="{{ $noFooter ? '' : 'mt-auto '.$__env->yieldContent('footer_gap', 'pt-[10rem]').' max-md:!pt-24' }}">
      @unless($noFooter)
      @if(isset($isBackendOff) && $isBackendOff)
        <div class="bg-red text-sm text-center p-1">
          {{ __('The backend is currently offline. Some features may not be available. Please contact :email', ['email' => 'zemill@heroesprofile.com']) }}
        </div>
      @endif
      {{-- data-footer-bar: the help button (help-chat) rises to sit just above this, credit included, once it scrolls into view --}}
      <div data-footer-bar>
      {{-- The redesign's credit, for everyone until March 2027 --}}
      @if(now()->lt('2027-03-01'))
        @php($redesigner = collect(config('team.contributors'))->firstWhere('name', 'Bluray'))
        <redesign-credit :name="'Bluray'" :discord="{{ json_encode($redesigner['discord'] ?? null) }}"></redesign-credit>
      @endif
      <div class="bg-surface text-sm px-4 md:px-8 py-6">
        {{-- Desktop: three columns, the outer two sharing what's left, so the links sit at the true centre whatever the sides' widths --}}
        <div class="max-w-[116rem] mx-auto flex flex-col items-center gap-4 text-center md:grid md:grid-cols-[1fr_auto_1fr] md:text-left">
          <div>
            @if(isset($maxReplayID) && ! (isset($isBackendOff) && $isBackendOff))
              {{ __('Patch :patch', ['patch' => $latestPatch]) }}<span class="mx-3">|</span>{{ __(':count replays', ['count' => is_numeric($maxReplayID) ? number_format($maxReplayID) : $maxReplayID]) }}
            @endif
          </div>
          <div class="space-x-3">
            <a href="/FAQ" class="link">{{ __('FAQ') }}</a>
            <a href="/Privacy/Policy" class="link">{{ __('Privacy Policy') }}</a>
            <a href="/Terms/Of/Service" class="link">{{ __('Terms of Service') }}</a>
            {{-- This page on the classic design, saving the choice first --}}
            <a href="/Design/classic?to={{ urlencode(request()->getRequestUri()) }}" class="link">{{ __('Classic design') }}</a>
          </div>
          <div class="md:justify-self-end">Skill Tree Development, LLC<span class="mx-3">|</span>Heroes Profile<span class="mx-3">|</span><a href="/Team" class="link">{{ __('Team') }}</a></div>
        </div>
      </div>
      </div>
      @endunless
      <footer-popup-disclaimer></footer-popup-disclaimer>
      @if (app()->getLocale() !== 'en')
      <translation-notice :locale="'{{ app()->getLocale() }}'"></translation-notice>
      @endif
      <help-chat :logged-in="{{ json_encode(Auth::check()) }}"></help-chat>
      @guest
      <login-popup></login-popup>
      @endguest
    </footer>
  </div>

  @stack('scripts')
</body>
</html>