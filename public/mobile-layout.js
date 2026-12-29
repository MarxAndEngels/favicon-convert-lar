const sidebar = document.querySelector('.sidebar');
const menuToggle = document.querySelector('#mobile-menu-toggle');
const mobileNavigation = window.matchMedia('(max-width: 900px)');

function setMenuOpen(open) {
    sidebar.classList.toggle('menu-open', open);
    menuToggle.setAttribute('aria-expanded', String(open));
    menuToggle.setAttribute('aria-label', open ? 'Закрыть инструменты' : 'Открыть инструменты');
}

sidebar.setAttribute('data-menu-ready', '');
menuToggle.addEventListener('click', () => setMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true'));
sidebar.addEventListener('keydown', event => {
    if (event.key === 'Escape' && menuToggle.getAttribute('aria-expanded') === 'true') {
        setMenuOpen(false);
        menuToggle.focus();
    }
});
document.addEventListener('pointerdown', event => {
    if (mobileNavigation.matches && menuToggle.getAttribute('aria-expanded') === 'true' && !sidebar.contains(event.target)) {
        setMenuOpen(false);
    }
});
mobileNavigation.addEventListener('change', () => setMenuOpen(false));

const imageForm = document.querySelector('#image-form');

if (imageForm) {
    const mobileForm = window.matchMedia('(max-width: 760px)');
    const settings = imageForm.querySelector('.settings-card');
    const generator = imageForm.querySelector('.generator');
    const output = imageForm.querySelector('.output');
    const status = imageForm.querySelector('#image-status');

    function arrangeImageSettings() {
        if (mobileForm.matches) {
            generator.insertBefore(settings, status);
        } else {
            output.prepend(settings);
        }
    }

    arrangeImageSettings();
    mobileForm.addEventListener('change', arrangeImageSettings);
}
