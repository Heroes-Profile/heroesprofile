// Desktop nav menus open on CSS :hover, which gets two moves wrong:
// - heading diagonally from a row into its flyout crosses the rows below, which take over and close it. While the
//   pointer stays inside the triangle from where it left the row to the flyout's near corners, the flyout stays open
//   and the rows it crosses don't react (the "menu aim" / safe triangle most menus use). It also has to be moving
//   sideways toward the flyout: straight down to the next row is inside a tall flyout's triangle too.
// - overshooting the edge of a menu closes it at once. It stays open for a moment instead, flyout included, except
//   out past a side or the bottom with no open flyout there.
// Open state is kept as classes the whole time a menu or flyout is in use (nav-open on the menu's group,
// nav-flyout-held on the row whose flyout shows, nav-aiming on a menu while the pointer heads into a flyout), so it
// never depends on hover being lost and given back; a gap in between restarts the panels' fade-in. app.css shows them.

const AIM_MS = 400;
const LINGER_MS = 300;
// Pixels moved before the direction is judged, and how steep a move can be and still head for the flyout (down per across)
const AIM_STEP = 4;
const AIM_STEEPEST = 2;
const LARGE = 1024;

// Dropdowns open to the right, and their flyouts to the right of that. Near the edge of the window either can run off
// screen, so that one opens leftwards
export function keepOnScreen(panel, flipClass) {
    if (!panel || window.innerWidth < LARGE) return;
    panel.classList.remove(flipClass);
    const rect = panel.getBoundingClientRect();
    if (rect.width > 0 && rect.right > document.documentElement.clientWidth) {
        panel.classList.add(flipClass);
    }
}

