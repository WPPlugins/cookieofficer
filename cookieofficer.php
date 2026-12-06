<?php
/**
 * Plugin Name: CookieOfficer
 * Plugin URI: https://cookieofficer.com/integrations/wordpress
 * Description: Cookie banner compliant with GDPR, CCPA and other regulations. Google Consent Mode v2 integration. Automatic cookie scanning and blocking. Free plan available. Setup in minutes.
 * Version: 1.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: CookieOfficer
 * Author URI: https://cookieofficer.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cookieofficer
 */

// ── CookieOfficer: cienki loader dla WordPressa ──────────────────────────────
// Cala logika (baner, blokowanie, Consent Mode, rejestr zgod) zyje w co.js serwowanym
// z silnika. Wtyczka wstawia kanoniczny snippet na poczatku <head> (wp_head, priorytet 0)
// i pomaga podlaczyc projekt. Snippet musi byc zgodny z bannerSnippet() i rescueSnippet()
// z packages/modules/cookies/src/engine.ts; parytetu pilnuje apps/cookies/scripts/check-snippet.mjs.
//
// JEDNA WTYCZKA: ten sam zip idzie do katalogu wordpress.org i do pobrania z naszego cdn.
// Dlatego bez wlasnych aktualizacji (katalog ich zabrania): po akceptacji w katalogu
// WordPress aktualizuje wtyczke z wordpress.org, rozpoznajac ja po katalogu cookieofficer/.
// Plugin Name to „CookieOfficer", bo z niego katalog robi slug (musi byc rowny katalogowi).
//
// Wytyczne katalogu, ktorych pilnujemy w calym pliku: teksty przez gettext z doslownym
// tekstem i domena 'cookieofficer', skrypty i style przez funkcje WordPressa
// (wp_print_inline_script_tag, wp_print_script_tag, wp_enqueue_*), escapowanie przy
// wypisywaniu, bez HEREDOC i NOWDOC.

if (!defined('ABSPATH')) { exit; }

define('COOKIEOFFICER_VERSION', '1.0.0');
define('COOKIEOFFICER_OPTION', 'cookieofficer_site_id');
define('COOKIEOFFICER_GCM_OPTION', 'cookieofficer_gcm_default');
define('COOKIEOFFICER_CACHE_OPTION', 'cookieofficer_cache_exclusions');
define('COOKIEOFFICER_HIDE_ADMIN_OPTION', 'cookieofficer_hide_admins');
define('COOKIEOFFICER_LANG_OPTION', 'cookieofficer_lang_sync');
define('COOKIEOFFICER_GCM_SIGNALS_OPTION', 'cookieofficer_gcm_signals');
define('COOKIEOFFICER_CHECK_OPTION', 'cookieofficer_check');
define('COOKIEOFFICER_DEFAULT_ORIGIN', 'https://cdn.cookieofficer.com');
define('COOKIEOFFICER_MENU_ANCHOR', '#cookieofficer-settings');

/** Czy administrator ma WordPressa po polsku. Tylko do wyboru strony docelowej linkow (.pl albo .com). */
function cookieofficer_is_pl() {
    $locale = function_exists('get_user_locale') ? get_user_locale() : get_locale();
    return strpos((string) $locale, 'pl') === 0;
}

// Tlumaczenia dostarcza translate.wordpress.org (pakiety jezykowe). Wtyczka nie wozi
// wlasnych plikow .mo; zrodlo polskiego tlumaczenia: integrations/wordpress/translations/.

/** Origin silnika. Nadpisanie dla dev/self-host: COOKIEOFFICER_ORIGIN w wp-config.php
 *  albo filtr 'cookieofficer_origin'. Zly format wraca do domyslnego (fail-safe). */
function cookieofficer_origin() {
    $origin = defined('COOKIEOFFICER_ORIGIN') ? COOKIEOFFICER_ORIGIN : COOKIEOFFICER_DEFAULT_ORIGIN;
    $origin = apply_filters('cookieofficer_origin', $origin);
    $origin = is_string($origin) ? rtrim($origin, '/') : '';
    if (!preg_match('#^https?://[^\s"\'<>]+$#i', $origin)) {
        $origin = COOKIEOFFICER_DEFAULT_ORIGIN;
    }
    return $origin;
}

/** Zwalidowany identyfikator projektu albo '' (wtedy nic nie wstawiamy).
 *  Malymi literami: silnik szuka projektu dokladnie po ID, a generuje je male. */
function cookieofficer_site_id() {
    $raw = get_option(COOKIEOFFICER_OPTION, '');
    $id = is_string($raw) ? strtolower(trim($raw)) : '';
    return preg_match('/^(?:co|cf)-[a-z0-9]{4,32}$/', $id) ? $id : '';
}

/** Przelacznik z ustawien: '1' wlaczony, '0' wylaczony, brak opcji = wartosc domyslna. */
function cookieofficer_flag($opcja, $domyslnie) {
    return get_option($opcja, $domyslnie) !== '0';
}

/** Czy wstawiac zgode domyslna Google Consent Mode. Domyslnie tak, tak jak w panelu. */
function cookieofficer_gcm_default_on() {
    return cookieofficer_flag(COOKIEOFFICER_GCM_OPTION, '1');
}

/** Sygnaly Consent Mode z wartoscia domyslna, ktora klient moze zmienic w opcjach
 *  zaawansowanych. security_storage jest zawsze granted, tak jak w szablonie GTM. */
function cookieofficer_gcm_signal_names() {
    return array('ad_storage', 'ad_user_data', 'ad_personalization', 'analytics_storage', 'functionality_storage', 'personalization_storage');
}

/** Stan domyslny sygnalow i wait_for_update z opcji. Brak opcji = wszystko denied i 2000 ms,
 *  czyli dokladnie kanon z assets/js/gcm-default.js. */
function cookieofficer_gcm_signals() {
    $zapis = get_option(COOKIEOFFICER_GCM_SIGNALS_OPTION, array());
    return cookieofficer_sanitize_gcm_signals(is_array($zapis) ? $zapis : array());
}

/** Kazdy sygnal 'granted' albo 'denied' (wszystko inne = denied). wait_for_update jak
 *  w szablonie GTM: puste albo niedodatnie = 2000, ponizej 100 = 100. */
function cookieofficer_sanitize_gcm_signals($raw) {
    // Pola nie bylo w formularzu (Site Kit z Consent Mode chowa opcje zaawansowane):
    // zostawiamy zapisane wartosci, zamiast cofac je do domyslnych przy zapisie przelacznikow.
    if ($raw === null) {
        $zapis = get_option(COOKIEOFFICER_GCM_SIGNALS_OPTION, array());
        $raw = is_array($zapis) ? $zapis : array();
    }
    $raw = is_array($raw) ? $raw : array();
    $wynik = array();
    foreach (cookieofficer_gcm_signal_names() as $s) {
        $wynik[$s] = (isset($raw[$s]) && $raw[$s] === 'granted') ? 'granted' : 'denied';
    }
    $wfu = isset($raw['wait_for_update']) && is_scalar($raw['wait_for_update']) ? (int) $raw['wait_for_update'] : 0;
    $wynik['wait_for_update'] = $wfu > 0 ? max(100, $wfu) : 2000;
    return $wynik;
}

/** Blok stanu domyslnego Consent Mode z wartosciami z opcji. Plik zostaje kanonem
 *  (porownuje go check-snippet.mjs), wartosci podmieniamy dopiero przy wstawianiu.
 *  Podstawiamy tylko 'granted'/'denied' i liczbe, wiec do skryptu nie trafi nic obcego. */
function cookieofficer_gcm_default_js($id) {
    $js = cookieofficer_inline_js('gcm-default.js', $id);
    $ust = cookieofficer_gcm_signals();
    foreach (cookieofficer_gcm_signal_names() as $s) {
        $js = str_replace($s . ":'denied'", $s . ":'" . $ust[$s] . "'", $js);
    }
    return str_replace('wait_for_update:2000', 'wait_for_update:' . (int) $ust['wait_for_update'], $js);
}

/** Czy Consent Mode jest wlaczony w Site Kit od Google. Wtedy stan domyslny stawia
 *  Site Kit z wlasna lista regionow, wiec naszego, globalnego, nie dokladamy. */
function cookieofficer_site_kit_consent_mode() {
    if (!defined('GOOGLESITEKIT_VERSION')) { return false; }
    $o = get_option('googlesitekit_consent_mode');
    return is_array($o) && !empty($o['enabled']);
}

