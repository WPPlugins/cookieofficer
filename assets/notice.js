/*
 * CookieOfficer - zapis zamkniecia przypomnienia o niepodlaczonej stronie.
 * Krzyzyk (.notice-dismiss) dodaje i chowa sam WordPress; tu tylko zapamietujemy wybor.
 */
document.addEventListener('click', function (e) {
    var przycisk = e.target && e.target.closest ? e.target.closest('.co-notice .notice-dismiss') : null;
    if (!przycisk || !window.ajaxurl || !window.fetch) { return; }
    var dane = new FormData();
    dane.append('action', 'cookieofficer_dismiss_notice');
    dane.append('_ajax_nonce', przycisk.closest('.co-notice').getAttribute('data-nonce') || '');
    window.fetch(window.ajaxurl, { method: 'POST', body: dane, credentials: 'same-origin' });
});
