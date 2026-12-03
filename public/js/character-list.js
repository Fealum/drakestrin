document.querySelectorAll('[data-character-list]').forEach(list => {
    const characters = [...list.querySelectorAll('[data-character]')];
    const more = list.querySelector('[data-show-characters]');
    if (!more || characters.length <= 7) return;

    const extra = characters.slice(6);
    extra.forEach(character => { character.hidden = true; });
    more.parentElement.hidden = false;
    more.addEventListener('click', () => {
        extra.forEach(character => { character.hidden = false; });
        extra[0].querySelector('a').focus();
        more.parentElement.hidden = true;
    });
});