/** Identyfikator projektu z wpisu: samo ID albo caly wklejony kod. '' gdy nie ma.
 *  Najpierw data-co-id i adres /s/<id>.js. Samo slowo bierzemy tylko wtedy, gdy nie stoi
 *  obok myslnika: inaczej z kodu deklaracji (id="co-cookie-declaration") albo linku
 *  ustawien (data-co-open) wyszloby falszywe ID co-cookie albo co-open. */
function cookieofficer_extract_id($raw) {
    $tekst = strtolower(trim((string) $raw));
    $wzor = '(?:co|cf)-[a-z0-9]{4,32}';
    if (preg_match('#data-co-id=["\']?(' . $wzor . ')(?![a-z0-9-])#', $tekst, $m)) { return $m[1]; }
    if (preg_match('#/s/(' . $wzor . ')\.js#', $tekst, $m)) { return $m[1]; }
    return preg_match('#(?:^|[^a-z0-9-])(' . $wzor . ')(?![a-z0-9-])#', $tekst, $m) ? $m[1] : '';
}

/** Czy projekt o tym ID istnieje w silniku. Pytamy o publiczny skrypt /s/<id>.js: 404 znaczy,
 *  ze projektu nie ma. Kazda inna odpowiedz, takze brak polaczenia, przepuszcza zapis.
 *  Chwilowa awaria po naszej stronie nie moze blokowac klientowi podlaczenia wtyczki. */
function cookieofficer_project_exists($id) {
    static $cache = array();
    if (isset($cache[$id])) { return $cache[$id]; }
    $r = wp_remote_get(cookieofficer_origin() . '/s/' . rawurlencode($id) . '.js', array('timeout' => 5, 'redirection' => 2));
    $cache[$id] = is_wp_error($r) || (int) wp_remote_retrieve_response_code($r) !== 404;
    return $cache[$id];
}

/** Jeden komunikat na zapis. Przy pierwszym zapisie WordPress wola sanityzacje dwa razy
 *  (update_option, potem add_option), wiec bez tej kontroli komunikat bylby podwojny. */
function cookieofficer_settings_error_once($code, $message) {
    $kody = wp_list_pluck(get_settings_errors(COOKIEOFFICER_OPTION), 'code');
    if (!in_array($code, $kody, true)) {
        add_settings_error(COOKIEOFFICER_OPTION, $code, $message);
    }
}

/** Sanityzacja zapisu ID: zly format albo nieistniejacy projekt = komunikat + stara wartosc.
 *  Przyjmuje tez caly wklejony kod z panelu. Pusty wpis czysci ID tylko z formularza
 *  „Rozlacz" (ma potwierdzenie i pole cookieofficer_disconnect). Puste pole w formularzu
 *  podlaczenia to pomylka, nie rozlaczenie. */
function cookieofficer_sanitize_site_id($raw) {
    $raw = is_string($raw) ? $raw : '';
    if (trim($raw) === '') {
        // Nonce sprawdzil juz options.php, zanim WordPress zawolal sanityzacje.
        if (isset($_POST['cookieofficer_disconnect']) && is_string($_POST['cookieofficer_disconnect']) && sanitize_key(wp_unslash($_POST['cookieofficer_disconnect'])) === '1') { return ''; } // phpcs:ignore WordPress.Security.NonceVerification.Missing
        cookieofficer_settings_error_once('cookieofficer_empty_id', __('Enter your project ID.', 'cookieofficer'));
        return get_option(COOKIEOFFICER_OPTION, '');
    }
    $id = cookieofficer_extract_id($raw);
    if ($id === '') {
        cookieofficer_settings_error_once('cookieofficer_bad_id', __('Invalid project ID. Enter an ID in the co-xxxxxxxx format.', 'cookieofficer'));
        return get_option(COOKIEOFFICER_OPTION, '');
    }
    if ($id !== cookieofficer_site_id() && !cookieofficer_project_exists($id)) {
        cookieofficer_settings_error_once('cookieofficer_not_found', __('No project with this ID was found. Copy it again from the CookieOfficer panel, on the Installation page.', 'cookieofficer'));
        return get_option(COOKIEOFFICER_OPTION, '');
    }
    return $id;
}

/** Pole wyboru: zaznaczone przychodzi jako '1', odznaczone nie przychodzi wcale. */
function cookieofficer_sanitize_flag($raw) {
    return ((string) $raw === '1') ? '1' : '0';
}

// ── WP Consent API ───────────────────────────────────────────────────────────
// Typ zgody podajemy w PHP, bo bez niego API uznaje kazda kategorie za dozwolona.
// Stan kategorii przekazuje co.js (wpConsentEmit). Bez WP Consent API filtry sa martwe.
add_filter('wp_get_consent_type', 'cookieofficer_consent_type');
function cookieofficer_consent_type($type) {
    return cookieofficer_site_id() !== '' ? 'optin' : $type;
}
add_filter('wp_consent_api_registered_' . plugin_basename(__FILE__), '__return_true');

