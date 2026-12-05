<template>
</template>

<script>
import { initNavMenuAim, keepOnScreen } from '../utils/navMenuAim';

export default {
  name: 'MobileNavHack',
  components: {
  },
  props: {
  },
  data(){
    return {
    }
  },
  created(){
    function isSmallScreen() {
  return window.innerWidth < 1024; // You can adjust the threshold as needed
}

      // Holds a flyout open on the way into it, and a menu for a moment after the pointer overshoots it
      initNavMenuAim();

      // mouseenter does not bubble, so it is caught on the way down
      document.addEventListener('mouseenter', function (event) {
        const target = event.target;
        if(!target.classList){
          return;
        }

        // A frame later, once the panel has been shown and can be measured
        if(target.classList.contains('nav-item')){
          requestAnimationFrame(() => keepOnScreen(target.querySelector('.nav-dropdown'), 'nav-dropdown-flip'));
        }else if(target.classList.contains('nav-flyout-wrapper')){
          requestAnimationFrame(() => keepOnScreen(target.querySelector('.nav-flyout'), 'nav-flyout-flip'));
        }
      }, true);

      // Phones and tablets: a tap on a plain flyout's name (Roles, Analytics, an esports league) opens its list
      // underneath, as nav-search-flyout's does, instead of following the link. Caught on the way down, so the
      // menu's own handlers (closing it on a link, toggling the dropdown) never see the tap
      document.addEventListener('click', function (event) {
        const link = event.target.closest && event.target.closest('a[data-nav-flyout-toggle]');
        if(!link || !isSmallScreen()){
          return;
        }
        event.preventDefault();
        event.stopPropagation();
        const expanded = link.parentElement.classList.toggle('nav-flyout-expanded');
        link.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      }, true);

      document.addEventListener('DOMContentLoaded', function () {
            // Get the button and the element to toggle
            var toggleButton = document.getElementById('mobile-toggle');
            var elementToToggle = document.getElementById('main-menu');
            var closeButton = document.getElementById('mobile-nav-close');
            const buttons = document.querySelectorAll('.close-secondary-nav');

// Get all elements with the class "mobile-secondary-nav-open"
const openButtons = document.querySelectorAll('.mobile-secondary-nav-open');
const mobileNavButtons = document.querySelectorAll('.nav-item');
const dropdowns = document.querySelectorAll('nav-dropdown');


// Add a click event listener to each button

openButtons.forEach(function(button) {
  button.addEventListener('click', function(event) {
    if(isSmallScreen()){
    // The avatar is also a link to the profile (desktop); on a phone the tap opens its menu instead
    event.preventDefault();
    // Get the data-battletag value from the clicked link
    var battletag = button.getAttribute('data-battletag');
    
    // Find the corresponding ".nav-dropdown" using the data-battletag value
    var navDropdown = document.querySelector(`.nav-dropdown[data-battletag="${battletag}"]`);

    
      navDropdown.style.display = 'block';
    }
  });
});


mobileNavButtons.forEach(function(button){
    button.addEventListener('click', function(){
        if(isSmallScreen()){
            dropdowns.forEach(function(secondaryNav) {
                  dropdowns.style.display = 'none'; // or any other method to hide it
              });

                
        // Find the ".dropdown" element within the clicked ".click-me" container
        var dropdown = event.currentTarget.querySelector('.nav-dropdown');
            if(dropdown){
        // Toggle the visibility of the found ".dropdown"
        if (dropdown.style.display === 'block') {
          dropdown.style.display = 'none';
        } else {
          dropdown.style.display = 'block';
        }
            }
      
        }
    })

});




  // Add a click event listener to each button
        buttons.forEach(function(button) {
          button.addEventListener('click', function() {
             const secondaryNavs = document.querySelectorAll('.nav-dropdown-secondary-nav');
        
              // Iterate through and close each "secondary-nav" element
              secondaryNavs.forEach(function(secondaryNav) {
                  secondaryNav.style.display = 'none'; // or any other method to hide it
              });
               });
          });

         // Add a click event listener to the button
            toggleButton.addEventListener('click', function () {
                // Toggle the display property of the element
                if (elementToToggle.style.display === 'none' || elementToToggle.style.display === '') {
                    elementToToggle.style.display = 'block';
                    closeButton.style.display = "flex";
                } else {
                    elementToToggle.style.display = 'none';
                }
            });
            closeButton.addEventListener('click', function () {

                    elementToToggle.style.display = 'none';
                    closeButton.style.display = 'none';

            });

            // Phones: following a link out of the menu closes it, so the next page isn't left under an open menu
            function closeMobileMenu() {
                elementToToggle.style.display = 'none';
                closeButton.style.display = 'none';
                document.querySelectorAll('.nav-dropdown').forEach(function(dropdown){
                    dropdown.style.display = '';
                });
            }
            elementToToggle.addEventListener('click', function (event) {
                const link = event.target.closest('a[href]');
                const href = link ? link.getAttribute('href') : '';
                // A link that opens its own menu on a phone (the avatar) isn't followed, so the menu stays open
                if(!isSmallScreen() || !link || link.target === '_blank' || !href || href === '#' || href.startsWith('javascript:') || link.classList.contains('mobile-secondary-nav-open')){
                    return;
                }
                closeMobileMenu();
            });
            // A page restored by the back or forward button comes back as it was left, menu open included
            window.addEventListener('pageshow', function (event) {
                if(event.persisted && isSmallScreen()){
                    closeMobileMenu();
                }
            });

            // The mobile menu's inline display would otherwise stick when the window is widened
            window.addEventListener('resize', function () {
                if(!isSmallScreen()){
                    elementToToggle.style.display = '';
                    closeButton.style.display = '';
                    document.querySelectorAll('.nav-dropdown').forEach(function(dropdown){
                        dropdown.style.display = '';
                    });
                    document.querySelectorAll('a[data-nav-flyout-toggle]').forEach(function(link){
                        link.parentElement.classList.remove('nav-flyout-expanded');
                        link.removeAttribute('aria-expanded');
                    });
                }
            });
        });
  },
  mounted() {
    const openButtons = document.querySelectorAll('.mobile-secondary-nav-open');
    this.centreWrappedNav();
  },
  computed: {
  },
  watch: {
  },
  methods: {
    // When the text links and buttons don't fit beside the logo they wrap onto two rows. Those rows then centre on
    // the page (app.css .nav-wrapped) rather than on the space right of the logo.
    centreWrappedNav() {
      const nav = document.getElementById('main-nav');
      const content = document.getElementById('nav-content');
      const links = document.getElementById('nav-links');
      const right = document.getElementById('right-nav-wrapper');
      const logo = nav && nav.querySelector('a');
      if (!nav || !content || !links || !right || !logo || !window.ResizeObserver) {
        return;
      }
      // Measured without the class, so a nav that fits again goes back to one row
      const check = () => {
        nav.classList.remove('nav-wrapped');
        if (window.innerWidth < 1024) {
          return;
        }
        if (right.getBoundingClientRect().top > links.getBoundingClientRect().top + 4) {
          // The links' box has no size of its own on one row (app.css), so the logo's width
          nav.style.setProperty('--nav-logo-w', logo.getBoundingClientRect().width + 'px');
          nav.classList.add('nav-wrapped');
        }
      };
      new ResizeObserver(check).observe(nav);
    },
  }
}
</script>