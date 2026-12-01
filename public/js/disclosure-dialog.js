(() => {
    if (typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;

    function enhance(root) {
        const disclosures = [...root.querySelectorAll('details[data-dialog]')];
        if (root.matches?.('details[data-dialog]')) disclosures.unshift(root);

        for (const details of disclosures) {
            const content = details.querySelector(':scope > [data-dialog-content]');
            if (!content) continue;

            const summary = details.querySelector(':scope > summary');
            const dialog = document.createElement('dialog');
            dialog.id = details.id + '-dialog';
            dialog.className = 'disclosure-dialog';
            dialog.setAttribute('aria-labelledby', content.getAttribute('aria-labelledby'));
            const initiallyOpen = details.open;
            const controls = content.querySelector('[data-dialog-controls]');
            const moveContent = () => {
                content.querySelector('form')?.append(controls);
                dialog.append(content);
                details.after(dialog);
            };
            // Preserve Alpine state if this control arrived in an HTMX response.
            if (window.Alpine) window.Alpine.mutateDom(moveContent);
            else moveContent();

            controls.hidden = false;
            summary.setAttribute('aria-haspopup', 'dialog');
            summary.setAttribute('aria-controls', dialog.id);
            summary.setAttribute('aria-expanded', 'false');
            details.open = false;
            const show = () => {
                dialog.showModal();
                summary.setAttribute('aria-expanded', 'true');
            };
            summary.addEventListener('click', event => {
                event.preventDefault();
                show();
            });
            dialog.querySelector('[data-dialog-close]').addEventListener('click', () => dialog.close());
            dialog.addEventListener('close', () => {
                summary.setAttribute('aria-expanded', 'false');
                summary.focus({ preventScroll: true });
            });
            if (initiallyOpen) {
                if (document.readyState === 'complete') show();
                else document.addEventListener('DOMContentLoaded', show, { once: true });
            }
        }
    }

    enhance(document);
    document.addEventListener('htmx:afterSwap', event => enhance(event.detail.target));
})();
