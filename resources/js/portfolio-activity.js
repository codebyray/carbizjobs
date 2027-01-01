// Profile pages and recruiting records can be replaced by Livewire navigation.
let dispose;
function observeProjects() {
    dispose?.();
    const projects = document.querySelectorAll('[data-portfolio-activity]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!csrf || !projects.length || !('IntersectionObserver' in window)) return;

    const timers = new Map();
    const viewed = new Set();
    const enlarged = new Set();
    const listeners = new AbortController();

    function stop(project) {
        clearTimeout(timers.get(project));
        timers.delete(project);
    }

    function record(project, photo = false) {
        stop(project);
        if (!project.isConnected || document.hidden || (photo ? enlarged : viewed).has(project)) return;
        viewed.add(project);
        if (photo) enlarged.add(project);
        observer.unobserve(project);
        fetch(project.dataset.portfolioActivity, {
            method: 'POST',
            keepalive: true,
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify({photo}),
        }).catch(() => {}); // A failed metric must never interrupt viewing a project.
    }

    // Tall galleries can exceed the viewport. Require half the project or
    // half the viewport, whichever is smaller, for one continuous second.
    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            const project = entry.target;
            const required = Math.min(entry.boundingClientRect.height, window.innerHeight) / 2;
            if (document.hidden || !entry.isIntersecting || !required || entry.intersectionRect.height < required) {
                stop(project);
            } else if (!timers.has(project)) {
                timers.set(project, setTimeout(() => record(project), 1000));
            }
        }
    }, {threshold: Array.from({length: 51}, (_, i) => i / 50)});

    function refresh() {
        observer.disconnect();
        projects.forEach(project => {
            stop(project);
            if (!document.hidden && !viewed.has(project)) observer.observe(project);
        });
    }
    for (const project of projects) {
        project.addEventListener('click', event => {
            if (event.target.closest('.portfolio-photos a') && project.querySelector('dialog[open]')) {
                record(project, true);
            }
        }, {signal: listeners.signal});
    }
    document.addEventListener('visibilitychange', refresh, {signal: listeners.signal});
    dispose = () => {
        listeners.abort();
        observer.disconnect();
        projects.forEach(stop);
    };
    refresh();
}

observeProjects();
document.addEventListener('livewire:navigated', observeProjects);
document.addEventListener('livewire:navigating', () => dispose?.());