// ── Wstawienie snippetu ──────────────────────────────────────────────────────
// Priorytet 0 na wp_head: przed drukowaniem zakolejkowanych skryptow i przed typowymi
// wtyczkami SEO i analitycznymi. Kolejnosc: zgoda domyslna Consent Mode (zostawia
// znacznik __coWP, dzieki ktoremu co.js wysyla aktualizacje takze przy Consent Mode
// wylaczonym w panelu), blok ratunkowy __coRescue, nasz skrypt async.
// Podglad w Customizerze i w kreatorach stron (Elementor, Divi, Beaver Builder, Bricks, Oxygen):
// baner nad edytowana strona tylko przeszkadza. Tylko dla zalogowanego z edit_posts, zeby gosc
// nie wylaczyl banera samym parametrem w adresie. Filtr pozwala dopisac inne kreatory.
function cookieofficer_is_builder_preview() {
    if (function_exists('is_customize_preview') && is_customize_preview()) { return true; }
    if (!is_user_logged_in() || !current_user_can('edit_posts')) { return false; }
    $podglad = false;
    foreach (array('elementor-preview', 'et_fb', 'fl_builder', 'bricks', 'ct_builder') as $param) {
        if (isset($_GET[$param])) { $podglad = true; break; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt
    }
    return (bool) apply_filters('cookieofficer_skip_snippet', $podglad);
}

// `async` jest OBOWIAZKOWE: skrypt blokujacy parser = pusta strona przy awarii silnika.
// Atrybuty data-cfasync/data-no-optimize/data-no-defer prosza optymalizatory, by nie ruszaly tagow.
add_action('wp_head', 'cookieofficer_print_snippet', 0);
function cookieofficer_print_snippet() {
    if (is_feed() || (function_exists('is_embed') && is_embed()) || cookieofficer_is_amp()) { return; }
    $id = cookieofficer_site_id();
    if ($id === '') { return; }
    if (cookieofficer_is_builder_preview()) { return; }
    // Ukrycie dla zalogowanych administratorow (domyslnie wylaczone). Administrator oglada
    // wtedy strone BEZ naszego skryptu, wiec takze bez blokowania; mowi o tym opis przelacznika.
    // Wyjatek: ?co_debug=1 z przycisku „Tryb debugowania" pokazuje baner zawsze.
    $debug = isset($_GET['co_debug']) && is_string($_GET['co_debug']) && sanitize_key(wp_unslash($_GET['co_debug'])) === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt
    if (!$debug && cookieofficer_flag(COOKIEOFFICER_HIDE_ADMIN_OPTION, '0') && is_user_logged_in() && current_user_can('manage_options')) { return; }
    $origin = cookieofficer_origin();
    $atrybuty = array('data-cfasync' => 'false', 'data-no-optimize' => '1', 'data-no-defer' => '1');
    // Znacznik w kodzie strony: pomoc techniczna od razu widzi wtyczke i jej wersje.
    echo "\n<!-- CookieOfficer Consent Banner (WordPress plugin v" . esc_html(COOKIEOFFICER_VERSION) . ") -->\n";

    if (cookieofficer_site_kit_consent_mode() || cookieofficer_gcm_default_on()) {
        if (!cookieofficer_site_kit_consent_mode()) {
            wp_print_inline_script_tag(cookieofficer_gcm_default_js($id), $atrybuty);
        } else {
            // Przy Site Kit przelacznika nie ma na ekranie, wiec znacznik idzie zawsze:
            // bez niego decyzja z banera nie dotarlaby do tagow Google, gdy Consent Mode
            // jest wylaczony w panelu.
            // Zgode domyslna stawia Site Kit. Sam znacznik mowi co.js, ze default na stronie
            // jest, wiec po decyzji wysle update takze bez WP Consent API i bez Consent Mode
            // wlaczonego w panelu. Bez tego tagi Google zostalyby w stanie odmowy.
            wp_print_inline_script_tag('window.__coWP={gcm:true};', $atrybuty);
        }
    }
    // Blok ratunkowy: gdy co.js sie nie zaladuje, ozywia recznie zagatowane skrypty
    // WYLACZNIE w kategoriach z zapisana zgoda TEGO serwisu (kontrola z.s w rescue.js;
    // bez niej zgoda z sasiedniej witryny pod ta sama domena ozywialaby skrypty tutaj).
    wp_print_inline_script_tag(cookieofficer_inline_js('rescue.js', $id), $atrybuty);

    $lang = cookieofficer_page_lang();
    $tag = array(
        'async' => true,
        'src' => $origin . '/s/' . $id . '.js',
        'data-co-id' => $id,
        'onerror' => '__coRescue()',
    ) + $atrybuty;
    if ($lang !== '') { $tag['data-co-lang'] = $lang; }
    wp_print_script_tag($tag);
}

/** Czy to strona AMP (oficjalna wtyczka AMP). AMP usuwa nasze skrypty i zglasza je jako
 *  bledy walidacji, a baneru i tak nie pokaze, wiec na AMP nic nie wstawiamy. */
function cookieofficer_is_amp() {
    if (function_exists('amp_is_request')) { return (bool) amp_is_request(); }
    return function_exists('is_amp_endpoint') && is_amp_endpoint();
}

/** Tresc bloku inline z assets/js z podstawionym identyfikatorem projektu.
 *  Pliki trzymaja kanon 1:1 (porownuje go check-snippet.mjs z panelem i aplikacja Wix). */
function cookieofficer_inline_js($plik, $id) {
    static $cache = array();
    if (!isset($cache[$plik])) {
        $sciezka = plugin_dir_path(__FILE__) . 'assets/js/' . $plik;
        $cache[$plik] = is_readable($sciezka) ? trim((string) file_get_contents($sciezka)) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokalny plik wtyczki
    }
    return str_replace('__CO_SITE_ID__', wp_json_encode($id), $cache[$plik]);
}

/** Jezyk podstrony z WPML albo Polylang, gdy synchronizacja jest wlaczona; inaczej ''. */
function cookieofficer_page_lang() {
    if (!cookieofficer_flag(COOKIEOFFICER_LANG_OPTION, '1')) { return ''; }
    $lang = '';
    if (function_exists('pll_current_language')) { $lang = (string) pll_current_language('slug'); }
    if ($lang === '' && has_filter('wpml_current_language')) {
        $lang = (string) apply_filters('wpml_current_language', null); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- oficjalny filtr API WPML, nie nasz hook
    }
    return preg_match('/^[a-z]{2,3}(?:[-_][a-z0-9]{2,8})?$/i', $lang) ? strtolower(str_replace('_', '-', $lang)) : '';
}

// ── Wykluczenia cache (domyslnie wlaczone) ───────────────────────────────────
// Optymalizatory potrafia opoznic, przeniesc albo skleic nasze skrypty. Wtedy baner sie
// spoznia, a skrypty strony ruszaja przed nim. Dopisujemy wyjatki filtrami tych wtyczek.
// Filtr nieistniejacej wtyczki nigdy sie nie wywola, wiec nic nie kosztuje.
function cookieofficer_cache_patterns() {
    $host = (string) wp_parse_url(cookieofficer_origin(), PHP_URL_HOST);
    return array_values(array_filter(array($host, '/s/co-', 'declaration.js', '__coRescue', '__coWP')));
}
function cookieofficer_cache_exclude($lista) {
    return array_values(array_unique(array_merge((array) $lista, cookieofficer_cache_patterns())));
}
add_action('plugins_loaded', function () {
    if (!cookieofficer_flag(COOKIEOFFICER_CACHE_OPTION, '1')) { return; }
    $filtry = array(
        'rocket_delay_js_exclusions', 'rocket_exclude_defer_js', 'rocket_exclude_js', 'rocket_minify_excluded_external_js', 'rocket_excluded_inline_js_content',
        'litespeed_optimize_js_excludes', 'litespeed_optm_js_defer_exc', 'litespeed_optm_gm_js_exc',
        'sgo_javascript_combine_excluded_inline_content', 'sgo_javascript_combine_excluded_external_paths', 'sgo_js_async_exclude',
    );
    foreach ($filtry as $f) { add_filter($f, 'cookieofficer_cache_exclude'); }
    // WP Consent API: co.js przekazuje zgode przez wp_set_consent(). Gdy optymalizator opozni
    // ten skrypt (albo jego zmienna consent_api) do pierwszego ruchu goscia, zgoda nie dociera.
    $consent_api = function ($lista) {
        return array_values(array_unique(array_merge((array) $lista, array('wp-consent-api', 'consent_api'))));
    };
    foreach (array('rocket_delay_js_exclusions', 'rocket_exclude_defer_js', 'litespeed_optm_js_defer_exc', 'litespeed_optm_gm_js_exc') as $f) { add_filter($f, $consent_api); }
    // Autoptimize trzyma wyjatki jako tekst rozdzielony przecinkami.
    add_filter('autoptimize_filter_js_exclude', function ($wyjatki) {
        return trim((string) $wyjatki . ', ' . implode(', ', cookieofficer_cache_patterns()), ', ');
    });
});

// ── Sprawdzenie instalacji ───────────────────────────────────────────────────
// Wtyczka pobiera strone glowna tak, jak widzi ja gosc, i patrzy, czy nasz skrypt w niej
// jest, czy stoi przed innymi skryptami i czy optymalizator go nie przerobil.
function cookieofficer_run_check() {
    $id = cookieofficer_site_id();
    $wynik = array('time' => time(), 'error' => '', 'items' => array());
    $r = wp_remote_get(home_url('/'), array('timeout' => 15, 'redirection' => 3, 'headers' => array('Accept' => 'text/html')));
    if (is_wp_error($r) || (int) wp_remote_retrieve_response_code($r) !== 200) {
        $wynik['error'] = is_wp_error($r) ? $r->get_error_message() : 'HTTP ' . (int) wp_remote_retrieve_response_code($r);
        // Zly certyfikat SSL (np. wystawiony na inna nazwe) to inna przyczyna niz haslo albo
        // zapora i inna poprawka: u firmy hostingowej. Odwiedzajacy widza wtedy ostrzezenie.
        // Blad serwera (5xx), czesto tryb konserwacji: haslo ani zapora nie sa tu przyczyna.
        $wynik['server'] = !is_wp_error($r) && (int) wp_remote_retrieve_response_code($r) >= 500;
        $wynik['ssl'] = is_wp_error($r) && (bool) preg_match('/cURL error (35|51|60)\b|SSL certificate|certificate subject name|certificate verify failed/i', $wynik['error']);
        update_option(COOKIEOFFICER_CHECK_OPTION, $wynik, false);
        return $wynik;
    }
    $html = (string) wp_remote_retrieve_body($r);
    $koniec = stripos($html, '</head>');
    $head = $koniec === false ? $html : substr($html, 0, $koniec);
    $q = preg_quote($id, '#');
    $tag = preg_match('#<script\b[^>]*/s/' . $q . '\.js[^>]*>#i', $html, $m) ? $m[0] : '';
    $jest = $tag !== '' && strpos($tag, 'data-co-id="' . $id . '"') !== false;

    // Pierwszy WYKONYWANY skrypt w <head>: JSON-LD, importmap i reguly spekulacji nie licza sie.
    $pierwszy_nasz = false;
    $obcy = '';
    if (preg_match_all('#<script\b([^>]*)>#i', $head, $sk)) {
        foreach ($sk[1] as $i => $atr) {
            if (preg_match('#type=["\']?(application/ld\+json|importmap|speculationrules|application/json)#i', $atr)) { continue; }
            $kawalek = substr($head, (int) strpos($head, $sk[0][$i]), 600);
            $pierwszy_nasz = (strpos($kawalek, '__coWP') !== false || strpos($kawalek, '__coRescue') !== false || strpos($sk[0][$i], '/s/' . $id . '.js') !== false);
            if (!$pierwszy_nasz && preg_match('#src=["\']([^"\']+)#i', $atr, $src)) { $obcy = (string) wp_parse_url($src[1], PHP_URL_HOST); }
            break;
        }
    }
    // Nietkniety: async, adres skryptu w src i bez typow, ktorymi optymalizatory zawieszaja skrypty.
    $nietkniety = $jest && preg_match('#\basync\b#i', $tag) && preg_match('#\ssrc=#i', $tag)
        && !preg_match('#rocketlazyloadscript|text/litespeed|data-rocket-src|data-lazy-src|type=["\']?text/plain#i', $tag);

    // Projekt usuniety w panelu albo ID zapisane bez sprawdzenia (host blokuje polaczenia
    // wychodzace): skrypt jest na stronie, ale silnik zwraca 404 i baneru nie ma.
    if (!cookieofficer_project_exists($id)) {
        $wynik['items'][] = array('ok' => false, 'key' => 'project');
    }
    $wynik['items'][] = array('ok' => $jest, 'key' => 'script');
    // Kolejnosc i optymalizatory oceniamy tylko, gdy nasz skrypt w ogole jest na stronie.
    if ($jest) {
        $wynik['items'][] = array('ok' => $pierwszy_nasz, 'key' => 'first', 'extra' => $obcy);
        $wynik['items'][] = array('ok' => (bool) $nietkniety, 'key' => 'intact');
    }
    if (cookieofficer_gcm_default_on() && !cookieofficer_site_kit_consent_mode()) {
        $wynik['items'][] = array('ok' => strpos($head, "gtag('consent','default'") !== false && strpos($head, '__coWP') !== false, 'key' => 'gcm');
    }
    update_option(COOKIEOFFICER_CHECK_OPTION, $wynik, false);
    return $wynik;
}

add_action('admin_post_cookieofficer_check', function () {
    if (!current_user_can('manage_options')) { wp_die('', '', array('response' => 403)); }
    check_admin_referer('cookieofficer_check');
    cookieofficer_run_check();
    wp_safe_redirect(add_query_arg('co-sprawdzono', '1', cookieofficer_settings_url()));
    exit;
});

/** Tytul i opis wiersza sprawdzenia. Doslowne teksty, bo tak wymaga gettext. */
function cookieofficer_check_texts($key) {
    switch ($key) {
        case 'project':
            return array(__('Project in the CookieOfficer panel', 'cookieofficer'), '', __('No project with this ID was found. Copy it again from the CookieOfficer panel, on the Installation page.', 'cookieofficer'));
        case 'script':
            return array(__('CookieOfficer on the site', 'cookieofficer'), __('Added correctly to the page code', 'cookieofficer'), __('The CookieOfficer script has not been added to the page code. Clear the cache and check again.', 'cookieofficer'));
        case 'first':
            return array(
                __('Location of the CookieOfficer script on the site', 'cookieofficer'),
                __('Added correctly in the head section', 'cookieofficer'),
                /* translators: %s: host of the script that runs first, in parentheses, or empty */
                __('Another script runs before the CookieOfficer script%s.', 'cookieofficer'),
            );
        case 'intact':
            return array(__('Loading the CookieOfficer script without delays', 'cookieofficer'), __('Optimization plugins did not change it', 'cookieofficer'), __('A cache or speed optimization plugin delayed or changed the CookieOfficer script. Turn on Cache exclusions in the plugin settings and clear the cache.', 'cookieofficer'));
        case 'gcm':
            return array(__('Google Consent Mode v2', 'cookieofficer'), __('The default consent state is set before Google tags', 'cookieofficer'), __('The default consent state was not found in the page code. Clear the site cache and check again.', 'cookieofficer'));
    }
    return array('', '', '');
}

// ── Deklaracja cookies i link „Ustawienia cookies" ──────────────────────────
// [cookieofficer_declaration]: ten sam kontener i skrypt co declarationSnippet() z engine.ts.
// Skrypt dokladamy przez wp_enqueue_script; data-co-id i async dopisuje filtr ponizej.
add_shortcode('cookieofficer_declaration', 'cookieofficer_declaration_shortcode');
function cookieofficer_declaration_shortcode() {
    if (cookieofficer_site_id() === '' || cookieofficer_is_amp()) { return ''; }
    wp_enqueue_script('cookieofficer-declaration', cookieofficer_origin() . '/declaration.js', array(), null, true); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- skrypt uslugi, wersje trzyma silnik
    return '<div id="co-cookie-declaration"></div>';
}
add_filter('script_loader_tag', function ($tag, $handle) {
    if ($handle !== 'cookieofficer-declaration') { return $tag; }
    $id = cookieofficer_site_id();
    return str_replace(' src=', ' async data-co-id="' . esc_attr($id) . '" data-cfasync="false" data-no-optimize="1" data-no-defer="1" src=', $tag);
}, 10, 2);

// [cookieofficer_settings] albo [cookieofficer_settings text="..."]. Link otwiera ustawienia
// banera przez atrybut data-co-open, ktory co.js obsluguje sam (bez onclick).
add_shortcode('cookieofficer_settings', 'cookieofficer_settings_shortcode');
function cookieofficer_settings_shortcode($atts) {
    $atts = shortcode_atts(array('text' => __('Cookie settings', 'cookieofficer')), $atts, 'cookieofficer_settings');
    return '<a href="#" data-co-open>' . esc_html($atts['text']) . '</a>';
}

// Pozycja menu: Wyglad -> Menu -> Wlasny odnosnik z adresem #cookieofficer-settings.
add_filter('nav_menu_link_attributes', function ($atts) {
    if (isset($atts['href']) && substr((string) $atts['href'], -strlen(COOKIEOFFICER_MENU_ANCHOR)) === COOKIEOFFICER_MENU_ANCHOR) {
        $atts['href'] = '#';
        // Wartosc niepusta: Walker_Nav_Menu pomija atrybuty z pusta wartoscia, a co.js
        // patrzy tylko na obecnosc atrybutu.
        $atts['data-co-open'] = '1';
    }
    return $atts;
});
// Odnosnik #cookieofficer-settings poza menu klasycznym: w kazdym bloku (nawigacja motywow
// blokowych, akapit, przycisk), w tresci z edytora klasycznego i w widgetach tekstowych.
function cookieofficer_settings_anchor($html) {
    if (!is_string($html) || strpos($html, COOKIEOFFICER_MENU_ANCHOR) === false) { return $html; }
    return preg_replace('/href=(["\'])[^"\']*' . preg_quote(COOKIEOFFICER_MENU_ANCHOR, '/') . '\1/', 'href="#" data-co-open', $html);
}
add_filter('render_block', 'cookieofficer_settings_anchor');
add_filter('the_content', 'cookieofficer_settings_anchor', 20);
add_filter('widget_text_content', 'cookieofficer_settings_anchor', 20);


// ── WP-CLI: wp cookieofficer connect|status|disconnect ───────────────────────
add_action('cli_init', function () {
    if (class_exists('WP_CLI')) { WP_CLI::add_command('cookieofficer', 'CookieOfficer_CLI'); }
});

/** Podlaczenie strony do projektu CookieOfficer z wiersza polecen. */
class CookieOfficer_CLI {
    /**
     * Podlacza strone do projektu.
     *
     * ## OPTIONS
     *
     * <id>
     * : Identyfikator projektu (co-...) albo caly kod z panelu.
     *
     * ## EXAMPLES
     *
     *     wp cookieofficer connect co-1a2b3c4d5e6f7g8h9i0j
     */
    public function connect($args) {
        $id = cookieofficer_extract_id(isset($args[0]) ? $args[0] : '');
        if ($id === '') { WP_CLI::error(__('Invalid project ID. Enter an ID in the co-xxxxxxxx format.', 'cookieofficer')); return; }
        if (!cookieofficer_project_exists($id)) { WP_CLI::error(__('No project with this ID was found. Copy it again from the CookieOfficer panel, on the Installation page.', 'cookieofficer')); return; }
        update_option(COOKIEOFFICER_OPTION, $id);
        /* translators: %s: CookieOfficer project ID or site domain */
        WP_CLI::success(sprintf(__('Connected · %s', 'cookieofficer'), $id));
    }

    /** Pokazuje podlaczony projekt i stan zgody domyslnej Google Consent Mode. */
    public function status() {
        $id = cookieofficer_site_id();
        /* translators: %s: CookieOfficer project ID or site domain */
        WP_CLI::line($id !== '' ? sprintf(__('Connected · %s', 'cookieofficer'), $id) : __('Not connected to a CookieOfficer account', 'cookieofficer'));
        WP_CLI::line(cookieofficer_gcm_default_on() ? __('Google Consent Mode v2: on', 'cookieofficer') : __('Google Consent Mode v2: off', 'cookieofficer'));
    }

    /** Odlacza strone: wtyczka przestaje wstawiac skrypt. */
    public function disconnect() {
        update_option(COOKIEOFFICER_OPTION, '');
        WP_CLI::success(__('Not connected to a CookieOfficer account', 'cookieofficer'));
    }
}

// ── Ekran wtyczki: wlasna pozycja w menu z logo ──────────────────────────────
// Ikona to logo przerobione z obrysu na wypelnienie. WordPress koloruje ikony menu skryptem
// svg-painter, ktory podmienia TYLKO atrybut fill.
define('COOKIEOFFICER_MENU_ICON', 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NCA2NCI+PHBhdGggZmlsbD0iI2E3YWFhZCIgZmlsbC1ydWxlPSJub256ZXJvIiBkPSJNNDYuODIgMTAuMzRBMjYuMjUgMjYuMjUgMCAxIDAgNTcuMDEgMzkuOTZBMy4yNSAzLjI1IDAgMCAwIDUwLjgyIDM3Ljk5QTE5Ljc1IDE5Ljc1IDAgMSAxIDQzLjE1IDE1LjcwQTMuMjUgMy4yNSAwIDAgMCA0Ni44MiAxMC4zNFpNMTkuNzAgMzQuMzBMMjYuNzAgNDEuMzBBMy4yNSAzLjI1IDAgMCAwIDMxLjMwIDM2LjcwTDI0LjMwIDI5LjcwQTMuMjUgMy4yNSAwIDAgMCAxOS43MCAzNC4zMFpNMzEuNDcgNDEuMTJMNDMuNDcgMjcuMTJBMy4yNSAzLjI1IDAgMCAwIDM4LjUzIDIyLjg4TDI2LjUzIDM2Ljg4QTMuMjUgMy4yNSAwIDAgMCAzMS40NyA0MS4xMloiLz48L3N2Zz4=');

/** Adres strony ustawien wtyczki. */
function cookieofficer_settings_url() {
    return admin_url('admin.php?page=cookieofficer');
}

add_action('admin_menu', function () {
    add_menu_page('CookieOfficer', 'CookieOfficer', 'manage_options', 'cookieofficer', 'cookieofficer_render_settings', COOKIEOFFICER_MENU_ICON, 81);
    // Link w Ustawieniach: adres zamiast slugu, wiec WordPress nie rejestruje drugiej strony.
    add_submenu_page('options-general.php', 'CookieOfficer', 'CookieOfficer', 'manage_options', 'admin.php?page=cookieofficer');
});

// Style i skrypt ekranu tylko na naszej stronie.
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'toplevel_page_cookieofficer') { return; }
    wp_enqueue_style('cookieofficer-admin', plugins_url('assets/admin.css', __FILE__), array(), COOKIEOFFICER_VERSION);
    wp_enqueue_script('cookieofficer-admin', plugins_url('assets/admin.js', __FILE__), array(), COOKIEOFFICER_VERSION, true);
});

