<template>
  <div>
    <round-image 
      :rectangle="rectangle" 
      :size="size" 
      :image="getHeroImage()" 
      :title="$heroName(hero)" 
      :excludehover="excludehover" 
      :hpowner="hpowner"
      :award="award"
      :awardicon="getAwardIcon()"
      :party="party"
      :ispatreon="ispatreon"
      :voideye="voideye"
      :mobileClick="mobileClick"
      :hidemobiletext="!hasSlotContent"
      :popupsize="popupsize || 'fit'"
      :popup-hoverable="popupHoverable"
      :hidedelay="popupHoverable ? undefined : 0"
      :href="href"
      :link-text="linkText"
      :action-text="actionText"
      @action="$emit('action')"
    >
      <slot>
        <div v-if="!hasSlotContent">
          <h2 class="max-sm:text-xs">{{ $heroName(hero) }}</h2>
        </div>
      </slot>
    </round-image>
    
  </div>
</template>

<script>
export default {
  name: 'HeroImageWrapper',
  components: {
  },
  emits: ['action'],
  props: {
    hero: Object,
    size: String,
    excludehover: Boolean,
    rectangle: Boolean,
    heroImage: String,
    award: Object,
    winner: Boolean,
    hpowner: Boolean,
    party: String,
    ispatreon: Boolean,
    voideye: Boolean,
    popupsize: String,
    mobileClick: Boolean,
    href: String,
    linkText: String,
    actionText: String,
    // false: the popup closes as soon as the pointer leaves the portrait, like the talent icons'
    popupHoverable: { type: Boolean, default: false },
  },
  data(){
    return {
    }
  },
  created(){
  },
  mounted() {   
  },
  computed: {
    hasSlotContent() {
      return !!this.$slots.default;
    },
  },
  watch: {
  },
  methods: {
    getHeroImage(){
      if(this.rectangle){
        // Same art as heroes_rectangle, with the oversized files (up to 1 MB) re-encoded; a new hero goes in both folders
        return `/images/heroes_rectangle_optimized/${this.hero.short_name}.jpg`;
      }
      else{
      return `/images/heroes/${this.hero.short_name}.png`;
      }
    },
    getAwardIcon(){
      if(!this.award){
        return null;
      }
      let color = "blue";
      if(!this.winner){
        color = "red";
      }
      return `/images/awards/${this.award.icon}_${color}.png`;
    },
   
  }
}
</script>