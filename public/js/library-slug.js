(() => {
    const form = document.querySelector('[data-slug-suggestion-url]');
    if (!form) return;

    const name = form.elements.namedItem('name');
    const slug = form.elements.namedItem('slug');
    let automatic = !slug.value.trim();
    let timer;
    let request;

    function scheduleSuggestion() {
        window.clearTimeout(timer);
        request?.abort();
        if (!automatic) return;

        slug.value = '';
        const title = name.value.trim();
        if (!title) return;

        timer = window.setTimeout(async () => {
            const controller = new AbortController();
            request = controller;
            const url = new URL(form.dataset.slugSuggestionUrl, window.location.href);
            url.searchParams.set('name', title);

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) return;

                const suggestion = await response.json();
                if (!controller.signal.aborted) slug.value = suggestion.slug;
            } catch {
                // An empty field still gets a slug when the form is submitted.
            }
        }, 250);
    }

    name.addEventListener('input', scheduleSuggestion);
    slug.addEventListener('input', () => {
        automatic = !slug.value.trim();
        scheduleSuggestion();
    });
    scheduleSuggestion();
})();
