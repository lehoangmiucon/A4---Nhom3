(() => {
    const form = document.querySelector('.kb-filters');
    const nav = document.querySelector('.kb-page .role-nav');
    const active = nav?.querySelector('.current');
    if (active && nav.scrollWidth > nav.clientWidth) {
        nav.scrollLeft = active.offsetLeft - nav.offsetLeft - (nav.clientWidth - active.offsetWidth) / 2;
    }
    if (window.matchMedia('(max-width: 650px)').matches && document.querySelector('.kb-grid') &&
        ['guide', 'attempt', 'equipment_id', 'q'].some(key => new URLSearchParams(location.search).get(key))) {
        document.querySelector('.kb-note[role], .kb-cases, #kb-results')?.scrollIntoView({block:'start'});
    }
    const campus = form?.querySelector('[data-kb-campus]');
    const room = form?.querySelector('[data-kb-room]');
    function reload(event) {
        if (event.target === campus) room.value = '';
        form.querySelector('[name="equipment_id"]')?.remove();
        form.querySelector('[name="ticket"]')?.remove();
        form.requestSubmit();
    }
    campus?.addEventListener('change', reload);
    room?.addEventListener('change', reload);
    document.querySelectorAll('[data-kb-retire]').forEach(form => {
        form.addEventListener('submit', event => {
            if (!confirm('Ngừng sử dụng thiết bị này và thu hồi hướng dẫn gắn với nó?')) event.preventDefault();
        });
    });
    // Native validation marks every radio in a missing group invalid.
    const comparison = document.querySelector('#kb-compare');
    comparison?.addEventListener('change', event => {
        if (event.target.name === 'decision') {
            comparison.querySelectorAll('[name="decision"]').forEach(option => option.setCustomValidity(''));
        }
    });
    document.querySelectorAll('.kb form[method="post"]').forEach(form => {
        form.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            if (form.getAttribute('aria-busy') === 'true') return event.preventDefault();
            form.setAttribute('aria-busy', 'true');
        });
    });
    window.addEventListener('pageshow', () => document.querySelectorAll('.kb form[aria-busy]').forEach(form => form.removeAttribute('aria-busy')));
})();
