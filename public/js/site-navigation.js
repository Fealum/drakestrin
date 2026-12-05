(() => {
    document.documentElement.classList.replace('no-js', 'js');

    const disclosures = [...document.querySelectorAll('a[data-disclosure]')].map(link => {
        const panel = document.getElementById(link.hash.slice(1));
        const closer = panel.querySelector('[data-disclosure-close]');
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.id = link.id;
        trigger.append(...link.childNodes);
        trigger.setAttribute('aria-label', link.getAttribute('aria-label'));
        trigger.setAttribute('aria-controls', panel.id);
        trigger.setAttribute('aria-expanded', 'false');
        link.replaceWith(trigger);

        const close = document.createElement('button');
        close.type = 'button';
        close.id = closer.id;
        close.textContent = closer.textContent;
        closer.replaceWith(close);

        return { trigger, panel, close };
    });
    let active;

    function dismiss(restoreFocus = true) {
        if (!active) return;
        const { trigger, panel } = active;
        active = undefined;
        trigger.setAttribute('aria-expanded', 'false');
        panel.removeAttribute('data-open');
        if (restoreFocus) trigger.focus({ preventScroll: true });
    }

    function open(disclosure) {
        dismiss(false);
        active = disclosure;
        const { trigger, panel } = disclosure;
        trigger.setAttribute('aria-expanded', 'true');
        panel.setAttribute('data-open', '');
        panel.querySelector('a').focus({ preventScroll: true });
    }

    for (const disclosure of disclosures) {
        const { trigger, close, panel } = disclosure;
        trigger.addEventListener('click', () => active === disclosure ? dismiss() : open(disclosure));
        close.addEventListener('click', () => dismiss());
        panel.addEventListener('focusout', event => {
            if (active === disclosure && event.relatedTarget && !panel.contains(event.relatedTarget) && event.relatedTarget !== trigger) {
                dismiss(false);
            }
        });
    }

    const mobile = matchMedia('(max-width: 51.8125em)');
    mobile.addEventListener('change', () => dismiss(false));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && active) {
            event.preventDefault();
            dismiss();
        }
    });
    document.documentElement.setAttribute('data-navigation-enhanced', '');

    function openFromFragment() {
        const disclosure = disclosures.find(({ panel }) => `#${panel.id}` === location.hash);
        if (disclosure && disclosure.trigger.getClientRects().length) open(disclosure);
        else dismiss(false);
    }

    window.addEventListener('hashchange', openFromFragment);
    openFromFragment();
})();
