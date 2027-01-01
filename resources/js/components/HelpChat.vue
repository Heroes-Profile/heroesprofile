<template>
  <!-- Bottom-left help (the video ad takes bottom-right). One box: the FAQ and site pages answer first, the assistant only when asked. Sits above the cookie banner while it shows. -->
  <!-- Above the nav (z-[52]), so a tall panel's close button isn't under it -->
  <!-- Bottom left, lifted above the footer once it scrolls into view (footerLift); the cookie notice may sit beside or under it -->
  <!-- Closed up to laptop widths (1666): a slim tab against the left edge, so it covers next to nothing -->
  <div :class="['fixed z-[53] flex flex-col items-start gap-3', open ? 'left-4' : 'left-4 max-[1666px]:left-0']" :style="{ bottom: `calc(${footerLift}px + 1rem)` }">
    <div v-if="open" :class="expanded ? 'w-[47.5rem]' : 'w-[26.25rem] h-[35rem] max-md:h-[65dvh]'" :style="{ height: expanded ? `calc(100dvh - 8rem - ${footerLift}px)` : null, maxHeight: `calc(100dvh - 8rem - ${footerLift}px)` }" class="max-w-[calc(100vw-2rem)] bg-surface-4 rounded-2xl border border-white/20 shadow-[0_0.5rem_2rem_rgba(0,0,0,0.7)] flex flex-col overflow-hidden">
      <!-- Window controls top-right: expand, divider, close -->
      <div class="flex items-center justify-between px-5 py-4 border-b border-white/10">
        <div class="flex items-center gap-4">
          <span class="font-bold text-lg">{{ $t('Help') }}</span>
          <button v-if="messages.length" class="text-sm underline" :disabled="!!loading" @click="newChat">{{ $t('New chat') }}</button>
        </div>
        <div class="flex items-center gap-2">
          <button class="max-md:hidden w-8 h-8 rounded flex items-center justify-center hover:bg-white/10 transition-colors" :aria-label="$t(expanded ? $t('Make help smaller') : $t('Make help bigger'))" :title="expanded ? $t('Smaller') : $t('Bigger')" @click="toggleExpanded">
            <i :class="expanded ? 'fas fa-down-left-and-up-right-to-center' : 'fas fa-up-right-and-down-left-from-center'"></i>
          </button>
          <span class="max-md:hidden w-px h-5 bg-white/20" aria-hidden="true"></span>
          <button class="w-8 h-8 rounded flex items-center justify-center hover:bg-white/10 transition-colors" :aria-label="$t('Close help')" :title="$t('Close')" @click="toggle">
            <basil-icon name="cross" class="text-lg"></basil-icon>
          </button>
        </div>
      </div>

      <div ref="messageList" class="relative flex-1 min-h-0 overflow-y-auto px-5 py-4 flex flex-col gap-3 text-sm">
        <!-- The Heroes Profile logo answers, like the Analytics announcer -->
        <!-- Opened from the first-visit note, the panel greets them with this -->
        <analytics-speech-bubble v-if="!messages.length && showIntro" :talking="true">
          <span class="font-bold">{{ $t('New:') }}</span>
          {{ $t(`Got a question about Heroes Profile? Ask it here, like ":one" or ":two" I'll find the right page or FAQ answer, and if you're logged in with Battle.net the assistant can help with the rest.`, { one: $t("What's the best Valla build?"), two: $t('How do I upload my replays?') }) }}
        </analytics-speech-bubble>
        <analytics-speech-bubble v-else-if="!messages.length">{{ $t('Ask me anything about Heroes Profile, like ":one" or ":two"', { one: $t("What's the best Valla build?"), two: $t('How do I upload my replays?') }) }}</analytics-speech-bubble>
        <template v-for="(message, index) in messages" :key="index">
          <!-- What the FAQ and site pages had, with the choice to ask the assistant -->
          <analytics-speech-bubble v-if="message.role === 'results'" :data-message="index" :logo="message.logo || undefined" :talking="talkingIndex === index" @done="talkingIndex = null">
            <div class="flex flex-col gap-3">
              <span v-if="message.line" class="italic font-medium">{{ message.line }}</span>
              <template v-if="message.faq.length || message.pages.length">
                <span class="text-xs opacity-70">{{ $t("Here's what I found") }}</span>
                <!-- Pages first: usually where they want to go -->
                <div v-if="message.pages.length" class="flex flex-col gap-1">
                  <span class="font-bold">{{ $t('Pages') }}</span>
                  <div v-for="page in message.pages" :key="page.url">
                    <a v-if="!page.url.includes('{')" :href="page.url" class="link">{{ page.name }}</a>
                    <span v-else class="font-medium">{{ page.name }}</span>
                    <span>: {{ page.description }}</span>
                    <span v-if="message.examples && page.url.startsWith('/Player/')" class="text-xs opacity-70"> ({{ $t('an example profile; search your own BattleTag') }})</span>
                  </div>
                </div>
                <span v-if="message.faq.length" class="font-bold">{{ $t('From the FAQ') }}</span>
                <div v-for="item in message.faq" :key="item.q" class="flex flex-col gap-1">
                  <span class="font-semibold">{{ item.q }}</span>
                  <div v-html="item.a"></div>
                  <a v-if="item.id" :href="'/FAQ#' + item.id" class="link text-xs">{{ $t('Open in the FAQ') }}</a>
                </div>
              </template>
              <span v-else>{{ $t("I couldn't find that in the FAQ.") }}</span>
            </div>
          </analytics-speech-bubble>
          <analytics-speech-bubble v-else-if="message.role === 'assistant'" :data-message="index" :logo="message.logo || undefined" :talking="talkingIndex === index" @done="talkingIndex = null">
            <span class="whitespace-pre-line" v-html="linkify(message.content)"></span>
          </analytics-speech-bubble>
          <div v-else-if="message.role === 'user'" :data-message="index" class="self-end max-w-[85%] rounded-xl px-3 py-2 bg-blue whitespace-pre-line">{{ message.content }}</div>
          <!-- Under the latest search result: the way on to the assistant -->
          <template v-if="message.role === 'results' && index === messages.length - 1 && !loading">
            <custom-button v-if="loggedIn" class="w-full text-center" color="blue" :text="message.faq.length || message.pages.length ? $t('Not what you needed? Ask the assistant') : $t('Ask the assistant')" :ignoreclick="true" @click="askAssistant(message)"></custom-button>
            <custom-button v-else class="w-full text-center" color="blue" href="/Authenticate/Battlenet" text="Log in with Battle.net to ask the assistant"></custom-button>
          </template>
        </template>
        <analytics-speech-bubble v-if="loading" :logo="persona?.logo" :talking="true">{{ $t(loading === 'assistant' ? $t('Thinking…') : $t('Looking…')) }}</analytics-speech-bubble>
        <p v-if="error" class="text-red">{{ $t(error) }}</p>
      </div>

      <form class="px-5 py-4 border-t border-white/10 flex flex-col gap-2" @submit.prevent="send">
        <div class="flex gap-2">
          <input v-model="question" type="text" maxlength="500" :placeholder="$t('Ask a question')" :aria-label="$t('Ask a question')" class="flex-1 min-w-0 bg-field text-white rounded px-3 py-2 text-sm" :disabled="!!loading" />
          <custom-button color="teal" text="Send" size="small" :ignoreclick="true" :disabled="!!loading || !question.trim()" @click="send"></custom-button>
        </div>
        <span v-if="loggedIn && remaining !== null" class="text-xs text-subtext">{{ $t(':remaining assistant :questions left today', { remaining: remaining, questions: remaining === 1 ? $t('question') : $t('questions') }) }}</span>
      </form>
    </div>

    <div class="flex items-center gap-3">
      <button
        :class="['w-11 h-11 text-lg md:w-14 md:h-14 md:text-2xl shrink-0 rounded-full bg-teal hover:bg-lteal text-white shadow-[0_0.25rem_1rem_rgba(0,0,0,0.5)] flex items-center justify-center transition-colors', { 'max-[1666px]:!w-7 max-[1666px]:!h-20 max-[1666px]:!text-sm max-[1666px]:rounded-l-none max-[1666px]:!rounded-r-lg': !open }]"
        :aria-label="$t(open ? $t('Close help') : $t('Open help'))"
        :aria-expanded="open"
        @click="toggle"
      >
        <basil-icon v-if="open" name="cross"></basil-icon><i v-else class="fas fa-question"></i>
      </button>
      <!-- A first visit's note, instead of opening the panel over the page -->
      <div v-if="teaser && !open" class="help-teaser flex items-center gap-2 rounded-xl pl-3 pr-1 py-1 text-sm">
        <button class="text-left" @click="toggle"><span class="font-bold">{{ $t('New:') }}</span> {{ $t('questions? Ask here') }}</button>
        <button class="w-6 h-6 flex items-center justify-center rounded hover:bg-white/10" :aria-label="$t('Dismiss')" :title="$t('Dismiss')" @click="teaser = false">
          <basil-icon name="cross"></basil-icon>
        </button>
      </div>
    </div>
  </div>
