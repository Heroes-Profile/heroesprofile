<template>
  <!-- "Heroes [logo] Profile". Sized by the font size it's given.
       Equal-width words put the hexagon on the centre line; PROFILE is the wider word -->
  <span class="flex items-center justify-center font-logo normal-case">
    <span class="flex-1 basis-0 text-right whitespace-nowrap">Heroes</span>
    <img class="w-[1.667em] mx-[0.333em] shrink-0" src="/images/logo/heroesprofilelogo.png" alt=""/>
    <span class="flex-1 basis-0 text-left whitespace-nowrap">Profile</span>
  </span>
</template>

<script>
export default {
  name: 'SiteTitle',
};
</script>