// ── Przypomnienie o niepodlaczonej stronie ───────────────────────────────────
// Na kazdej stronie panelu poza ekranem wtyczki (tam bylby powtorzeniem), z krzyzykiem.
// Zamkniecie zapamietujemy per uzytkownik; po rozlaczeniu projektu przypomnienie wraca.
define('COOKIEOFFICER_NOTICE_META', 'cookieofficer_notice_dismissed');

function cookieofficer_show_notice($hook = '') {
    if (!current_user_can('manage_options') || cookieofficer_site_id() !== '' || is_network_admin()) { return false; }
    if ($hook === 'toplevel_page_cookieofficer') { return false; }
    return get_user_meta(get_current_user_id(), COOKIEOFFICER_NOTICE_META, true) !== '1';
}

add_action('admin_enqueue_scripts', function ($hook) {
    if (!cookieofficer_show_notice($hook)) { return; }
    wp_enqueue_style('cookieofficer-notice', plugins_url('assets/notice.css', __FILE__), array(), COOKIEOFFICER_VERSION);
    wp_enqueue_script('cookieofficer-notice', plugins_url('assets/notice.js', __FILE__), array(), COOKIEOFFICER_VERSION, true);
});

add_action('wp_ajax_cookieofficer_dismiss_notice', function () {
    check_ajax_referer('cookieofficer_dismiss');
    if (!current_user_can('manage_options')) { wp_send_json_error(null, 403); }
    update_user_meta(get_current_user_id(), COOKIEOFFICER_NOTICE_META, '1');
    wp_send_json_success();
});

