/*
 * CookieOfficer - ekran wtyczki. Potwierdzenie przed „Rozlacz" (formularz z data-co-confirm).
 * Osobny plik zamiast atrybutu onsubmit: wytyczne katalogu wordpress.org wymagaja skryptow przez wp_enqueue_script.
 */
document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.getAttribute || !f.hasAttribute('data-co-confirm')) { return; }
    if (!window.confirm(f.getAttribute('data-co-confirm'))) { e.preventDefault(); }
});
