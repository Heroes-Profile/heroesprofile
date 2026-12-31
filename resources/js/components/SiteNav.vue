<template>
  <!-- A copy of the page's own nav (nav.blade.php), so it always has the same links; its menus open on hover -->
  <div ref="nav" class="site-nav main-navigation-wrapper bg-surface text-white text-sm"></div>
</template>

<script>
export default {
  name: 'SiteNav',
  mounted() {
    this.$nextTick(() => {
      const nav = document.querySelector('#main-nav > div')?.cloneNode(true);
      if (!nav) {
        return;
      }
      // Its flyouts' search boxes, which a copy can't run
      nav.querySelectorAll('.nav-flyout input').forEach(input => input.parentElement.remove());
      // Phones' parts, and the nav's own ids: only the real one keeps those (as data-nav, for the layout below)
      nav.querySelectorAll('#nav-search, .close-secondary-nav, .mobile-secondary-nav-name').forEach(part => part.remove());
      nav.querySelectorAll('[id]').forEach(part => {
        part.dataset.nav = part.id;
        part.removeAttribute('id');
      });
      this.$refs.nav.replaceChildren(nav);
    });
  },
};
</script>

<style>
/* The real nav's one-row layout, which app.css gives it by its ids */
.site-nav > div {
  padding-top: 0.75rem;
  padding-bottom: 0.75rem;
}
.site-nav [data-nav="nav-left"],
.site-nav [data-nav="nav-content"] {
  display: contents;
}
.site-nav [data-nav="nav-logo-wrap"] {
  display: flex;
  flex: none;
  align-self: center;
}
.site-nav [data-nav="nav-links"] {
  flex: none;
  margin-left: 0;
}
.site-nav [data-nav="right-nav-wrapper"] {
  flex: 1 1 0;
  justify-content: flex-end;
}
</style>
