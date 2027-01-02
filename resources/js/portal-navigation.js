// Store navigation state per account and browser tab, independently of document scrolling.
function saveSidebar() {
    const sidebar = document.querySelector('[data-sidebar-user]');
    if (!sidebar) return;

    const sections = Array.from(sidebar.querySelectorAll('.portal-nav-section[open]'),
        section => section.querySelector('a')?.pathname);
    try {
        sessionStorage.setItem('portal.sidebar.' + sidebar.dataset.sidebarUser,
            JSON.stringify({ top: sidebar.scrollTop, sections }));
    } catch {
        // Storage can be disabled in private browsing.
    }
}

function restoreNavigation() {
    const sidebar = document.querySelector('[data-sidebar-user]');
    if (!sidebar) return;

    let saved;
    try {
        saved = JSON.parse(sessionStorage.getItem('portal.sidebar.' + sidebar.dataset.sidebarUser));
    } catch {
        // Fall back to the sections opened by the server.
    }

    if (Array.isArray(saved?.sections)) {
        for (const section of sidebar.querySelectorAll('.portal-nav-section')) {
            if (saved.sections.includes(section.querySelector('a')?.pathname)) section.open = true;
        }
        sidebar.scrollTop = saved.top;
    }

    // Keep the selected destination visible without scrolling the page behind it.
    const active = sidebar.querySelector('[data-current]');
    if (active) {
        const bounds = sidebar.getBoundingClientRect();
        const item = active.getBoundingClientRect();
        if (item.top < bounds.top) sidebar.scrollTop += item.top - bounds.top - 12;
        else if (item.bottom > bounds.bottom) sidebar.scrollTop += item.bottom - bounds.bottom + 12;
    }

    for (const tab of document.querySelectorAll('.em-tabs:not(.report-tabs) a[aria-current]')) {
        const bar = tab.parentElement;
        if (bar.scrollWidth <= bar.clientWidth) continue;
        const item = tab.getBoundingClientRect();
        bar.scrollLeft += item.left - bar.getBoundingClientRect().left - (bar.clientWidth - item.width) / 2;
    }
}

document.addEventListener('alpine:init', () => {
    Alpine.data('sectionTabs', () => ({
        init() {
            this.$nextTick(() => this.trackSection());
        },
        trackSection() {
            const bar = this.$root;
            const style = getComputedStyle(bar);
            const stuck = style.position === 'sticky' && Math.abs(bar.getBoundingClientRect().top - parseFloat(style.top)) < 1;
            const links = Array.from(bar.querySelectorAll('a'));
            const sections = links.map(link => document.querySelector(link.hash));
            const offset = parseFloat(getComputedStyle(sections[0]).scrollMarginTop) + 2;
            let current = sections.findLastIndex(section => section.getBoundingClientRect().top <= offset);
            // Several short final sections may fit above the bottom of the viewport.
            if (window.scrollY > 0 && window.scrollY + innerHeight >= document.documentElement.scrollHeight - 2) {
                const target = links.findIndex(link => link.hash === location.hash);
                current = target >= 0 && sections[target].getBoundingClientRect().top >= offset - 4
                    ? target : links.length - 1;
            }
            bar.toggleAttribute('data-stuck', stuck);
            const selected = links[Math.max(0, current)];
            if (!selected.hasAttribute('aria-current')) {
                bar.querySelector('[aria-current]')?.removeAttribute('aria-current');
                selected.setAttribute('aria-current', 'location');
            }
        },
    }));
});

window.addEventListener('pagehide', saveSidebar);
document.addEventListener('livewire:navigating', saveSidebar);
document.addEventListener('livewire:navigated', restoreNavigation);
restoreNavigation();
