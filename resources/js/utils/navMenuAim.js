// Desktop nav menus open on CSS :hover, which gets two moves wrong:
// - heading diagonally from a row into its flyout crosses the rows below, which take over and close it. While the
//   pointer stays inside the triangle from where it left the row to the flyout's near corners, the flyout stays open
//   and the rows it crosses don't react (the "menu aim" / safe triangle most menus use).
// - overshooting the edge of a menu closes it at once. It stays open for a moment instead, flyout included, except
//   out past a side or the bottom with no open flyout there.
// Open state is kept as classes the whole time a menu or flyout is in use (nav-open on the menu's group,
// nav-flyout-held on the row whose flyout shows, nav-aiming on a menu while the pointer heads into a flyout), so it
// never depends on hover being lost and given back; a gap in between restarts the panels' fade-in. app.css shows them.

const AIM_MS = 400;
const LINGER_MS = 300;
const LARGE = 1024;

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

    document.addEventListener('mouseenter', onEnter, true);
    document.addEventListener('mouseleave', onLeave, true);
    window.navMenuAimStop = () => {
        releaseAim();
        document.removeEventListener('mouseenter', onEnter, true);
        document.removeEventListener('mouseleave', onLeave, true);
    };
}