</template>

<script>
import { formatGameDate } from '../utils/formatGameDate';

// The conversation lasts for the browser tab, so moving between pages keeps it. The panel itself starts closed on every page, except the first visit.
const STORAGE_KEY = 'helpChat';
// Bump the number to show the intro to everyone again
const INTRO_KEY = 'helpChatIntro_1';

export default {
  name: 'HelpChat',
  props: {
    loggedIn: Boolean,
  },
  data() {
    return {
      open: false,
      // The larger panel, for easier reading
      expanded: false,
      // Diablo or Xal'atath, once someone asks for a manager or gets rude; kept until New chat
      persona: null,
      question: '',
      messages: [],
      remaining: null,
      // false, 'search' or 'assistant'
      loading: false,
      error: null,
      // The reply whose logo is mid-bounce
      talkingIndex: null,
      showIntro: false,
      teaser: false,
      // How far the footer has come up into the window, in px, so the button can sit just above it
      footerLift: 0,
    };
  },
  created() {
    try {
      // The first page they land on: a small note by the button, never the panel opening over the page
      if (!localStorage.getItem(INTRO_KEY)) {
        this.teaser = true;
        localStorage.setItem(INTRO_KEY, 'true');
      }
    } catch (e) {
      // Storage blocked: skip the intro rather than show it on every page
    }
    try {
      const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || 'null');
      if (saved) {
        this.messages = (saved.messages || []).filter(item => ['user', 'assistant', 'results'].includes(item.role));
        this.remaining = saved.remaining ?? null;
        this.expanded = !!saved.expanded;
        this.persona = saved.persona || null;
      }
    } catch (e) {
      // Storage blocked: start fresh
    }
  },
  mounted() {
    // The nav's Help > Help Assistant link
    window.addEventListener('open-help-chat', this.openFromNav);
    // Rise with the footer as it scrolls into view; pages also change height as their data loads
    this.footerBar = document.querySelector('[data-footer-bar]');
    window.addEventListener('scroll', this.queueFooterLift, { passive: true });
    window.addEventListener('resize', this.queueFooterLift);
    if (this.footerBar && window.ResizeObserver) {
      this.footerObserver = new ResizeObserver(this.queueFooterLift);
      this.footerObserver.observe(document.body);
    }
    this.updateFooterLift();
  },
  beforeUnmount() {
    window.removeEventListener('open-help-chat', this.openFromNav);
    window.removeEventListener('scroll', this.queueFooterLift);
    window.removeEventListener('resize', this.queueFooterLift);
    this.footerObserver?.disconnect();
    cancelAnimationFrame(this.footerFrame);
  },
  methods: {
    // Once per frame at most while scrolling
    queueFooterLift() {
      cancelAnimationFrame(this.footerFrame);
      this.footerFrame = requestAnimationFrame(this.updateFooterLift);
    },
    updateFooterLift() {
      if (!this.footerBar) {
        return;
      }
      const lift = Math.max(0, Math.round(window.innerHeight - this.footerBar.getBoundingClientRect().top));
      if (lift !== this.footerLift) {
        this.footerLift = lift;
      }
    },
    openFromNav() {
      if (!this.open) {
        this.toggle();
      }
    },
    toggle() {
      this.open = !this.open;
      // Opened from the first-visit note: the panel greets them with the intro
      if (this.open && this.teaser) {
        this.teaser = false;
        this.showIntro = true;
      }
      // Reopening on the same page shows the usual prompt
      if (!this.open) {
        this.showIntro = false;
      }
      this.save();
      if (this.open) {
        this.scrollToEnd();
      }
    },
    toggleExpanded() {
      this.expanded = !this.expanded;
      this.save();
    },
    // Start over; the chat otherwise lasts until the tab closes
    newChat() {
      this.messages = [];
      this.persona = null;
      this.error = null;
      this.question = '';
      this.talkingIndex = null;
      this.save();
    },
    // Every question searches the FAQ and site pages first, for free
    async send() {
      const question = this.question.trim();
      if (!question || this.loading) {
        return;
      }

      // Kept out of the assistant's history unless they ask it
      const message = { role: 'user', content: question, searchOnly: true };
      this.messages.push(message);
      this.question = '';

      const ok = await this.request('search', '/api/v1/help/search', { question }, data => {
        // The first rude or manager message switches the logo; its line opens this reply
        const line = data.persona && data.persona.name !== this.persona?.name ? data.persona.line : null;
        if (data.persona) {
          this.persona = data.persona;
        }
        this.messages.push({ role: 'results', faq: data.faq || [], pages: data.pages || [], examples: data.examples, logo: this.persona?.logo, line });
      });

      if (!ok) {
        // Not answered, so not kept in the conversation
        this.messages.splice(this.messages.indexOf(message), 1);
        this.question = question;
      }
    },
    // The results didn't help: send the same question to Claude
    async askAssistant(results) {
      const message = this.messages[this.messages.indexOf(results) - 1];
      message.searchOnly = false;

      const history = this.messages
        .filter(item => item.role === 'assistant' || (item.role === 'user' && !item.searchOnly))
        .map(item => ({ role: item.role, content: item.content }))
        .slice(-20);

      const ok = await this.request('assistant', '/api/v1/help/chat', {
        messages: history,
        faq_question: results.faq[0]?.q || results.pages[0]?.name || null,
      }, data => {
        this.messages.push({ role: 'assistant', content: data.answer, logo: this.persona?.logo });
        this.remaining = data.remaining;
      });

      if (!ok) {
        message.searchOnly = true;
      }
    },
    async request(kind, url, payload, onSuccess) {
      this.error = null;
      this.loading = kind;
      this.scrollToEnd();

      try {
        const response = await this.$axios.post(url, payload);
        onSuccess(response.data);
        // Every reply lands last, so that's the one the logo says
        this.talkingIndex = this.messages.length - 1;
        this.scrollToReply();
        return true;
      } catch (error) {
        this.error = error.response?.data?.error || 'Something went wrong. Try again.';
        if (error.response?.data?.remaining !== undefined) {
          this.remaining = error.response.data.remaining;
        }
        return false;
      } finally {
        this.loading = false;
        this.save();
        if (this.error) {
          this.scrollToEnd();
        }
      }
    },
    save() {
      try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ messages: this.messages, remaining: this.remaining, expanded: this.expanded, persona: this.persona }));
      } catch (e) {
        // Storage blocked: the chat just won't survive a page change
      }
    },
    // Long replies read from the top: put the question that asked for it at the top of the panel
    scrollToReply() {
      this.$nextTick(() => {
        const list = this.$refs.messageList;
        const last = this.messages.length - 1;
        // After "Ask the assistant" the message above is the search result, so start at the answer itself
        const from = this.messages[last - 1]?.role === 'user' ? last - 1 : last;
        const target = list?.querySelector(`[data-message="${from}"]`);
        if (target) {
          list.scrollTop = target.offsetTop - 16;
        }
      });
    },
    scrollToEnd() {
      this.$nextTick(() => {
        const list = this.$refs.messageList;
        if (list) {
          list.scrollTop = list.scrollHeight;
        }
      });
    },
    // Answers are plain text: escape them, then turn site paths and links into anchors
    linkify(text) {
      // Site data times come back as {asof:<UTC>}: shown in the reader's own time zone
      const localized = String(text).replace(/\{asof:([0-9T:\-.]+Z)\}/g, (match, utc) => {
        return formatGameDate(utc);
      });

      const escaped = localized
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

      // Paths can carry a query (?hero=Li%20Li) and names with apostrophes (Kel'Thuzad)
      const linked = escaped.replace(/(^|[\s(])((?:https:\/\/[^\s<)]+)|(?:\/[A-Za-z][A-Za-z0-9_\-\/#?=&%.']*))/g, (match, lead, url) => {
        const trimmed = url.replace(/[.,!?']+$/, '');
        const rest = url.slice(trimmed.length);
        const external = trimmed.startsWith('https://');
        let shown = trimmed;
        try {
          // Decoding can bring back < > " that were percent-encoded, so escape them again
          shown = decodeURIComponent(trimmed).replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        } catch (e) {
          // A stray % that isn't an escape: show the path as written
        }
        return `${lead}<a href="${trimmed}" class="link-text"${external ? ' target="_blank" rel="noopener"' : ''}>${shown}</a>${rest}`;
      });

      // Runs of "- " lines become a list, styled like the FAQ's
      return linked.replace(/(?:^|\n)((?:[ \t]*[-•][ \t]+[^\n]*(?:\n|$))+)/g, (match, block) => {
        const items = block.trim().split('\n').map(line => `<li>${line.replace(/^[ \t]*[-•][ \t]+/, '')}</li>`).join('');
        return `${match.startsWith('\n') ? '\n' : ''}<ul class="list-disc list-inside mt-1 space-y-1">${items}</ul>`;
      });
    },
  },
};
</script>

<style scoped>
/* The speech bubble's colours */
.help-teaser {
  background: #282b36;
  color: #fff;
  border: 2px solid #008b8b;
}
</style>