// Rozlaczenie projektu: przypomnienie znow dla wszystkich, bo baner przestal dzialac.
add_action('update_option_' . COOKIEOFFICER_OPTION, function ($stare, $nowe) {
    if (!is_string($nowe) || $nowe === '') { delete_metadata('user', 0, COOKIEOFFICER_NOTICE_META, '', true); }
}, 10, 2);

// Dwie grupy ustawien. options.php zapisuje WSZYSTKIE opcje grupy, a brakujace pole
// wyboru traktuje jak odznaczone. Gdyby ID i przelaczniki byly w jednej grupie,
// formularz podlaczenia (bez przelacznikow) wylaczalby je przy kazdym zapisie ID.
add_action('admin_init', function () {
    register_setting('cookieofficer', COOKIEOFFICER_OPTION, array(
        'type' => 'string',
        'sanitize_callback' => 'cookieofficer_sanitize_site_id',
        'default' => '',
    ));
    $flagi = array(COOKIEOFFICER_GCM_OPTION => '1', COOKIEOFFICER_CACHE_OPTION => '1', COOKIEOFFICER_HIDE_ADMIN_OPTION => '0', COOKIEOFFICER_LANG_OPTION => '1');
    foreach ($flagi as $opcja => $domyslnie) {
        register_setting('cookieofficer_settings', $opcja, array(
            'type' => 'string',
            'sanitize_callback' => 'cookieofficer_sanitize_flag',
            'default' => $domyslnie,
        ));
    }
    register_setting('cookieofficer_settings', COOKIEOFFICER_GCM_SIGNALS_OPTION, array(
        'type' => 'array',
        'sanitize_callback' => 'cookieofficer_sanitize_gcm_signals',
        'default' => array(),
    ));
});

// Zmiana projektu uniewaznia wynik ostatniego sprawdzenia instalacji.
add_action('update_option_' . COOKIEOFFICER_OPTION, function () { delete_option(COOKIEOFFICER_CHECK_OPTION); });

/** Znaczniki HTML, ktore wolno wypisac na ekranie wtyczki (linki z ikona, logo, kod). */
function cookieofficer_allowed_html() {
    $svg = array('width' => true, 'height' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'aria-hidden' => true, 'focusable' => true);
    return array(
        'a' => array('class' => true, 'href' => true, 'target' => true, 'rel' => true, 'title' => true),
        'span' => array('class' => true, 'aria-hidden' => true),
        'code' => array('class' => true),
        'svg' => $svg,
        'path' => array('d' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'fill' => true),
    );
}

