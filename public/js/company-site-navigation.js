(() => {
    const area = document.getElementById('company-site-area');
    if (!area) return;
    const panels = new Map([...area.querySelectorAll(':scope > section[id]')].map(panel => ['#' + panel.id, panel]));
    if (panels.size < 2) return;

    const tabList = document.getElementById('company-site-tabs');
    const tabs = tabList ? [...tabList.querySelectorAll('a')] : [];
    const firstSite = panels.keys().next().value;
    const tabFor = new Map(tabs.map(tab => [tab.hash, tab]));

    if (tabList) {
        tabList.setAttribute('role', 'tablist');
        for (const tab of tabs) {
            const panel = panels.get(tab.hash);
            tab.id = panel.id + '-tab';
            tab.parentElement.setAttribute('role', 'presentation');
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', panel.id);
            panel.setAttribute('role', 'tabpanel');
            panel.setAttribute('aria-labelledby', tab.id);
            panel.tabIndex = 0;
        }
    }

    function show(fragment) {
        const current = panels.has(fragment) ? fragment : firstSite;
        const activePanel = panels.get(current);
        const focused = document.activeElement;
        const focusWouldBeHidden = [...panels.values()].some(panel => panel !== activePanel && panel.contains(focused));
        for (const [hash, panel] of panels) panel.hidden = hash !== current;
        for (const [hash, tab] of tabFor) {
            tab.setAttribute('aria-selected', String(hash === current));
            tab.tabIndex = hash === current ? 0 : -1;
        }
        if (focusWouldBeHidden || (tabs.includes(focused) && focused !== tabFor.get(current))) {
            (tabFor.get(current) ?? activePanel).focus({ preventScroll: true });
        }
    }

    function select(fragment) {
        // Updating the fragment via history keeps the URL shareable without jumping to the panel.
        if (location.hash !== fragment) history.pushState(null, '', fragment);
        show(fragment);
    }

    area.addEventListener('click', event => {
        const link = event.target.closest('a[href^="#"]');
        if (!link || !panels.has(link.hash) || event.defaultPrevented || event.button !== 0
            || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        select(link.hash);
        if (!tabList) {
            const panel = panels.get(link.hash);
            const destination = panel.querySelector('a[href="#company-add-site"]') ?? panel;
            destination.focus({ preventScroll: true });
        }
    });

    tabList?.addEventListener('keydown', event => {
        const index = tabs.indexOf(event.target);
        if (index === -1 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const next = {
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
            ' ': index,
        }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        select(tabs[next].hash);
        tabs[next].focus({ preventScroll: true });
    });

    if (!tabList) for (const panel of panels.values()) panel.tabIndex = -1;
    area.setAttribute('data-site-navigation-enhanced', '');
    show(location.hash);
    window.addEventListener('popstate', () => show(location.hash));
    window.addEventListener('hashchange', () => show(location.hash));
})();
