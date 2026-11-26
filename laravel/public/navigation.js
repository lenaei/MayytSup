const siteNavigation = document.querySelector('.site-nav');
const navToggle = siteNavigation.querySelector('.site-nav-toggle');
const accountMenu = siteNavigation.querySelector('.site-account');
const narrowScreen = matchMedia('(max-width: 700px)');

function showNavigation(open) {
    siteNavigation.toggleAttribute('data-open', open);
    navToggle.setAttribute('aria-expanded', String(open));
}

siteNavigation.dataset.enhanced = '';
navToggle.hidden = false;
navToggle.addEventListener('click', () => showNavigation(!siteNavigation.hasAttribute('data-open')));
narrowScreen.addEventListener('change', () => showNavigation(false));

document.addEventListener('click', event => {
    if (!siteNavigation.contains(event.target)) showNavigation(false);
    if (accountMenu?.open && !accountMenu.contains(event.target)) accountMenu.open = false;
});

document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;

    if (accountMenu?.open) {
        accountMenu.open = false;
        accountMenu.querySelector('summary').focus();
    } else if (siteNavigation.hasAttribute('data-open')) {
        showNavigation(false);
        navToggle.focus();
    }
});