/** Logo CookieOfficer (znak z panelu, brand.tsx) w kolorze marki. */
function cookieofficer_logo_svg($size = 28) {
    return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 64 64" fill="none" aria-hidden="true" focusable="false">'
        . '<path d="M45 13 A23 23 0 1 0 54 39" stroke="#2540C8" stroke-width="6.5" stroke-linecap="round"/>'
        . '<path d="M22 32l7 7 12-14" stroke="#2540C8" stroke-width="6.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

/** Znak w kafelku stanu: zielony ptaszek albo czerwony krzyzyk. */
function cookieofficer_mark_svg($ok) {
    return $ok
        ? '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#1E9E58" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M4 12.5l5 5 11-12"/></svg>'
        : '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#D92D20" stroke-width="3.2" stroke-linecap="round" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>';
}

/** Strzalka „otwiera sie na zewnatrz" z makiety. */
function cookieofficer_arrow_svg($color) {
    return '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="' . esc_attr($color) . '" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7 17L17 7"/><path d="M8 7h9v9"/></svg>';
}

/** Adresy zewnetrzne. utm_source mowi panelowi i landingowi, ze ruch przyszedl z wtyczki. */
function cookieofficer_links() {
    $utm = 'utm_source=wordpress&utm_medium=plugin';
    $pl = cookieofficer_is_pl();
    $site = $pl ? 'https://cookieofficer.pl/' : 'https://cookieofficer.com/';
    return array(
        'register' => 'https://app.cookieofficer.com/register?' . $utm,
        'panel' => 'https://app.cookieofficer.com/',
        'install' => 'https://app.cookieofficer.com/dashboard/install',
        'banner' => 'https://app.cookieofficer.com/dashboard/banner',
        'decl_help' => $site . ($pl ? 'pomoc/deklaracja-cookies/deklaracja-cookies-na-stronie' : 'help/cookie-declaration/cookie-declaration-on-your-website') . '?' . $utm,
        'id_help' => $site . ($pl ? 'pomoc/implementacja/identyfikator-projektu' : 'help/implementation/project-id') . '?' . $utm,
        'partner' => $site . ($pl ? 'partnerzy' : 'partners') . '?' . $utm,
        'docs' => $site . ($pl ? 'pomoc/implementacja/wdrozenie-cookieofficer-wordpress' : 'help/implementation/setting-up-cookieofficer-on-wordpress') . '?' . $utm,
        'help' => $site . ($pl ? 'kontakt' : 'contact') . '?' . $utm,
        // Ta sama strona kontaktu co „Pomoc"; utm_content odroznia link z opiniami w statystykach.
        'feedback' => $site . ($pl ? 'kontakt' : 'contact') . '?' . $utm . '&utm_content=feedback',
        'debug' => add_query_arg('co_debug', '1', home_url('/')),
    );
}

/** Link zewnetrzny w nowej karcie, z informacja dla czytnikow ekranu. Wynik przez wp_kses. */
function cookieofficer_external_link($url, $label, $class, $arrow = '', $title = '') {
    return '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer"'
        . ($title !== '' ? ' title="' . esc_attr($title) . '"' : '') . '>'
        . esc_html($label)
        . ($arrow !== '' ? ' ' . cookieofficer_arrow_svg($arrow) : '')
        . '<span class="screen-reader-text"> ' . esc_html__('(opens in a new tab)', 'cookieofficer') . '</span></a>';
}

/** Wypisuje gotowy fragment HTML z listy dozwolonych znacznikow. */
function cookieofficer_echo_html($html) {
    echo wp_kses($html, cookieofficer_allowed_html());
}

// Cudze komunikaty (aktualizacje, inne wtyczki) chowamy na NASZEJ stronie, tak jak robia
// Cookiebot i CookieYes. Nasze komunikaty zapisu rysujemy sami w cookieofficer_render_settings().
add_action('in_admin_header', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && $screen->id === 'toplevel_page_cookieofficer') {
        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
    }
}, 1000);

