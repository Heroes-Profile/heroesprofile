<template>
  <!-- Changing what these say: raise terms_version in config/dashboard.php, so everyone agrees again -->
  <doc-page
    :heading="$t('Board Terms')"
    :subheading="$t('Last updated: January 2027')"
    :sections="[
      { id: 'agreeing', title: $t('1. Agreeing to These Terms') },
      { id: 'not-allowed', title: $t('2. Not Allowed on a Board') },
      { id: 'what-we-do', title: $t('3. What We Can Do') },
      { id: 'your-boards', title: $t('4. Your Boards') },
      { id: 'contact', title: $t('5. Contact') }
    ]"
    :links="[
      { text: $t('Terms of Service'), href: '/Terms/Of/Service' },
      { text: $t('Privacy Policy'), href: '/Privacy/Policy' },
    ]"
    :footer="$t('Skill Tree Development, LLC | Heroes Profile')"
  >
    <template #notice><legal-translation-notice></legal-translation-notice></template>
    <template #agreeing>
      <p>{{ $t('Anyone you share or publish a board with sees what you put on it. By sharing or publishing a board, you agree to these terms.') }}</p>
    </template>
    <template #not-allowed>
      <ul class="list-disc list-outside pl-5 flex flex-col gap-2">
        <li>{{ $t('Racism, slurs, or hate towards anyone for who they are') }}</li>
        <li>{{ $t('Sexual or lewd content, in words or drawn with shapes') }}</li>
        <li>{{ $t('Harassment: insulting, threatening, accusing or calling out a player, team or anyone else') }}</li>
        <li>{{ $t('Anyone\'s private information, such as real names, addresses or contact details they haven\'t made public') }}</li>
        <li>{{ $t('Posing as Heroes Profile, Blizzard or another person') }}</li>
        <li>{{ $t('Spam, adverts, scams, or links to harmful or illegal content') }}</li>
        <li>{{ $t('Anything illegal, or a way around these rules, such as misspelled slurs or text hidden behind a card') }}</li>
      </ul>
      <p>{{ $t('Criticism of heroes, patches and the game is fine.') }}</p>
    </template>
    <template #what-we-do>
      <ul class="list-disc list-outside pl-5 flex flex-col gap-2">
        <li>{{ $t('Boards are checked, by software and by people, before or after they can be seen. Passing a check doesn\'t mean a board is allowed.') }}</li>
        <li>{{ $t('We can refuse, hide or remove any board, or turn off its link, at any time.') }}</li>
        <li>{{ $t('If you break these terms we can ban your account from dashboards. Your boards, links and published boards go offline, and you can\'t make new ones. We don\'t have to warn you first.') }}</li>
      </ul>
    </template>
    <template #your-boards>
      <ul class="list-disc list-outside pl-5 flex flex-col gap-2">
        <li>{{ $t('You\'re responsible for what\'s on your boards, including what you change after sharing them.') }}</li>
        <li>{{ $t('They stay yours. You let Heroes Profile show the boards you share or publish, and let other people save their own copy of the ones you publish.') }}</li>
        <li>{{ $t('A board you publish stays public. You can\'t take it down yourself, and deleting your own board doesn\'t remove it. Contact us if it has to come down.') }}</li>
        <li>{{ $t('When a board comes down, copies people have already saved stay.') }}</li>
      </ul>
    </template>
    <template #contact>
      <p>{{ $t('Questions, or you think we got it wrong:') }} <a class="link-text" href="/Contact">{{ $t('contact us') }}</a>.</p>
    </template>
  </doc-page>
</template>

<script>
export default {
  name: 'DashboardTerms',
}
</script>
