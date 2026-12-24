<template>
  <div>
    <!-- Laid out like the Upload page: the heading with a grey subline, then panel cards across the page's width -->
    <page-heading :heading="'The New Replay Uploader'"></page-heading>
    <div class="max-w-[120rem] w-full mx-auto px-4 md:px-8 -mt-2 mb-4">
      <span class="uppercase text-gray-medium">{{ $t('One app for Windows, macOS and Linux') }}</span>
    </div>

    <div class="max-w-[120rem] w-full mx-auto px-4 md:px-8 flex flex-col gap-6">
      <panel-box title="What's new" :divider="false">
        <div class="grid md:grid-cols-[1fr_auto] gap-8 items-start">
          <div class="flex flex-col gap-5 min-w-0">
            <p class="text-subtext">{{ $t("The Heroes Profile uploader has been rewritten. It's now one app for Windows, macOS and Linux, and it replaces the old Windows-only uploader. It looks and works the same: it watches your replay folder and uploads each game when it finishes, with the pre-match and post-match pages.") }}</p>
            <!-- Checks, as the Upload page's feature list -->
            <ul class="flex flex-col gap-3.5">
              <li v-for="item in whatsNew" :key="item" class="flex gap-2.5">
                <span class="w-5 h-5 mt-0.5 rounded-[0.25rem] bg-teal flex items-center justify-center shrink-0"><basil-icon name="check" class="text-xs text-white"></basil-icon></span>
                <span>{{ $t(item) }}</span>
              </li>
            </ul>
          </div>
          <!-- A click opens it full size -->
          <zoomable-image src="/images/miscellaneous/uploader.png" alt="The Heroes Profile replay uploader" class="w-full md:w-[30rem]"></zoomable-image>
        </div>
      </panel-box>

      <!-- Both cards as tall as the row, so Problems? reaches the bottom beside the longer card -->
      <div class="grid xl:grid-cols-[1288fr_600fr] gap-6">
        <panel-box title="Moving from the old uploader" subtitle="The old uploader won't update itself to the new one, so this is a one-time install." :divider="false">
          <ol class="flex flex-col gap-3.5">
            <li v-for="(step, index) in movingSteps" :key="step" class="flex gap-3">
              <span class="w-6 h-6 shrink-0 rounded-[0.25rem] bg-surface-1 flex items-center justify-center text-sm font-bold text-lteal">{{ index + 1 }}</span>
              <span>{{ $t(step) }}</span>
            </li>
          </ol>
          <div class="flex items-start gap-3 rounded bg-surface-1 border-l-4 border-teal px-5 py-3 text-sm">
            <basil-icon name="info" class="text-lteal text-xl shrink-0"></basil-icon>
            <span>{{ $t("Don't run both at once, or they'll both upload every game. The new one warns you if the old one is still running.") }}</span>
          </div>
        </panel-box>

        <panel-box title="Problems?" :divider="false">
          <p class="text-subtext">{{ $t('Open an issue on the uploader\'s GitHub and include the log. "Show log" in the uploader opens the folder.') }}</p>
          <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
            <a class="inline-flex items-center link-more" :href="repository + '/issues'" target="_blank" rel="noopener">{{ $t('Open an issue') }}</a>
            <a class="inline-flex items-center link-more" :href="repository + '/blob/master/packaging/INSTALL.md'" target="_blank" rel="noopener">{{ $t('Install instructions') }}</a>
            <!-- The FAQ's Uploader Settings topic; the uploader's (i) buttons open its questions -->
            <a class="inline-flex items-center link-more" href="/FAQ#topic-uploader-settings">{{ $t('What each option does') }}</a>
          </div>
        </panel-box>
      </div>

      <panel-box title="Download" :divider="false">
        <uploader-downloads :show-ranks="true"></uploader-downloads>
      </panel-box>

      <!-- #rank-reading: the Upload page and the Storm League Rank leaderboard link here -->
      <panel-box id="rank-reading" class="scroll-mt-4" title="Rank reading (opt-in)" subtitle="If you play Storm League, this is the one to install: your real rank, and the ranks of everyone in your games, show up on Heroes Profile." :divider="false">
        <p class="text-subtext">{{ $t('The game doesn\'t put your Storm League rank in the replay file, so Heroes Profile couldn\'t get real in-game ranks from replays. It does show them on the loading screen, though. The "with rank reading" downloads, for Windows, macOS and Linux, are the same uploader plus a reader for that loading screen.') }}</p>
        <div class="grid xl:grid-cols-2 gap-6">
          <div class="flex flex-col gap-3">
            <h3 class="text-lg font-bold">{{ $t('How it works') }}</h3>
            <ul class="flex flex-col gap-3">
              <li v-for="item in rankReading" :key="item" class="flex gap-2.5">
                <span class="w-5 h-5 mt-0.5 rounded-[0.25rem] bg-teal flex items-center justify-center shrink-0"><basil-icon name="check" class="text-xs text-white"></basil-icon></span>
                <span>{{ $t(item) }}</span>
              </li>
            </ul>
          </div>
          <div class="flex flex-col gap-3">
            <h3 class="text-lg font-bold">{{ $t('Requirements') }}</h3>
            <ul class="flex flex-col gap-3">
              <li v-for="item in requirements" :key="item.system" class="flex flex-col gap-0.5 rounded bg-surface-1 px-4 py-3">
                <span class="flex items-center gap-2 font-bold"><i :class="item.icon"></i>{{ item.system }}</span>
                <span class="text-sm text-subtext">{{ $t(item.text) }}</span>
              </li>
            </ul>
          </div>
        </div>
      </panel-box>
    </div>
  </div>