export function initNavMenuAim() {
    // Started again (hot reload in development), the earlier copy stops, or both fight over the menus
    window.navMenuAimStop?.();

    const flyoutRects = new WeakMap();
    const closeTimers = new Map();
    let aim = null;
    let pointer = [0, 0];

    const desktop = () => window.innerWidth >= LARGE;
    const flyoutOf = wrapper => wrapper.querySelector(':scope > .nav-flyout');
    const hasDropdown = el => !!el.querySelector?.(':scope > .nav-dropdown');
    const panelOf = el => el.closest('.nav-dropdown-inner-wrapper');

    // A flyout can only be measured while it shows, so it's measured a frame after it opens
    function measure(wrapper) {
        requestAnimationFrame(() => {
            const flyout = flyoutOf(wrapper);
            const rect = flyout?.getBoundingClientRect();
            if (rect && rect.width > 0) {
                flyoutRects.set(wrapper, { rect, toLeft: flyout.classList.contains('nav-flyout-flip') });
            }
        });
    }

    function inTriangle([x, y], [a, b, c]) {
        const side = (p, q, r) => (p[0] - r[0]) * (q[1] - r[1]) - (q[0] - r[0]) * (p[1] - r[1]);
        const d1 = side([x, y], a, b);
        const d2 = side([x, y], b, c);
        const d3 = side([x, y], c, a);
        return !((d1 < 0 || d2 < 0 || d3 < 0) && (d1 > 0 || d2 > 0 || d3 > 0));
    }

    // The row the pointer is on takes over its menu: its flyout opens and any other flyout of that menu closes
    function enterRow(row) {
        // A flyout row's link stands for its row
        if (row.parentElement?.classList.contains('nav-flyout-wrapper')) row = row.parentElement;
        const panel = panelOf(row);
        if (!panel) return;
        panel.querySelectorAll('.nav-flyout-wrapper.nav-flyout-held').forEach(held => {
            if (held !== row && !held.contains(row) && panelOf(held) === panel) {
                held.classList.remove('nav-flyout-held');
            }
        });
        if (row.classList.contains('nav-flyout-wrapper') && !row.classList.contains('nav-flyout-held')) {
            row.classList.add('nav-flyout-held');
            measure(row);
        }
    }

    const rowAt = ([x, y]) => document.elementFromPoint(x, y)?.closest('.nav-flyout-wrapper, .nav-dropdown-inner-wrapper a');

    function releaseAim() {
        if (!aim) return;
        clearTimeout(aim.timer);
        aim.menu?.classList.remove('nav-aiming');
        document.removeEventListener('mousemove', onAimMove, true);
        aim = null;
        // Whatever row it ended up on takes over now (its mouseenter was ignored on the way)
        const row = rowAt(pointer);
        if (row) enterRow(row);
    }

    // Into the flyout or back onto its row, ordinary hover takes over; outside the triangle, so do the other rows
    function onAimMove(event) {
        pointer = [event.clientX, event.clientY];
        if (aim.wrapper.contains(event.target) || !inTriangle(pointer, aim.triangle)) {
            releaseAim();
            return;
        }
        const across = aim.toLeft ? aim.last[0] - pointer[0] : pointer[0] - aim.last[0];
        const down = Math.abs(pointer[1] - aim.last[1]);
        if (Math.hypot(across, down) >= AIM_STEP) {
            if (across * AIM_STEEPEST < down) {
                releaseAim();
                return;
            }
            aim.last = pointer;
        }
        // Still moving, so still heading there; only a pause lets the row under the pointer take over
        clearTimeout(aim.timer);
        aim.timer = setTimeout(releaseAim, AIM_MS);
    }

    function startAim(wrapper, event) {
        const measured = flyoutRects.get(wrapper);
        if (!measured || !wrapper.classList.contains('nav-flyout-held')) return;
        const { rect, toLeft } = measured;
        const edge = toLeft ? rect.right : rect.left;

        // Only when it left on the row's side, heading for the flyout
        if (toLeft ? event.clientX <= edge : event.clientX >= edge) return;

        releaseAim();
        pointer = [event.clientX, event.clientY];
        const menu = wrapper.closest('.nav-dropdown');
        menu?.classList.add('nav-aiming');
        aim = {
            wrapper,
            menu,
            toLeft,
            last: pointer,
            triangle: [[event.clientX + (toLeft ? 2 : -2), event.clientY], [edge, rect.top], [edge, rect.bottom]],
            timer: setTimeout(releaseAim, AIM_MS),
        };
        document.addEventListener('mousemove', onAimMove, true);
    }

    function closeGroup(group) {
        clearTimeout(closeTimers.get(group));
        closeTimers.delete(group);
        if (aim && group.contains(aim.wrapper)) releaseAim();
        group.classList.remove('nav-open');
        group.querySelector('.nav-menu-trigger')?.setAttribute('aria-expanded', 'false');
        group.querySelectorAll('.nav-flyout-held').forEach(held => held.classList.remove('nav-flyout-held'));
    }

    // mouseenter and mouseleave don't bubble, so they're caught on the way down
    const onEnter = (event) => {
        const target = event.target;
        if (!target.classList || !desktop()) return;

        // Onto another top-level item, with a menu or a plain link (Leaderboards), any other open menu closes now;
        // back into its own, it stays
        if (hasDropdown(target) || target.classList.contains('nav-item')) {
            document.querySelectorAll('.group.nav-open').forEach(group => {
                if (group !== target && !group.contains(target)) closeGroup(group);
            });
        }

        if (hasDropdown(target)) {
            clearTimeout(closeTimers.get(target));
            closeTimers.delete(target);
            target.classList.add('nav-open');
            target.querySelector('.nav-menu-trigger')?.setAttribute('aria-expanded', 'true');
            return;
        }

        // On the way into a flyout, the rows crossed don't take over
        if (aim && !aim.wrapper.contains(target)) return;

        if (target.matches('.nav-flyout-wrapper, .nav-dropdown-inner-wrapper a')) {
            enterRow(target);
        }
    };

    const onLeave = (event) => {
        const target = event.target;
        if (!target.classList || !desktop()) return;

        if (target.classList.contains('nav-flyout-wrapper')) {
            startAim(target, event);
        } else if (hasDropdown(target) && target.classList.contains('nav-open')) {
            // Out past a side or the bottom where no open flyout is, nothing is being headed for, so it closes now.
            // Only toward an open flyout (its side, or below the menu while the flyout reaches further down) does it
            // wait. Back up over the nav bar it waits too, on the way to the next menu
            const menu = target.querySelector(':scope > .nav-dropdown').getBoundingClientRect();
            const held = target.querySelector('.nav-flyout-held > .nav-flyout');
            const flyout = held?.getBoundingClientRect();
            const pastLeft = event.clientX <= menu.left;
            const pastRight = event.clientX >= menu.right;
            const pastBottom = event.clientY >= menu.bottom;
            const towardFlyout = held && (held.classList.contains('nav-flyout-flip') ? pastLeft : pastRight || (pastBottom && flyout.bottom > event.clientY));
            if ((pastLeft || pastRight || pastBottom) && !towardFlyout) {
                closeGroup(target);
                return;
            }
            clearTimeout(closeTimers.get(target));
            closeTimers.set(target, setTimeout(() => closeGroup(target), LINGER_MS));
        }
    };

    // Keyboard: Enter, Space or Down on a menu's trigger opens it and moves into it; Right on a row with a flyout opens
    // that and moves to its search; Left or Escape steps back out. Phones and tablets open menus on a tap
    // (MobileNavHack), so there Enter and Space tap the trigger
    const visibleControls = el => [...(el?.querySelectorAll('a[href], input, button') ?? [])].filter(node => node.offsetParent !== null);

    function openGroup(group) {
        document.querySelectorAll('.group.nav-open').forEach(other => {
            if (other !== group) closeGroup(other);
        });
        clearTimeout(closeTimers.get(group));
        closeTimers.delete(group);
        group.classList.add('nav-open');
        group.querySelector('.nav-menu-trigger')?.setAttribute('aria-expanded', 'true');
        keepOnScreen(group.querySelector(':scope > .nav-dropdown'), 'nav-dropdown-flip');
    }

    const onKey = (event) => {
        const target = event.target;
        const isTrigger = target.classList?.contains('nav-menu-trigger');

        if (!desktop()) {
            if (isTrigger && (event.key === 'Enter' || event.key === ' ')) {
                event.preventDefault();
                target.click();
            }
            return;
        }

        if (isTrigger && ['Enter', ' ', 'ArrowDown'].includes(event.key)) {
            const group = target.closest('.group');
            if (!group || !hasDropdown(group)) return;
            event.preventDefault();
            openGroup(group);
            visibleControls(group.querySelector(':scope > .nav-dropdown'))[0]?.focus();
            return;
        }

        const group = target.closest?.('.group.nav-open');
        if (!group) return;
        const wrapper = target.closest('.nav-flyout-wrapper');
        const onRow = wrapper && target === wrapper.querySelector(':scope > a');
        const inFlyout = wrapper && !onRow && wrapper.classList.contains('nav-flyout-held');

        if (event.key === 'ArrowRight' && onRow) {
            event.preventDefault();
            enterRow(wrapper);
            keepOnScreen(flyoutOf(wrapper), 'nav-flyout-flip');
            visibleControls(flyoutOf(wrapper))[0]?.focus();
        } else if (inFlyout && (event.key === 'Escape' || (event.key === 'ArrowLeft' && target.tagName !== 'INPUT'))) {
            event.preventDefault();
            wrapper.classList.remove('nav-flyout-held');
            wrapper.querySelector(':scope > a')?.focus();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            closeGroup(group);
            group.querySelector('.nav-menu-trigger')?.focus();
        }
    };

    // Focus moving out of an open menu (Tab past its last link) closes it; out of a flyout onto its menu's rows,
    // closes the flyout
    const onFocusIn = (event) => {
        if (!desktop()) return;
        document.querySelectorAll('.group.nav-open').forEach(group => {
            if (!group.contains(event.target)) closeGroup(group);
        });
        document.querySelectorAll('.nav-flyout-held').forEach(held => {
            if (!held.contains(event.target) && held.closest('.group')?.contains(event.target)) {
                held.classList.remove('nav-flyout-held');
            }
        });
    };

    document.addEventListener('mouseenter', onEnter, true);
    document.addEventListener('mouseleave', onLeave, true);
    document.addEventListener('keydown', onKey);
    document.addEventListener('focusin', onFocusIn);
    window.navMenuAimStop = () => {
        releaseAim();
        document.removeEventListener('mouseenter', onEnter, true);
        document.removeEventListener('mouseleave', onLeave, true);
        document.removeEventListener('keydown', onKey);
        document.removeEventListener('focusin', onFocusIn);
    };
}