function cookieofficer_render_settings() {
    if (!current_user_can('manage_options')) { return; }
    $id = cookieofficer_site_id();
    $links = cookieofficer_links();
    // Parametry widoku z adresu (tylko odczyt, bez zmian w danych, wiec bez nonce).
    $tab_param = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $bledy = get_settings_errors();
    $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $back = cookieofficer_settings_url();
    $connected = $id !== '';
    $tab = ($connected && $tab_param === 'ustawienia') ? 'ustawienia' : 'przeglad';
    ?>
    <div class="wrap co-wrap">
        <div class="co-shell">
            <div class="co-top">
                <span class="co-brand"><?php cookieofficer_echo_html(cookieofficer_logo_svg()); ?><span class="co-wordmark">Cookie<span class="co-wm-officer">Officer</span></span></span>
                <?php if ($id !== '') : ?>
                    <span class="co-badge co-badge--on"><?php
                        /* translators: %s: CookieOfficer project ID or site domain */
                        echo esc_html(sprintf(__('Connected · %s', 'cookieofficer'), $host));
                    ?></span>
                <?php else : ?>
                    <span class="co-badge"><?php echo esc_html__('Not connected to a CookieOfficer account', 'cookieofficer'); ?></span>
                <?php endif; ?>
                <span class="co-top-links">
                    <?php cookieofficer_echo_html(cookieofficer_external_link($links['partner'], __('Partner program', 'cookieofficer'), 'co-link-btn co-link-btn--soft', '#2540C8', __('Are you an agency, software house or freelancer? Earn up to 40% on every project.', 'cookieofficer'))); ?>
                    <?php cookieofficer_echo_html(cookieofficer_external_link($links['panel'], __('Open the CookieOfficer panel', 'cookieofficer'), 'co-link-btn', '#0E1220')); ?>
                </span>
            </div>

            <?php if ($connected) : ?>
                <h1 class="screen-reader-text">CookieOfficer</h1>
                <nav class="co-tabs" aria-label="CookieOfficer">
                    <a class="co-tab<?php echo $tab === 'przeglad' ? ' is-active' : ''; ?>" href="<?php echo esc_url($back); ?>"<?php echo $tab === 'przeglad' ? ' aria-current="page"' : ''; ?>><?php echo esc_html__('Overview', 'cookieofficer'); ?></a>
                    <a class="co-tab<?php echo $tab === 'ustawienia' ? ' is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'ustawienia', $back)); ?>"<?php echo $tab === 'ustawienia' ? ' aria-current="page"' : ''; ?>><?php echo esc_html__('Settings', 'cookieofficer'); ?></a>
                </nav>
            <?php endif; ?>
            <hr class="wp-header-end" />

            <div class="co-body">
                <?php
                // Komunikaty zapisu rysujemy sami, w stylu ekranu. Domyslna ramka WordPressa
                // (class="notice") jest przenoszona skryptem WordPressa pod pierwszy naglowek
                // na stronie. Strona jest poza Ustawieniami, wiec WordPress i tak ich nie drukuje.
                foreach ($bledy as $blad) {
                    $ok = in_array($blad['type'], array('success', 'updated'), true);
                    echo '<div class="co-alert ' . esc_attr($ok ? 'co-alert--ok' : 'co-alert--bad') . '" role="' . esc_attr($ok ? 'status' : 'alert') . '">' . esc_html(wp_strip_all_tags($blad['message'])) . '</div>';
                }
                ?>

                <?php if (!$connected) : ?>
                    <?php
                    // Dwie sciezki: nowe konto (dwa kroki) albo istniejace (sam krok z identyfikatorem).
                    // Przelacza je CSS na zaznaczonym polu radio.
                    ?>
                    <div>
                        <h1><?php echo esc_html__('Add the cookie banner to your site', 'cookieofficer'); ?></h1>
                        <p class="co-lead"><?php echo esc_html__('Setup will take you only a few minutes.', 'cookieofficer'); ?></p>
                    </div>
                    <div>
                        <input type="radio" name="co-path" id="co-path-new" class="co-radio" checked="checked" />
                        <input type="radio" name="co-path" id="co-path-have" class="co-radio" />
                        <div class="co-paths">
                            <label for="co-path-new" class="co-path co-path--new"><span class="co-dotradio" aria-hidden="true"></span><span><strong><?php echo esc_html__('Create a new account', 'cookieofficer'); ?></strong><small><?php echo esc_html__('New site or new client', 'cookieofficer'); ?></small></span></label>
                            <label for="co-path-have" class="co-path co-path--have"><span class="co-dotradio" aria-hidden="true"></span><span><strong><?php echo esc_html__('I already have an account', 'cookieofficer'); ?></strong><small><?php echo esc_html__('The project for this site is already in the panel', 'cookieofficer'); ?></small></span></label>
                        </div>
                        <div class="co-steps co-steps--gap">
                            <div class="co-box co-stepcard co-stepcard--1">
                                <span class="co-num" aria-hidden="true">1</span>
                                <div>
                                    <div class="co-kicker"><?php
                                        /* translators: 1: step number, 2: number of steps */
                                        echo esc_html(sprintf(__('Step %1$d of %2$d', 'cookieofficer'), 1, 2));
                                    ?></div>
                                    <h2><?php echo esc_html__('Create a CookieOfficer account', 'cookieofficer'); ?></h2>
                                    <p class="co-text"><?php
                                        echo wp_kses(
                                            sprintf(
                                                /* translators: %s: domain of this site */
                                                esc_html__('Create a CookieOfficer project for: %s. A free plan is available.', 'cookieofficer'),
                                                '<span class="co-host">' . esc_html($host) . '</span>'
                                            ),
                                            array('span' => array('class' => true))
                                        );
                                    ?></p>
                                    <?php cookieofficer_echo_html(cookieofficer_external_link($links['register'], __('Create account', 'cookieofficer'), 'co-btn co-btn--start', '#fff')); ?>
                                </div>
                            </div>
                            <div class="co-box co-stepcard co-stepcard--2">
                                <span class="co-num" aria-hidden="true"><span class="co-on-new">2</span><span class="co-on-have">1</span></span>
                                <div>
                                    <div class="co-kicker co-on-new"><?php
                                        /* translators: 1: step number, 2: number of steps */
                                        echo esc_html(sprintf(__('Step %1$d of %2$d', 'cookieofficer'), 2, 2));
                                    ?></div>
                                    <h2><label for="cookieofficer_site_id"><?php echo esc_html__('Paste your project ID', 'cookieofficer'); ?></label></h2>
                                    <form method="post" action="options.php">
                                        <?php settings_fields('cookieofficer'); ?>
                                        <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr($back); ?>" />
                                        <div class="co-row">
                                            <input name="<?php echo esc_attr(COOKIEOFFICER_OPTION); ?>" id="cookieofficer_site_id" type="text"
                                                   value="<?php echo esc_attr($id); ?>" placeholder="co-1a2b3c4d5e6f7g8h9i0j" spellcheck="false" autocomplete="off" />
                                            <button type="submit" class="co-btn"><?php echo esc_html__('Connect', 'cookieofficer'); ?></button>
                                        </div>
                                        <p class="co-help"><?php
                                            // Link do strony Instalacja w panelu (bez UTM, jak kazdy link do panelu) i do artykulu pomocy.
                                            cookieofficer_echo_html(
                                                sprintf(
                                                    /* translators: %s: link to the Installation page of the CookieOfficer panel */
                                                    esc_html__('You will find it in the panel, on the %s page.', 'cookieofficer'),
                                                    cookieofficer_external_link($links['install'], __('Installation', 'cookieofficer'), '')
                                                ) . ' ' . cookieofficer_external_link($links['id_help'], __('How to find the project ID', 'cookieofficer'), '')
                                            );
                                        ?></p>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php elseif ($tab === 'przeglad') : ?>
                    <?php $spr = get_option(COOKIEOFFICER_CHECK_OPTION); $spr = (is_array($spr) && isset($spr['time'], $spr['error'], $spr['items']) && is_array($spr['items'])) ? $spr : null; ?>
                    <div class="co-split">
                        <div class="co-box co-status">
                            <div class="co-box-head">
                                <h2 class="co-section"><?php echo esc_html__('Setup status', 'cookieofficer'); ?></h2>
                                <?php if ($spr) : ?>
                                    <span class="co-when"><?php
                                        /* translators: %s: time since the last check, for example "5 minutes" */
                                        echo esc_html(sprintf(__('Checked %s ago', 'cookieofficer'), human_time_diff((int) $spr['time'])));
                                    ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="co-list">
                                <?php if (!$spr) : ?>
                                    <div class="co-item"><div class="co-item-sub co-item-sub--lead"><?php echo esc_html__('Our scanner will check your site and assess whether the tool is set up correctly.', 'cookieofficer'); ?></div></div>
                                <?php elseif ($spr['error'] !== '') : ?>
                                    <div class="co-item"><span class="co-tick co-tick--bad" aria-hidden="true"><?php cookieofficer_echo_html(cookieofficer_mark_svg(false)); ?></span><div class="co-item-sub co-item-sub--lead"><?php
                                        if (!empty($spr['ssl'])) {
                                            echo esc_html__('Could not load the site: the SSL certificate is invalid. Check it with your hosting company.', 'cookieofficer');
                                        } elseif (!empty($spr['server'])) {
                                            /* translators: %s: HTTP status, for example "HTTP 503" */
                                            echo esc_html(sprintf(__('A server error occurred on the site (%s). Check that maintenance mode is not turned on and try again.', 'cookieofficer'), $spr['error']));
                                        } else {
                                            /* translators: %s: technical reason, for example an HTTP status */
                                            echo esc_html(sprintf(__('Could not load the site (%s). Check that the site is not protected by a password or a firewall.', 'cookieofficer'), $spr['error']));
                                        }
                                    ?></div></div>
                                <?php else : ?>
                                    <?php foreach ($spr['items'] as $it) : $t = cookieofficer_check_texts($it['key']); ?>
                                        <div class="co-item">
                                            <span class="co-tick<?php echo $it['ok'] ? '' : ' co-tick--bad'; ?>" aria-hidden="true"><?php cookieofficer_echo_html(cookieofficer_mark_svg((bool) $it['ok'])); ?></span>
                                            <div>
                                                <div class="co-item-title"><?php echo esc_html($t[0]); ?></div>
                                                <div class="co-item-sub"><?php
                                                    $opis = $it['ok'] ? $t[1] : $t[2];
                                                    if ($it['key'] === 'first' && !$it['ok']) { $opis = sprintf($opis, !empty($it['extra']) ? ' (' . $it['extra'] . ')' : ''); }
                                                    echo esc_html($opis);
                                                ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="co-check-form">
                                <input type="hidden" name="action" value="cookieofficer_check" />
                                <?php wp_nonce_field('cookieofficer_check'); ?>
                                <button type="submit" class="co-btn"><?php echo esc_html($spr ? __('Check the setup again', 'cookieofficer') : __('Check the setup', 'cookieofficer')); ?></button>
                            </form>
                        </div>
                        <div class="co-stack">
                            <div class="co-soft">
                                <div class="co-soft-title"><?php echo esc_html__('Banner look and texts', 'cookieofficer'); ?></div>
                                <p><?php echo esc_html__('You edit these elements in the CookieOfficer panel.', 'cookieofficer'); ?></p>
                                <?php cookieofficer_echo_html(cookieofficer_external_link($links['banner'], __('Go to the panel', 'cookieofficer') . ' →', '')); ?>
                            </div>
                            <div class="co-box co-embed">
                                <h2 class="co-section"><?php echo esc_html__('Additional elements', 'cookieofficer'); ?></h2>
                                <div class="co-list">
                                    <div class="co-item co-item--col">
                                        <div class="co-item-title"><?php echo esc_html__('Cookie declaration', 'cookieofficer'); ?></div>
                                        <code class="co-chip">[cookieofficer_declaration]</code>
                                        <div class="co-item-sub"><?php echo esc_html__('Add it on your privacy policy page or in a Shortcode block. The cookie table is filled in by the scan.', 'cookieofficer'); ?> <?php cookieofficer_echo_html(cookieofficer_external_link($links['decl_help'], __('How the cookie declaration works', 'cookieofficer'), '')); ?></div>
                                    </div>
                                    <div class="co-item co-item--col">
                                        <div class="co-item-title"><?php echo esc_html__('Cookie settings link', 'cookieofficer'); ?></div>
                                        <code class="co-chip">[cookieofficer_settings]</code>
                                        <div class="co-item-sub"><?php
                                            echo wp_kses(
                                                sprintf(
                                                    /* translators: %s: menu link address */
                                                    esc_html__('Add a custom link with the address %s on your site.', 'cookieofficer'),
                                                    '<code>' . esc_html(COOKIEOFFICER_MENU_ANCHOR) . '</code>'
                                                ),
                                                array('code' => array())
                                            );
                                        ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php else : ?>
                    <?php
                    $site_kit = cookieofficer_site_kit_consent_mode();
                    $przelaczniki = array(
                        array(COOKIEOFFICER_GCM_OPTION, cookieofficer_gcm_default_on(), 'Google Consent Mode v2', $site_kit
                            ? __('Google Consent Mode is enabled in Site Kit, so the code with the default consent state (default) is already on the site.', 'cookieofficer')
                            : __('A Google Consent Mode code with the default consent state (default) will be added to the site. Turn this off if this code is already added in another plugin, in your theme or in GTM.', 'cookieofficer')),
                        array(COOKIEOFFICER_CACHE_OPTION, cookieofficer_flag(COOKIEOFFICER_CACHE_OPTION, '1'), __('Cache exclusions', 'cookieofficer'), __('Exclusions for the CookieOfficer script will be added in WP Rocket, LiteSpeed Cache, Autoptimize and SiteGround Optimizer, so the banner will not be displayed with a delay.', 'cookieofficer')),
                        array(COOKIEOFFICER_HIDE_ADMIN_OPTION, cookieofficer_flag(COOKIEOFFICER_HIDE_ADMIN_OPTION, '0'), __('Hide the banner for logged-in administrators', 'cookieofficer'), __('CookieOfficer will not be displayed for logged-in administrators.', 'cookieofficer')),
                        array(COOKIEOFFICER_LANG_OPTION, cookieofficer_flag(COOKIEOFFICER_LANG_OPTION, '1'), __('WPML / Polylang sync', 'cookieofficer'), __('Banner texts will match the page language, as long as that language has been added to the project in the CookieOfficer panel.', 'cookieofficer')),
                    );
                    ?>
                    <div class="co-settings">
                        <h2 class="co-h2"><?php echo esc_html__('Settings', 'cookieofficer'); ?></h2>
                        <label class="co-label" for="cookieofficer_site_id"><?php echo esc_html__('Project ID', 'cookieofficer'); ?></label>
                        <div class="co-keyrow">
                            <?php // Zmiana ID od razu tutaj: wpisz nowe ID (albo wklej kod z panelu) i kliknij „Zmien". ?>
                            <form method="post" action="options.php" class="co-keyform">
                                <?php settings_fields('cookieofficer'); ?>
                                <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr(add_query_arg('tab', 'ustawienia', $back)); ?>" />
                                <input name="<?php echo esc_attr(COOKIEOFFICER_OPTION); ?>" id="cookieofficer_site_id" type="text" class="co-key" value="<?php echo esc_attr($id); ?>" spellcheck="false" autocomplete="off" />
                                <button type="submit" class="co-link-btn"><?php echo esc_html__('Change', 'cookieofficer'); ?></button>
                            </form>
                            <form method="post" action="options.php" data-co-confirm="<?php echo esc_attr__('Are you sure? The cookie banner will not be added to your site.', 'cookieofficer'); ?>">
                                <?php settings_fields('cookieofficer'); ?>
                                <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr($back); ?>" />
                                <input type="hidden" name="<?php echo esc_attr(COOKIEOFFICER_OPTION); ?>" value="" />
                                <input type="hidden" name="cookieofficer_disconnect" value="1" />
                                <button type="submit" class="co-link-btn co-link-btn--danger"><?php echo esc_html__('Disconnect', 'cookieofficer'); ?></button>
                            </form>
                        </div>
                        <form method="post" action="options.php">
                            <?php settings_fields('cookieofficer_settings'); ?>
                            <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr(add_query_arg('tab', 'ustawienia', $back)); ?>" />
                            <div class="co-rows">
                                <?php foreach ($przelaczniki as $pr) : ?>
                                    <div class="co-row-set">
                                        <div class="co-toggle-text">
                                            <?php if ($pr[0] === COOKIEOFFICER_GCM_OPTION && $site_kit) : ?>
                                                <div class="co-item-title"><?php echo esc_html($pr[2]); ?></div>
                                            <?php else : ?>
                                                <label class="co-item-title" for="<?php echo esc_attr($pr[0]); ?>"><?php echo esc_html($pr[2]); ?></label>
                                            <?php endif; ?>
                                            <div class="co-toggle-desc"><?php echo esc_html($pr[3]); ?></div>
                                        </div>
                                        <?php if ($pr[0] === COOKIEOFFICER_GCM_OPTION && $site_kit) : ?>
                                            <?php // Przy Site Kit tylko informacja. Ukryte pole trzyma zapisany stan na wypadek wylaczenia Consent Mode w Site Kit. ?>
                                            <input name="<?php echo esc_attr($pr[0]); ?>" type="hidden" value="<?php echo $pr[1] ? '1' : '0'; ?>" />
                                        <?php else : ?>
                                            <input name="<?php echo esc_attr($pr[0]); ?>" id="<?php echo esc_attr($pr[0]); ?>" type="checkbox" value="1" <?php checked($pr[1]); ?> class="co-switch" role="switch" />
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($pr[0] === COOKIEOFFICER_GCM_OPTION && !$site_kit) : ?>
                                        <?php
                                        // Opcje zaawansowane: stan domyslny kazdego sygnalu i wait_for_update.
                                        // Zwiniete; pola w zamknietym <details> i tak ida z formularzem.
                                        $sygnaly = cookieofficer_gcm_signals();
                                        $pole = COOKIEOFFICER_GCM_SIGNALS_OPTION;
                                        ?>
                                        <details class="co-adv">
                                            <summary><?php echo esc_html__('Advanced options', 'cookieofficer'); ?></summary>
                                            <div class="co-adv-grid">
                                                <?php foreach (cookieofficer_gcm_signal_names() as $s) : ?>
                                                    <label class="co-adv-label" for="<?php echo esc_attr('co_gcm_' . $s); ?>"><code><?php echo esc_html($s); ?></code></label>
                                                    <select name="<?php echo esc_attr($pole . '[' . $s . ']'); ?>" id="<?php echo esc_attr('co_gcm_' . $s); ?>" class="co-adv-input">
                                                        <option value="denied" <?php selected($sygnaly[$s], 'denied'); ?>>denied</option>
                                                        <option value="granted" <?php selected($sygnaly[$s], 'granted'); ?>>granted</option>
                                                    </select>
                                                <?php endforeach; ?>
                                                <label class="co-adv-label" for="co_gcm_wait_for_update"><code>wait_for_update</code> (ms)</label>
                                                <input name="<?php echo esc_attr($pole . '[wait_for_update]'); ?>" id="co_gcm_wait_for_update" type="number" min="100" step="100" class="co-adv-input" value="<?php echo esc_attr((string) $sygnaly['wait_for_update']); ?>" />
                                            </div>
                                        </details>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <div class="co-row-set">
                                    <div class="co-toggle-text">
                                        <div class="co-item-title"><?php echo esc_html__('Debug mode', 'cookieofficer'); ?></div>
                                        <div class="co-toggle-desc"><?php echo esc_html__('Opens the site with the ?co_debug=1 parameter. With this setting, you can see how the tool works in the browser console.', 'cookieofficer'); ?></div>
                                    </div>
                                    <?php cookieofficer_echo_html(cookieofficer_external_link($links['debug'], __('Open the site', 'cookieofficer'), 'co-link-btn co-row-btn', '#0E1220')); ?>
                                </div>
                            </div>
                            <p class="co-save"><button type="submit" class="co-btn"><?php echo esc_html__('Save changes', 'cookieofficer'); ?></button></p>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="co-foot"><?php echo esc_html__('CookieOfficer by DataWolves', 'cookieofficer'); ?> · <?php cookieofficer_echo_html(cookieofficer_external_link($links['docs'], __('Documentation', 'cookieofficer'), '')); ?> · <?php cookieofficer_echo_html(cookieofficer_external_link($links['help'], __('Help', 'cookieofficer'), '')); ?> · <?php cookieofficer_echo_html(cookieofficer_external_link($links['feedback'], __('Help us improve the plugin', 'cookieofficer'), '')); ?></div>
    </div>
    <?php
}

// Link „Ustawienia" na liscie wtyczek.
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="' . esc_url(cookieofficer_settings_url()) . '">' . esc_html__('Settings', 'cookieofficer') . '</a>');
    return $links;
});

// Przypomnienie o brakujacym ID - tylko na liscie wtyczek, nie w calym adminie.
add_action('admin_notices', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!cookieofficer_show_notice($screen ? $screen->id : '')) { return; }
    // Zostaje klasa notice-warning (zolty pasek z lewej, znany administratorom); logo i przycisk dochodza z notice.css.
    // is-dismissible: krzyzyk dodaje WordPress, zapis zamkniecia robi notice.js.
    echo '<div class="notice notice-warning is-dismissible co-notice" data-nonce="' . esc_attr(wp_create_nonce('cookieofficer_dismiss')) . '"><span class="co-notice-logo">';
    cookieofficer_echo_html(cookieofficer_logo_svg(28));
    echo '</span><p class="co-notice-text">' . esc_html__('CookieOfficer: your cookie banner is not active on the site.', 'cookieofficer') . '</p>'
        . '<a class="co-notice-btn" href="' . esc_url(cookieofficer_settings_url()) . '">' . esc_html__('Go to settings', 'cookieofficer') . '</a></div>';
});