</template>

<script>
export default {
  name: 'UploaderGuide',
  data() {
    return {
      repository: 'https://github.com/Heroes-Profile/HeroesProfile.Uploader',
      whatsNew: [
        'Windows, macOS (Apple Silicon and Intel) and Linux, all from the same app.',
        "On Linux, point it at your Wine/Proton prefix. There's also a plain tar.gz build that can run headless as a systemd service.",
        'Nothing else to install (no .NET), and it updates itself. When an update is ready you\'ll see a "Restart now" banner.',
        'The Windows and Mac builds are code-signed, and the Linux downloads come with signed checksums.',
        'A new pre-match page, and a second theme to choose from.',
        'Each replay in the list shows its Heroes Profile ID and links to its match page.',
        "AI games and Brawls are skipped. AI games don't open a pre-match page either.",
      ],
      movingSteps: [
        'Download and install the new uploader below. It installs for your user only, so no admin is needed.',
        'On its first start it copies your settings from the old uploader, including your Twitch key.',
        "It also copies the old uploader's record of what's already been uploaded, so nothing is uploaded twice.",
        'It then offers to uninstall the old uploader. Say yes, or remove it later from Settings → Apps ("Heroesprofile").',
      ],
      rankReading: [
        'It\'s off until you turn on "Read ranks from the loading screen" in Settings.',
        "When it's on, it captures the game window for the first ~15 seconds of the loading screen.",
        "In Storm League games it reads each player's rank off the loading screen. Once the game's replay is uploaded, those ranks are sent to Heroes Profile, stored, and shown on each player's profile. Every other mode is thrown away and never sent.",
        "A rank is only kept for a player who is in that game's replay, and only when the reader is confident the rank card is theirs.",
        'Beta builds also send a few loading-screen card strips so we can keep improving the reader. When we have enough, the site tells them to stop.',
        "It updates on its own channel, so a normal install is never moved onto it, and the normal download doesn't include any of the capture code.",
      ],
      requirements: [
        { system: 'Windows', icon: 'fab fa-windows', text: 'Windows 10 (2004) or later. Windows may draw a yellow outline around the game while it captures. On Windows 11 you can hide it in Settings. Windows 10 always shows it.' },
        { system: 'macOS', icon: 'fab fa-apple', text: 'macOS 14 (Sonoma) or later. The first time it captures, macOS asks whether the uploader may record the screen: allow it under System Settings → Privacy & Security → Screen Recording, then restart the uploader.' },
        { system: 'Linux', icon: 'fab fa-linux', text: 'The game under Wine or Proton, on X11 or a Wayland desktop with XWayland (the usual setup).' },
      ],
    };
  },
};
</script>
