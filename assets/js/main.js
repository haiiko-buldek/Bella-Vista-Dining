// File: assets/js/main.js
document.addEventListener('DOMContentLoaded', () => {
    const navToggle = document.getElementById('bvdNavToggle');
    const mainNav = document.getElementById('bvdMainNav');

    if (navToggle && mainNav) {
        navToggle.addEventListener('click', () => {
            const expanded = navToggle.getAttribute('aria-expanded') === 'true';
            navToggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
            mainNav.classList.toggle('is-open');
        });
    }

    // Alphabetic-only name validation helper
    document.querySelectorAll('input[data-validate="name"]').forEach((input) => {
        input.addEventListener('input', () => {
            input.value = input.value.replace(/[^A-Za-zÀ-ÖØ-öø-ÿ\s.\'-]/g, '');
        });
    });
});