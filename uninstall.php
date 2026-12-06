<?php
// Sprzatanie po odinstalowaniu: jedyny slad wtyczki w bazie to jej opcje (ID serwisu,
// przelaczniki z zakladki Ustawienia, wynik sprawdzenia instalacji) i pamiec aktualizacji.
// Zgody i konfiguracja banera zyja w silniku CookieOfficer - odinstalowanie
// wtyczki ich nie dotyka (i nie ma dotykac: rejestr zgod to dowod na audyt).
//
// Multisite: opcje sa per witryna, a uninstall.php startuje raz, w kontekscie jednej
// z nich. Bez petli po witrynach pozostale zostawalyby z osieroconymi opcjami.
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

function cookieofficer_uninstall_site() {
    delete_option('cookieofficer_site_id');
    delete_option('cookieofficer_gcm_default');
    delete_option('cookieofficer_cache_exclusions');
    delete_option('cookieofficer_hide_admins');
    delete_option('cookieofficer_lang_sync');
    delete_option('cookieofficer_gcm_signals');
    delete_option('cookieofficer_check');
    delete_site_transient('cookieofficer_update_info');
}

// Zamkniecie przypomnienia jest zapisane przy uzytkownikach (wspolnych dla calej sieci).
delete_metadata('user', 0, 'cookieofficer_notice_dismissed', '', true);

if (is_multisite() && function_exists('get_sites')) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $blog_id) {
        switch_to_blog($blog_id);
        cookieofficer_uninstall_site();
        restore_current_blog();
    }
} else {
    cookieofficer_uninstall_site();
}
