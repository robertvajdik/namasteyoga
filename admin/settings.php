<?php
declare(strict_types=1);

require __DIR__ . '/_layout.php';
require_once __DIR__ . '/../src/sitemap.php';

$fields = [
    'notice' => [
        'title' => 'Oznámení na webu (volno, dovolená)',
        'items' => [
            'notice_text' => [
                'label'     => 'Text oznámení',
                'type'      => 'textarea',
                'rows'      => 2,
                'maxlength' => 500,
                'hint'      => 'Zobrazí se v červeném pruhu úplně nahoře na všech stránkách webu. Např. „Vánoční volno 23. 12. 2026 – 1. 1. 2027". Nechte prázdné pro vypnutí.',
            ],
            'notice_from' => [
                'label' => 'Zobrazovat od',
                'type'  => 'date',
                'hint'  => 'Volitelné. Prázdné = zobrazovat hned.',
            ],
            'notice_until' => [
                'label' => 'Zobrazovat do (včetně)',
                'type'  => 'date',
                'hint'  => 'Volitelné. Po tomto dni se oznámení automaticky skryje. Prázdné = bez omezení.',
            ],
        ],
    ],
    'effects' => [
        'title' => 'Efekty na webu',
        'items' => [
            'snow_enabled' => [
                'label'   => 'Padající sníh',
                'type'    => 'select',
                'options' => ['0' => 'Vypnuto', '1' => 'Zapnuto'],
                'hint'    => 'Zobrazí padající vločky na všech stránkách webu. Návštěvníkům, kteří mají v zařízení omezené animace, se sníh nezobrazí.',
            ],
        ],
    ],
    'branding' => [
        'title' => 'Značka',
        'items' => [
            'site_name' => ['label' => 'Název studia', 'type' => 'text'],
            'site_url'  => ['label' => 'Veřejná URL webu', 'type' => 'url', 'hint' => 'Např. https://namasteyoga.cz – používá se pro sitemap.xml. Pokud je prázdné, odvodí se z aktuálního požadavku.'],
        ],
    ],
    'seo' => [
        'title' => 'SEO – výchozí meta tagy',
        'items' => [
            'meta_description' => ['label' => 'Výchozí meta description', 'type' => 'textarea', 'hint' => 'Použije se jako výchozí popis stránek pro vyhledávače a sociální sítě (doporučeno 140–160 znaků). Jednotlivé stránky mohou mít svůj vlastní popis.'],
            'meta_keywords'    => ['label' => 'Meta keywords (volitelné)', 'type' => 'text', 'hint' => 'Čárkami oddělená klíčová slova. Většina vyhledávačů dnes ignoruje, ponechte prázdné pokud nepotřebujete.'],
            'og_image'         => ['label' => 'OG image – URL nebo cesta', 'type' => 'text', 'hint' => 'Náhledový obrázek pro sdílení na sociálních sítích (doporučeno 1200×630 px). Např. „assets/namasteyoga.cz_og.jpg" nebo absolutní URL.'],
        ],
    ],
    'contacts' => [
        'title' => 'Kontakty',
        'items' => [
            'phone'   => ['label' => 'Telefon',              'type' => 'text',     'hint' => 'Např. +420 775 607 710'],
            'email'   => ['label' => 'E-mail',               'type' => 'email'],
            'address' => ['label' => 'Adresa (jeden řádek)', 'type' => 'text'],
            'opening' => ['label' => 'Otvírací doba (text)', 'type' => 'text'],
        ],
    ],
    'social' => [
        'title' => 'Sociální sítě',
        'items' => [
            'facebook_url'  => ['label' => 'Facebook URL',  'type' => 'url'],
            'instagram_url' => ['label' => 'Instagram URL', 'type' => 'url'],
            'youtube_url'   => ['label' => 'YouTube URL',   'type' => 'url'],
        ],
    ],
    'map' => [
        'title' => 'Mapa',
        'items' => [
            'map_lat'  => ['label' => 'Zeměpisná šířka (lat)',  'type' => 'text', 'hint' => 'Např. 49.0255'],
            'map_lon'  => ['label' => 'Zeměpisná délka (lon)',  'type' => 'text', 'hint' => 'Např. 17.6512'],
            'map_zoom' => ['label' => 'Zoom (10–19)',            'type' => 'number'],
        ],
    ],
    'analytics' => [
        'title' => 'Analytika',
        'items' => [
            'ga_id' => ['label' => 'Google Analytics – Measurement ID', 'type' => 'text', 'hint' => 'Formát G-XXXXXXX. Nechte prázdné pro vypnutí.'],
        ],
    ],
    'recaptcha' => [
        'title' => 'reCAPTCHA v3',
        'items' => [
            'recaptcha_site'   => ['label' => 'Site key',   'type' => 'text', 'hint' => 'Vygenerujte na https://www.google.com/recaptcha/admin (v3).'],
            'recaptcha_secret' => ['label' => 'Secret key', 'type' => 'text', 'hint' => 'Ověření probíhá serverově. Nechte prázdné pro vypnutí.'],
        ],
    ],
    'mail' => [
        'title' => 'Odesílání e-mailů',
        'items' => [
            'mail_from'  => ['label' => 'Odesílatel (From:)',       'type' => 'email', 'hint' => 'Záložní hodnota. Přednost má nastavení v config.php (mail.from).'],
            'mail_admin' => ['label' => 'Adresa admina pro notifikace', 'type' => 'email', 'hint' => 'Záložní hodnota. Přednost má nastavení v config.php (mail.admin_notify). Sem chodí upozornění o nové registraci apod.'],
        ],
    ],
    'payments' => [
        'title' => 'Platba – dárkový poukaz',
        'items' => [
            'bank_account_number' => [
                'label' => 'Číslo účtu',
                'type'  => 'text',
                'hint'  => 'Např. 1234567890/0800 – zobrazí se u dárkového poukazu.',
            ],
            'bank_iban' => [
                'label' => 'IBAN',
                'type'  => 'text',
                'hint'  => 'Např. CZ6508000000001234567890. Používá se pro QR platbu (bez mezer).',
            ],
            'bank_holder' => [
                'label' => 'Jméno majitele účtu',
                'type'  => 'text',
                'hint'  => 'Zobrazí se pod platebními údaji. Nepovinné.',
            ],
            'voucher_validity_months' => [
                'label' => 'Platnost poukazu (měsíců)',
                'type'  => 'number',
                'min'   => 1,
                'hint'  => 'Zobrazí se pod platebními údaji. Výchozí 2 měsíce od data vystavení.',
            ],
        ],
    ],
    'credits' => [
        'title' => 'Kredit',
        'items' => [
            'credit_discount_kc' => [
                'label' => 'Sleva při platbě kreditem (Kč za lekci)',
                'type'  => 'number',
                'min'   => 0,
                'hint'  => 'O kolik Kč je lekce levnější při platbě kreditem. 0 = bez slevy. Výchozí 10 Kč.',
            ],
        ],
    ],
    'cenik_open' => [
        'title' => 'Ceník – otevřené lekce',
        'items' => [
            'cenik_open_1_eyebrow'  => ['label' => 'Karta 1 · badge',   'type' => 'text', 'hint' => 'Štítek nad názvem (např. „Jednorázově"). Nechte prázdné pro výchozí hodnotu z překladu.'],
            'cenik_open_1_title'    => ['label' => 'Karta 1 · název',   'type' => 'text', 'hint' => 'Např. „1 vstup".'],
            'cenik_open_1_amount'   => ['label' => 'Karta 1 · cena',    'type' => 'text', 'hint' => 'Např. „250 Kč".'],
            'cenik_open_1_desc'     => ['label' => 'Karta 1 · popis',   'type' => 'text'],

            'cenik_open_2_eyebrow'  => ['label' => 'Karta 2 · badge',   'type' => 'text', 'hint' => 'Např. „Doporučujeme".'],
            'cenik_open_2_title'    => ['label' => 'Karta 2 · název',   'type' => 'text', 'hint' => 'Např. „Permanentka 10×".'],
            'cenik_open_2_amount'   => ['label' => 'Karta 2 · cena',    'type' => 'text', 'hint' => 'Např. „2 200 Kč".'],
            'cenik_open_2_attempts' => ['label' => 'Karta 2 · počet vstupů', 'type' => 'text', 'hint' => 'Pro automatický výpočet ceny za lekci (cena ÷ počet vstupů). Pokud je vyplněno, nahradí popis.'],
            'cenik_open_2_desc'     => ['label' => 'Karta 2 · popis',   'type' => 'text', 'hint' => 'Použije se, pokud není vyplněn „počet vstupů".'],

            'cenik_open_3_eyebrow'  => ['label' => 'Karta 3 · badge',   'type' => 'text'],
            'cenik_open_3_title'    => ['label' => 'Karta 3 · název',   'type' => 'text'],
            'cenik_open_3_amount'   => ['label' => 'Karta 3 · cena',    'type' => 'text', 'hint' => 'Např. „4 000 Kč".'],
            'cenik_open_3_attempts' => ['label' => 'Karta 3 · počet vstupů', 'type' => 'text', 'hint' => 'Pro automatický výpočet ceny za lekci.'],
            'cenik_open_3_desc'     => ['label' => 'Karta 3 · popis',   'type' => 'text'],

            'cenik_open_4_eyebrow'  => ['label' => 'Karta 4 · badge',   'type' => 'text'],
            'cenik_open_4_title'    => ['label' => 'Karta 4 · název',   'type' => 'text'],
            'cenik_open_4_amount'   => ['label' => 'Karta 4 · cena',    'type' => 'text', 'hint' => 'Např. „160 Kč".'],
            'cenik_open_4_desc'     => ['label' => 'Karta 4 · popis',   'type' => 'text'],

            'cenik_open_5_eyebrow'  => ['label' => 'Karta 5 · badge',   'type' => 'text'],
            'cenik_open_5_title'    => ['label' => 'Karta 5 · název',   'type' => 'text', 'hint' => 'Např. „Fly jóga".'],
            'cenik_open_5_amount'   => ['label' => 'Karta 5 · cena',    'type' => 'text', 'hint' => 'Např. „350 Kč".'],
            'cenik_open_5_desc'     => ['label' => 'Karta 5 · popis',   'type' => 'text'],

            'cenik_open_6_eyebrow'  => ['label' => 'Karta 6 · badge',   'type' => 'text'],
            'cenik_open_6_title'    => ['label' => 'Karta 6 · název',   'type' => 'text', 'hint' => 'Např. „Wall jóga".'],
            'cenik_open_6_amount'   => ['label' => 'Karta 6 · cena',    'type' => 'text', 'hint' => 'Např. „300 Kč".'],
            'cenik_open_6_desc'     => ['label' => 'Karta 6 · popis',   'type' => 'text'],
        ],
    ],
    'cenik_massage' => [
        'title' => 'Ceník – masáže',
        'items' => [
            'cenik_massage_1_name'     => ['label' => 'Masáž 1 · název',    'type' => 'text', 'hint' => 'Pořadí odpovídá tabulce v ceníku. Nechte prázdné pro výchozí hodnotu z překladu.'],
            'cenik_massage_1_duration' => ['label' => 'Masáž 1 · trvání',   'type' => 'text', 'hint' => 'Např. „60 min".'],
            'cenik_massage_1_price'    => ['label' => 'Masáž 1 · cena',     'type' => 'text', 'hint' => 'Např. „850 Kč".'],

            'cenik_massage_2_name'     => ['label' => 'Masáž 2 · název',    'type' => 'text'],
            'cenik_massage_2_duration' => ['label' => 'Masáž 2 · trvání',   'type' => 'text'],
            'cenik_massage_2_price'    => ['label' => 'Masáž 2 · cena',     'type' => 'text'],

            'cenik_massage_3_name'     => ['label' => 'Masáž 3 · název',    'type' => 'text'],
            'cenik_massage_3_duration' => ['label' => 'Masáž 3 · trvání',   'type' => 'text'],
            'cenik_massage_3_price'    => ['label' => 'Masáž 3 · cena',     'type' => 'text'],

            'cenik_massage_4_name'     => ['label' => 'Masáž 4 · název',    'type' => 'text'],
            'cenik_massage_4_duration' => ['label' => 'Masáž 4 · trvání',   'type' => 'text'],
            'cenik_massage_4_price'    => ['label' => 'Masáž 4 · cena',     'type' => 'text'],

            'cenik_massage_5_name'     => ['label' => 'Masáž 5 · název',    'type' => 'text'],
            'cenik_massage_5_duration' => ['label' => 'Masáž 5 · trvání',   'type' => 'text'],
            'cenik_massage_5_price'    => ['label' => 'Masáž 5 · cena',     'type' => 'text'],
        ],
    ],
    'poukaz_variants' => [
        'title' => 'Ceník – dárkové poukazy (varianty)',
        'items' => [
            'poukaz_variant_1_price' => ['label' => 'Varianta 1 · cena', 'type' => 'text', 'hint' => 'HTML entity jsou povoleny (např. 1&amp;nbsp;500 Kč). Nechte prázdné pro výchozí hodnotu z překladu.'],
            'poukaz_variant_2_price' => ['label' => 'Varianta 2 · cena', 'type' => 'text'],
            'poukaz_variant_3_price' => ['label' => 'Varianta 3 · cena', 'type' => 'text'],
            'poukaz_variant_4_price' => ['label' => 'Varianta 4 · cena', 'type' => 'text', 'hint' => 'Volitelná částka – obvykle „? Kč".'],
        ],
    ],
    'individ_prices' => [
        'title' => 'Individuální lekce – ceny',
        'items' => [
            'individ_prices_1_title'  => ['label' => 'Karta 1 · název', 'type' => 'text', 'hint' => 'Zobrazí se v ceníku. Nechte prázdné pro výchozí hodnotu z překladu.'],
            'individ_prices_1_amount' => ['label' => 'Karta 1 · cena',  'type' => 'text'],
            'individ_prices_2_title'  => ['label' => 'Karta 2 · název', 'type' => 'text'],
            'individ_prices_2_amount' => ['label' => 'Karta 2 · cena',  'type' => 'text'],
            'individ_prices_3_title'  => ['label' => 'Karta 3 · název', 'type' => 'text'],
            'individ_prices_3_amount' => ['label' => 'Karta 3 · cena',  'type' => 'text'],
        ],
    ],
    'reminders' => [
        'title' => 'Připomínky lekcí',
        'items' => [
            'reminder_hours' => [
                'label' => 'Odeslat připomínku (hodin před lekcí)',
                'type'  => 'number',
                'min'   => 0,
                'hint'  => 'Např. 24 znamená den předem. Zadejte 0 pro vypnutí připomínek. Odesílá se pomocí cron úlohy volající cron/reminders.php.',
            ],
            'cron_key' => [
                'label' => 'Klíč pro cron (URL parametr ?key=)',
                'type'  => 'text',
                'hint'  => 'Vygenerujte si dlouhý náhodný řetězec. Cron pak volejte např. https://…/cron/reminders.php?key=váš-klíč. Nechte prázdné pro spouštění pouze z CLI.',
            ],
        ],
    ],
];

