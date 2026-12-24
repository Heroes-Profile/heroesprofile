<template>
  <!-- A dashed border drawn over its parent (which needs `relative`), in the text colour. A CSS dashed border spaces its
       dashes without regard to the corners, so a gap can land on a curve; here each side is spaced to its own length so
       every corner gets one dash centred on it. Follows the parent's border radius and covers its border box. -->
  <svg ref="svg" class="absolute pointer-events-none overflow-visible" :style="{ inset: -parentBorder + 'px', width: `calc(100% + ${parentBorder * 2}px)`, height: `calc(100% + ${parentBorder * 2}px)` }" aria-hidden="true" focusable="false">
    <path
      v-for="(side, index) in sides"
      :key="index"
      :d="side.d"
      fill="none"
      stroke="currentColor"
      :stroke-width="width"
      :stroke-dasharray="side.dasharray"
      :stroke-dashoffset="side.dashoffset"
    />
  </svg>
</template>

<script>
export default {
  name: 'DashedOutline',
  props: {
    width: { type: Number, default: 1.5 },
    dash: { type: Number, default: 4 },
    gap: { type: Number, default: 3 },
  },
  data() {
    return {
      w: 0,
      h: 0,
      radius: 0,
      parentBorder: 0,
    };
  },
  mounted() {
    this.observer = new ResizeObserver(this.measure);
    this.observer.observe(this.$el.parentElement);
    this.measure();
  },
  beforeUnmount() {
    this.observer?.disconnect();
  },
  computed: {
    // Four paths, each from the middle of one corner to the middle of the next, starting and ending on half a dash
    sides() {
      if (!this.w || !this.h) {
        return [];
      }
      const i = this.width / 2;
      const left = i, top = i, right = this.w - i, bottom = this.h - i;
      const r = Math.max(0, Math.min(this.radius - i, (right - left) / 2, (bottom - top) / 2));
      // Where the middle of each corner's curve sits, inset from the corner's two edges
      const m = r - r * Math.SQRT1_2;
      const arc = (x, y) => `A ${r} ${r} 0 0 1 ${x} ${y}`;
      const corner = Math.PI * r / 4;
      const side = (length, d) => {
        const total = length + corner * 2;
        const count = Math.max(1, Math.round(total / (this.dash + this.gap)));
        const unit = total / count;
        const dash = unit * this.dash / (this.dash + this.gap);
        return { d, dasharray: `${dash} ${unit - dash}`, dashoffset: dash / 2 };
      };
      const across = right - left - r * 2;
      const down = bottom - top - r * 2;
      return [
        side(across, `M ${left + m} ${top + m} ${arc(left + r, top)} L ${right - r} ${top} ${arc(right - m, top + m)}`),
        side(down, `M ${right - m} ${top + m} ${arc(right, top + r)} L ${right} ${bottom - r} ${arc(right - m, bottom - m)}`),
        side(across, `M ${right - m} ${bottom - m} ${arc(right - r, bottom)} L ${left + r} ${bottom} ${arc(left + m, bottom - m)}`),
        side(down, `M ${left + m} ${bottom - m} ${arc(left, bottom - r)} L ${left} ${top + r} ${arc(left + m, top + m)}`),
      ];
    },
  },
  methods: {
    measure() {
      const parent = this.$el.parentElement;
      const style = getComputedStyle(parent);
      this.w = parent.offsetWidth;
      this.h = parent.offsetHeight;
      this.radius = parseFloat(style.borderTopLeftRadius) || 0;
      this.parentBorder = parseFloat(style.borderTopWidth) || 0;
    },
  },
};
</script>
