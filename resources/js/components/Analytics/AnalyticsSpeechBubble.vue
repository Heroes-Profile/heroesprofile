<template>
  <!-- The Heroes Profile logo is the announcer, its line beside it on a dark row (teal edge unless edge is off). Logo at the top, so long lines read down from it. -->
  <div class="flex items-start gap-4 rounded-2xl bg-surface-1 pl-4 pr-5 py-3" :class="{ 'border-l-4 border-teal': edge }">
    <img
      :src="logo"
      alt="Heroes Profile"
      :title="$t('Heroes Profile')"
      class="w-10 h-auto shrink-0 announcer-logo"
      :class="{ talking }"
      @animationend="$emit('done')"
    >
    <div class="speech-bubble flex-1" :class="{ pop: talking, 'two-lines': twoLines }" :title="title">
      <slot></slot>
    </div>
  </div>
</template>

<script>
// Shared by the replay viewer's announcer and the Coaching summary
export default {
  name: 'AnalyticsSpeechBubble',
  props: {
    // Plays the logo's bounce and the bubble's pop; emits done when the bounce ends
    talking: Boolean,
    // Fixed two-line height, so a live feed never shifts the page
    twoLines: Boolean,
    title: { type: String, default: '' },
    // The teal edge on the left (Coaching); the replay announcer goes without
    edge: { type: Boolean, default: true },
    // Another Heroes Profile logo to speak with (the help chat's Diablo and Xal'atath)
    logo: { type: String, default: '/images/logo/heroesprofilelogo.png' },
  },
  emits: ['done'],
};
</script>

<style scoped>
.announcer-logo.talking {
  animation: announcer-talk 1.1s ease-in-out;
}

.speech-bubble {
  position: relative;
  line-height: 1.4;
}

.speech-bubble.two-lines {
  /* Exactly two lines, whatever the text, level with the logo */
  height: 2.8em;
  display: flex;
  align-items: center;
}

.speech-bubble.pop {
  animation: bubble-pop 0.3s ease-out;
}

@keyframes bubble-pop {
  0% { transform: scale(0.92); opacity: 0.6; }
  100% { transform: scale(1); opacity: 1; }
}

@keyframes announcer-talk {
  0% { transform: translateY(0) rotate(0); }
  20% { transform: translateY(-0.1875rem) rotate(-5deg); }
  45% { transform: translateY(0) rotate(4deg); }
  70% { transform: translateY(-2px) rotate(-2deg); }
  100% { transform: translateY(0) rotate(0); }
}

@media (prefers-reduced-motion: reduce) {
  .announcer-logo.talking,
  .speech-bubble.pop {
    animation: none;
  }
}
</style>