$flat = [];
foreach ($fields as $g) foreach ($g['items'] as $k => $v) $flat[$k] = $v;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'generate_sitemap') {
    ny_csrf_check($_POST['csrf'] ?? null);
    try {
        $path = ny_sitemap_write();
        ny_flash_set('ok', 'Sitemap byla vygenerována (' . count(ny_sitemap_urls()) . ' URL) do ' . basename($path) . '.');
    } catch (Throwable $e) {
        ny_flash_set('err', 'Sitemap se nepodařilo vygenerovat: ' . $e->getMessage());
    }
    ny_redirect('settings.php#sitemap');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'test_mail') {
    ny_csrf_check($_POST['csrf'] ?? null);
    $to = trim((string)($_POST['test_mail_to'] ?? ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        ny_flash_set('err', 'Zadejte platnou e-mailovou adresu pro test.');
    } else {
        $mailCfg  = ny_config()['mail'] ?? [];
        $siteName = ny_setting('site_name', 'Studio Namasté');
        $from     = trim((string)($mailCfg['from'] ?? '')) ?: (ny_setting('mail_from') ?: ny_setting('email'));
        $smtpHost = trim((string)($mailCfg['smtp_host'] ?? ''));
        $transport = $smtpHost !== ''
            ? 'SMTP (' . $smtpHost . ':' . (int)($mailCfg['smtp_port'] ?? 587) . ', ' . strtoupper((string)($mailCfg['smtp_secure'] ?? 'tls')) . ')'
            : 'PHP mail()';

        $body = "Toto je testovací e-mail ze systému " . $siteName . ".\n\n"
              . "Pokud jste jej dostali, konfigurace odesílání funguje správně.\n\n"
              . 'Odesláno:            ' . date('j. n. Y H:i') . "\n"
              . 'Odesílatel (From):   ' . $from . "\n"
              . 'Přenos:              ' . $transport . "\n"
              . 'Server:              ' . ($_SERVER['SERVER_NAME'] ?? gethostname() ?: 'n/a') . "\n";

        if (ny_mail($to, 'Testovací e-mail – ' . $siteName, $body)) {
            ny_flash_set('ok', 'Testovací e-mail byl odeslán na ' . $to . ' přes ' . $transport . '. Zkontrolujte prosím doručenou poštu i spam.');
        } else {
            ny_flash_set('err', 'E-mail se nepodařilo odeslat přes ' . $transport . '. Zkontrolujte „Odesílatel (From:)" a config.php (mail.smtp_*).');
        }
    }
    ny_redirect('settings.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ny_csrf_check($_POST['csrf'] ?? null);
    $values = [];
    foreach ($flat as $key => $meta) {
        $val = trim((string)($_POST[$key] ?? ''));
        if ($meta['type'] === 'email' && $val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
            ny_flash_set('err', 'Neplatný e-mail: ' . $meta['label']);
            ny_redirect('settings.php');
        }
        if ($meta['type'] === 'url' && $val !== '' && !filter_var($val, FILTER_VALIDATE_URL)) {
            ny_flash_set('err', 'Neplatný odkaz: ' . $meta['label']);
            ny_redirect('settings.php');
        }
        if ($key === 'ga_id' && $val !== '' && !preg_match('/^G-[A-Z0-9]+$/i', $val)) {
            ny_flash_set('err', 'GA Measurement ID musí být ve tvaru G-XXXXXXX.');
            ny_redirect('settings.php');
        }
        if ($meta['type'] === 'date' && $val !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
            ny_flash_set('err', 'Neplatné datum: ' . $meta['label']);
            ny_redirect('settings.php');
        }
        if ($meta['type'] === 'select' && !array_key_exists($val, $meta['options'])) {
            ny_flash_set('err', 'Neplatná hodnota: ' . $meta['label']);
            ny_redirect('settings.php');
        }
        $values[$key] = $val;
    }
    if ($values['notice_from'] !== '' && $values['notice_until'] !== '' && $values['notice_from'] > $values['notice_until']) {
        ny_flash_set('err', 'Oznámení: datum „od" musí být před datem „do".');
        ny_redirect('settings.php');
    }
    ny_settings_save($values);
    ny_flash_set('ok', 'Nastavení uloženo.');
    ny_redirect('settings.php');
}

$current = ny_settings_all(true);
$mapLat  = (float)($current['map_lat'] ?: 49.0255);
$mapLon  = (float)($current['map_lon'] ?: 17.6512);
$mapDelta = 0.008;

ny_admin_render_header('Nastavení webu', 'settings');
?>
<form method="post" class="admin-form">
    <input type="hidden" name="csrf" value="<?= e(ny_csrf_token()) ?>">

    <?php foreach ($fields as $g): ?>
        <div class="admin-card">
            <h2><?= e($g['title']) ?></h2>
            <div class="admin-form-row">
                <?php foreach ($g['items'] as $key => $meta): ?>
                    <label>
                        <?= e($meta['label']) ?>
                        <?php if (($meta['type'] ?? '') === 'textarea'): ?>
                            <textarea
                                name="<?= e($key) ?>"
                                rows="<?= (int)($meta['rows'] ?? 3) ?>"
                                maxlength="<?= (int)($meta['maxlength'] ?? 300) ?>"><?= e((string)($current[$key] ?? '')) ?></textarea>
                        <?php elseif (($meta['type'] ?? '') === 'select'): ?>
                            <select name="<?= e($key) ?>">
                                <?php foreach ($meta['options'] as $optVal => $optLabel): ?>
                                    <option value="<?= e((string)$optVal) ?>" <?= (string)($current[$key] ?? '') === (string)$optVal ? 'selected' : '' ?>><?= e($optLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input
                                type="<?= e($meta['type']) ?>"
                                name="<?= e($key) ?>"
                                value="<?= e((string)($current[$key] ?? '')) ?>"
                                <?= $meta['type'] === 'number' ? 'step="' . e((string)($meta['step'] ?? '1')) . '" min="' . e((string)($meta['min'] ?? '1')) . '"' : '' ?>>
                        <?php endif; ?>
                        <?php if (!empty($meta['hint'])): ?>
                            <small class="hint hint-inline">
                                <?= e($meta['hint']) ?>
                            </small>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if ($g['title'] === 'Mapa'): ?>
                <div class="map-embed map-embed--spaced">
                    <iframe
                        title="Náhled mapy"
                        src="https://www.openstreetmap.org/export/embed.html?bbox=<?= e((string)($mapLon - $mapDelta)) ?>%2C<?= e((string)($mapLat - $mapDelta / 2)) ?>%2C<?= e((string)($mapLon + $mapDelta)) ?>%2C<?= e((string)($mapLat + $mapDelta / 2)) ?>&amp;layer=mapnik&amp;marker=<?= e((string)$mapLat) ?>%2C<?= e((string)$mapLon) ?>"
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>
                <p class="hint hint-top">
                    Souřadnice najdete např. na <a href="https://www.openstreetmap.org/" target="_blank" rel="noopener">openstreetmap.org</a>
                    – klikněte pravým tlačítkem na místo → „Show address here" → čísla jsou ve tvaru <em>lat, lon</em>.
                </p>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <div class="row row-end">
        <button class="btn btn-primary" type="submit">Uložit nastavení</button>
    </div>
</form>

<?php
    $mailCfg    = ny_config()['mail'] ?? [];
    $mailFrom   = trim((string)($mailCfg['from'] ?? '')) ?: (ny_setting('mail_from') ?: ny_setting('email'));
    $smtpHost   = trim((string)($mailCfg['smtp_host'] ?? ''));
    $smtpPort   = (int)($mailCfg['smtp_port'] ?? 587);
    $smtpSecure = strtoupper((string)($mailCfg['smtp_secure'] ?? 'tls'));
    $smtpUser   = trim((string)($mailCfg['smtp_user'] ?? ''));
?>
<div class="admin-card">
    <h2>Testovací e-mail</h2>
    <p class="hint">Odešle jednorázový testovací e-mail podle aktuálního nastavení. Pomůže ověřit, že server umí odesílat poštu (SMTP nebo PHP mail()).</p>
    <dl class="mail-diag">
        <dt>Přenos</dt>
        <dd>
            <?php if ($smtpHost !== ''): ?>
                <span class="badge badge-success">SMTP</span>
                <code><?= e($smtpHost) ?>:<?= (int)$smtpPort ?></code>
                <span class="hint">(<?= e($smtpSecure ?: 'TLS') ?><?= $smtpUser !== '' ? ', auth: ' . e($smtpUser) : '' ?>)</span>
            <?php else: ?>
                <span class="badge">PHP mail()</span>
                <span class="hint">SMTP není v <code>config.php</code> nakonfigurováno.</span>
            <?php endif; ?>
        </dd>
        <dt>Odesílatel</dt>
        <dd><code><?= e($mailFrom ?: '—') ?></code></dd>
        <dt>Notifikace adminovi</dt>
        <dd><code><?= e(ny_admin_notify_email() ?: '—') ?></code></dd>
    </dl>
    <form method="post" class="admin-form">
        <input type="hidden" name="csrf" value="<?= e(ny_csrf_token()) ?>">
        <input type="hidden" name="action" value="test_mail">
        <div class="admin-form-row">
            <label>Poslat testovací e-mail na
                <input type="email" name="test_mail_to" value="<?= e((string)ny_admin_notify_email()) ?>" required>
            </label>
        </div>
        <div class="row form-actions">
            <button class="btn btn-secondary" type="submit">Odeslat testovací e-mail</button>
        </div>
    </form>
</div>

<?php $smap = ny_sitemap_status(); ?>
<div class="admin-card" id="sitemap">
    <h2>Sitemap pro vyhledávače</h2>
    <p class="hint">Uloží statický <code>sitemap.xml</code> do kořene webu. Cron úloha <code>cron/sitemap.php</code> tuto akci opakuje automaticky – přidejte ji do plánovače (např. jednou denně).</p>
    <dl class="mail-diag">
        <dt>Soubor</dt>
        <dd><code><?= e(basename($smap['path'])) ?></code> <span class="hint">v kořeni webu</span></dd>
        <dt>Stav</dt>
        <dd>
            <?php if ($smap['exists']): ?>
                <span class="badge badge-success">vygenerováno</span>
                <span class="hint">
                    <?= (int)$smap['url_count'] ?> URL · <?= number_format($smap['size'] / 1024, 1, ',', ' ') ?> kB ·
                    naposledy <?= e(date('j. n. Y H:i', (int)$smap['mtime'])) ?>
                </span>
            <?php else: ?>
                <span class="badge">chybí</span>
                <span class="hint">dokud soubor neexistuje, <code>/sitemap.php</code> generuje výstup dynamicky.</span>
            <?php endif; ?>
        </dd>
        <dt>Cron příkaz</dt>
        <dd>
            <code>php <?= e(realpath(__DIR__ . '/../cron/sitemap.php') ?: '/path/to/cron/sitemap.php') ?></code>
            <?php $ck = trim((string)ny_setting('cron_key')); if ($ck !== ''): ?>
                <br><span class="hint">nebo HTTP: <code>curl "<?= e(rtrim(ny_sitemap_origin(), '/')) ?>/cron/sitemap.php?key=<?= e($ck) ?>"</code></span>
            <?php else: ?>
                <br><span class="hint">HTTP volání vyžaduje vyplnit „Klíč pro cron" v sekci Připomínky.</span>
            <?php endif; ?>
        </dd>
    </dl>
    <form method="post" class="admin-form">
        <input type="hidden" name="csrf" value="<?= e(ny_csrf_token()) ?>">
        <input type="hidden" name="action" value="generate_sitemap">
        <div class="row form-actions">
            <button class="btn btn-primary" type="submit"><?= ny_icon('download', 16) ?> Vygenerovat sitemap.xml</button>
            <?php if ($smap['exists']): ?>
                <a class="btn btn-ghost" href="../sitemap.xml" target="_blank" rel="noopener">Otevřít sitemap.xml</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="admin-card">
    <h2>Záloha databáze</h2>
    <p class="hint">Stáhne kompletní SQL dump všech tabulek <code>ny_*</code> (schéma i data). Uložený soubor lze později naimportovat zpět přes phpMyAdmin.</p>
    <div class="row form-actions">
        <a class="btn btn-primary" href="backup.php"><?= ny_icon('download', 16) ?> Stáhnout SQL zálohu</a>
    </div>
</div>
<?php ny_admin_render_footer();
