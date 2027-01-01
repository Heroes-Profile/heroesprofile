<template>
  <!-- A free end of an arrow: a dot to drag in Customize, nothing to see otherwise. The arrow meets it at its centre -->
  <div :class="['w-3 h-3 rounded-full', canvas.editing ? 'bg-white border-2 border-teal cursor-move' : '']">
    <Handle id="p" type="source" position="top" :connectable="false" class="dashboard-point-handle"></Handle>
  </div>
</template>

<script>
import { Handle } from '@vue-flow/core';

export default {
  name: 'DashboardPointNode',
  components: { Handle },
  inheritAttrs: false,
  inject: ['dashboardCanvas'],
  computed: {
    canvas() {
      return this.dashboardCanvas;
    },
  },
};
</script>
