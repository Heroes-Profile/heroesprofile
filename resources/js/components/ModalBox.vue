<template>
  <!-- A full-screen popup: header and footer stay on screen, only the body scrolls -->
  <!-- Focus moves into the popup and Tab stays inside it; Escape closes it like a click on the backdrop -->
  <div class="modal-mask" @keydown.esc.stop="$emit('close')" @keydown.tab="keepFocusInside">
    <div class="modal-wrapper" @click.self="$emit('close')">
      <div ref="container" :class="['modal-container w-[90%] outline-none', containerClass, width, { 'modal-scroll-page': scrollPage }]" :style="widthFloor" role="dialog" aria-modal="true" :aria-labelledby="title ? titleId : null" tabindex="-1">
        <div v-if="title || $slots.header" class="modal-header">
          <h3 v-if="title" :id="titleId" class="text-3xl max-md:text-2xl font-bold text-center mb-6">{{ $t(title) }}</h3>
          <slot name="header"></slot>
        </div>

        <div :class="['modal-body', { 'my-5': title || $slots.header || $slots.footer }]">
          <slot></slot>
        </div>

        <div v-if="$slots.footer" class="modal-footer flex flex-col gap-6">
          <slot name="footer"></slot>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'ModalBox',
  props: {
    title: String,
    width: { type: String, default: 'max-w-[59rem]' },
    // The whole popup scrolls rather than its body, so a dropdown opened near the bottom isn't cut off
    scrollPage: { type: Boolean, default: false },
    // A popup that draws its own card passes '' here
    containerClass: { type: String, default: 'bg-surface-4 rounded-2xl p-10 max-md:p-4' },
  },
  // A click on the dark backdrop
  emits: ['close'],
  computed: {
    titleId() {
      return `modal-title-${this.$.uid}`;
    },
    // A max-w-[Xrem] width never narrower than X × 16px, as the text has px floors: on laptops (root 12.5px) the
    // popup keeps its design width instead of shrinking while its text doesn't, so it needs less scrolling.
    // Still 90% of the screen at most (w-[90%])
    widthFloor() {
      const rem = /max-w-\[([\d.]+)rem\]/.exec(this.width || '');
      return rem ? { maxWidth: `max(${rem[1]}rem, ${parseFloat(rem[1]) * 16}px)` } : null;
    },
  },
  mounted() {
    document.body.style.overflow = 'hidden';
    // Back to whatever opened it once it closes
    this.opener = document.activeElement;
    this.$refs.container.focus({ preventScroll: true });
  },
  beforeUnmount() {
    document.body.style.overflow = '';
    if (this.opener?.isConnected) this.opener.focus({ preventScroll: true });
  },
  methods: {
    // Tab past the last control goes back to the first, and Shift+Tab before the first to the last
    keepFocusInside(event) {
      const controls = [...this.$refs.container.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])')]
        .filter(control => control.offsetParent !== null);
      if (!controls.length) {
        event.preventDefault();
        return;
      }
      const first = controls[0];
      const last = controls[controls.length - 1];
      const active = document.activeElement;
      if (event.shiftKey && (active === first || active === this.$refs.container)) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
      }
    },
  },
};
</script>

<style scoped>
.modal-mask {
  position: fixed;
  z-index: 9998;
  top: 0;
  left: 0;
  width: 100%;
  height: 100vh;
  /* Phones: the visible height, not the height behind the address bar */
  height: 100dvh;
  background-color: rgba(0, 0, 0, 0.9);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow-y: auto;
}

.modal-wrapper {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1.25rem;
  min-height: 100%;
}

.modal-container {
  margin: 0 auto;
  max-height: calc(100vh - 2.5rem);
  max-height: calc(100dvh - 2.5rem);
  display: flex;
  flex-direction: column;
  box-shadow: 0 2px 0.5rem rgba(0, 0, 0, 0.33);
}

.modal-body {
  overflow-y: auto;
  flex: 1 1 auto;
  min-height: 0;
}

.modal-scroll-page {
  max-height: none;
}

.modal-scroll-page > .modal-body {
  overflow: visible;
}
</style>
