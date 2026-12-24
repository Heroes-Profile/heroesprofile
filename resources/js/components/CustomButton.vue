<template>
    <a 
    :class="[
      staticClasses, 
      disabled ? 'bg-lighten text-lighten' : colorClass, 
      { 
        block: size === 'big', 
        'py-4': size === 'big', 
        'text-lg': size === 'big', 
        'py-1' : size === 'small',
        'text-sm' : size === 'small',
        'cursor-default': loading,
      }
      ]"
      :href="disabled ? '#' : href" 
      :alt="alt"
      role="button"
      :tabindex="href ? null : (disabled ? -1 : 0)"
      :aria-disabled="disabled || null"
      @click.prevent="handleClick"
      @keydown.enter="handleKey"
      @keydown.space="handleKey"
      >
     <!-- btn-label: the text centred on its capitals (app.css) -->
     <span v-if="!showsLoading" class="btn-label"><slot>{{ $t(text) }}</slot></span>
      <!-- The label and the loading text share one spot, the unseen one still taking its room, so the button is the
           same size in both. The word stays put; the dots fill in one at a time and start over -->
      <span v-else class="grid">
        <span :class="['btn-label [grid-area:1/1]', { invisible: loading }]"><slot>{{ $t(text) }}</slot></span>
        <span :class="['btn-label [grid-area:1/1]', { invisible: !loading }]">{{ $t(loadingLabel) }}<span v-for="index in maxDots" :key="index" :class="loading && index <= dots ? 'loading-dot' : 'invisible'">.</span></span>
      </span>
    </a>
</template>

<script>
  const MAX_DOTS = 10;

  export default {

    name: 'CustomButton',
    components: {
    },
    props: {
      href: String,
      text: String,
      alt: String,
      size: String,
      color: {
        type: String,
      default: 'blue'
      },
      disabled: Boolean,
      targetblank: Boolean,
      ignoreclick: Boolean,
      loading: Boolean,
      // The word shown while loading, before the dots
      loadingLabel: { type: String, default: 'Loading' },
    },
    data(){
      return {
        staticClasses: 'btn',
        dots: 0,
        maxDots: MAX_DOTS,
        dotTimer: null,
      }
    },
    watch: {
      loading: {
        immediate: true,
        handler(loading) {
          this.stopDots();
          if (loading) {
            this.dotTimer = setInterval(() => {
              this.dots = this.dots >= MAX_DOTS ? 0 : this.dots + 1;
            }, 500);
          }
        },
      },
    },
    beforeUnmount() {
      this.stopDots();
    },
    created(){
    },
    mounted() {
    },
    computed: {
      colorClass() {
        const colorToClassMap = {
          blue: 'bg-blue hover:bg-lblue',
          red: 'bg-red hover:bg-lred',
          teal: 'bg-teal hover:bg-lteal',
          yellow: 'bg-yellow hover:bg-lyellow',
          lblue: 'bg-lblue'
        }
        const defaultClass = 'bg-blue hover:bg-lblue';
        return colorToClassMap[this.color] || defaultClass;
      },
      // Only buttons given :loading keep room for it
      showsLoading() {
        return this.$.vnode.props?.loading !== undefined;
      },
    },
    methods: {
      stopDots() {
        clearInterval(this.dotTimer);
        this.dots = 0;
      },
      // A link already clicks on Enter; Space, and Enter without an href, click it here
      handleKey(event) {
        if (event.key === 'Enter' && this.href && !this.disabled) return;
        event.preventDefault();
        if (!this.disabled) this.$el.click();
      },
      handleClick() {
        if (this.ignoreclick || this.disabled || this.loading) return;

        if (this.targetblank) {
          window.open(this.href, '_blank');
        } else {
          window.location.href = this.href;
        }
      }

  }
}
</script>

<style>
.loading-dot {
  display: inline-block;
  opacity: 0;
  transform: translateY(-1em);
  animation: appear 0.5s forwards;
}

@keyframes appear {
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
</style>