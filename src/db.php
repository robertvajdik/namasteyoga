<?php
declare(strict_types=1);

function ny_config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config.php';
    }
    return $cfg;
}

function ny_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $c = ny_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $c['host'], (int)$c['port'], $c['name'], $c['charset']
    );
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}

date_default_timezone_set(ny_config()['app']['timezone'] ?? 'UTC');

/**
 * Editable, DB-backed site settings (contacts, map, GA, socials).
 * Auto-creates the ny_settings table + seeds defaults on first use.
 */
function ny_settings_defaults(): array {
    return [
        'site_name'     => 'Studio Namasté',
        'site_url'      => '',
        'notice_text'   => 'Vánoční volno 23. 12. 2026 – 1. 1. 2027',
        'notice_from'   => '',
        'notice_until'  => '2027-01-01',
        'snow_enabled'  => '0',
        'phone'         => '+420 775 607 710',
        'email'         => 'studio@namasteyoga.cz',
        'address'       => 'Studio Namasté, Uherský Brod',
        'opening'       => 'Otevřeno po celý týden podle rozvrhu',
        'facebook_url'  => '',
        'instagram_url' => '',
        'youtube_url'   => '',
        'map_lat'       => '49.0255',
        'map_lon'       => '17.6512',
        'map_zoom'      => '15',
        'ga_id'         => '',
        'recaptcha_site'   => '',
        'recaptcha_secret' => '',
        'mail_from'        => 'no-reply@namasteyoga.cz',
        'mail_admin'       => '',
        'reminder_hours'   => '24',
        'cron_key'         => '',
        'bank_account_number'    => '',
        'bank_iban'              => '',
        'bank_holder'            => '',
        'voucher_validity_months'=> '2',
        'credit_discount_kc'     => '10',
        'cenik_open_1_amount'    => '',
        'cenik_open_2_amount'    => '',
        'cenik_open_2_attempts'  => '10',
        'cenik_open_3_amount'    => '',
        'cenik_open_3_attempts'  => '20',
        'cenik_massage_1_price'  => '',
        'cenik_massage_2_price'  => '',
        'cenik_massage_3_price'  => '',
        'cenik_massage_4_price'  => '',
        'cenik_massage_5_price'  => '',
        'poukaz_variant_1_price' => '',
        'poukaz_variant_2_price' => '',
        'poukaz_variant_3_price' => '',
        'poukaz_variant_4_price' => '',
        'individ_prices_1_amount' => '',
        'individ_prices_2_amount' => '',
        'individ_prices_3_amount' => '',
    ];
}

function ny_settings_all(bool $refresh = false): array {
    static $cache = null;
    if ($cache !== null && !$refresh) return $cache;

    $pdo = ny_db();
    try {
        $rows = $pdo->query('SELECT k, v FROM ny_settings')->fetchAll();
    } catch (PDOException $e) {
        // Auto-provision on legacy installs.
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS ny_settings (
                k VARCHAR(64) NOT NULL,
                v TEXT NULL,
                PRIMARY KEY (k)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $rows = [];
    }
    $out = ny_settings_defaults();
    foreach ($rows as $r) {
        $out[$r['k']] = (string)$r['v'];
    }
    // Ensure defaults are persisted for editing in admin.
    $missing = array_diff_key(ny_settings_defaults(), array_flip(array_column($rows, 'k')));
    if ($missing) {
        $ins = $pdo->prepare('INSERT IGNORE INTO ny_settings (k, v) VALUES (?, ?)');
        foreach ($missing as $k => $v) $ins->execute([$k, $v]);
    }
    return $cache = $out;
}

function ny_setting(string $key, string $default = ''): string {
    $all = ny_settings_all();
    return $all[$key] ?? $default;
}

/**
 * Site-wide notice (holiday closure, vacation…) if one is active today.
 */
function ny_active_notice(): string {
    $text = trim(ny_setting('notice_text'));
    if ($text === '') return '';
    $today = date('Y-m-d');
    $from  = trim(ny_setting('notice_from'));
    $until = trim(ny_setting('notice_until'));
    if ($from !== '' && $today < $from) return '';
    if ($until !== '' && $today > $until) return '';
    return $text;
}

function ny_settings_save(array $values): void {
    $pdo  = ny_db();
    $stmt = $pdo->prepare(
        'INSERT INTO ny_settings (k, v) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE v = VALUES(v)'
    );
    foreach ($values as $k => $v) {
        $stmt->execute([(string)$k, (string)$v]);
    }
    ny_settings_all(true);
}

/**
 * Auto-provisioning content tables for editable public pages.
 * Called from public pages + admin pages so legacy installs work without a re-run of schema.sql.
 */
function ny_ensure_content_tables(): void {
    static $done = false;
    if ($done) return;
    $pdo = ny_db();

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_teachers (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name        VARCHAR(120) NOT NULL,
            role        VARCHAR(190) NOT NULL DEFAULT "",
            bio         TEXT NULL,
            photo       VARCHAR(190) NOT NULL DEFAULT "",
            sort_order  INT NOT NULL DEFAULT 100,
            active      TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    // Older installs may already have ny_teachers without the photo column – patch in place.
    $hasPhoto = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_teachers'
            AND COLUMN_NAME  = 'photo'"
    )->fetchColumn();
    if ($hasPhoto === 0) {
        $pdo->exec('ALTER TABLE ny_teachers ADD COLUMN photo VARCHAR(190) NOT NULL DEFAULT "" AFTER bio');
    }
    // Same for ny_users avatar – users choose (or admin sets) their profile photo.
    $hasAvatar = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_users'
            AND COLUMN_NAME  = 'avatar'"
    )->fetchColumn();
    if ($hasAvatar === 0) {
        $pdo->exec('ALTER TABLE ny_users ADD COLUMN avatar VARCHAR(190) NOT NULL DEFAULT "" AFTER phone');
    }
    // last_login_at – updated by ny_login_user() so the admin sees who's active.
    $hasLastLogin = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_users'
            AND COLUMN_NAME  = 'last_login_at'"
    )->fetchColumn();
    if ($hasLastLogin === 0) {
        $pdo->exec('ALTER TABLE ny_users ADD COLUMN last_login_at DATETIME NULL AFTER avatar');
    }
    // reminded_at on reservations – populated by cron/reminders.php when the
    // pre-class reminder e-mail has been sent so the cron doesn't send twice.
    $hasReminded = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_reservations'
            AND COLUMN_NAME  = 'reminded_at'"
    )->fetchColumn();
    if ($hasReminded === 0) {
        $pdo->exec('ALTER TABLE ny_reservations ADD COLUMN reminded_at DATETIME NULL AFTER created_at');
    }
    // credit_balance_kc on ny_users – integer koruna, debited by credit-paid
    // reservations and credited by admin-approved top-ups.
    $hasCredit = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_users'
            AND COLUMN_NAME  = 'credit_balance_kc'"
    )->fetchColumn();
    if ($hasCredit === 0) {
        $pdo->exec('ALTER TABLE ny_users ADD COLUMN credit_balance_kc INT NOT NULL DEFAULT 0 AFTER last_login_at');
    }
    // payment_method + price_kc on reservations – snapshot of what the member
    // paid for the slot. "credits" is auto-refunded on cancel; "qr" is manual.
    $hasPaymentMethod = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_reservations'
            AND COLUMN_NAME  = 'payment_method'"
    )->fetchColumn();
    if ($hasPaymentMethod === 0) {
        $pdo->exec("ALTER TABLE ny_reservations ADD COLUMN payment_method ENUM('none','qr','credits','other') NOT NULL DEFAULT 'none' AFTER status");
    }
    $hasPriceKc = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_reservations'
            AND COLUMN_NAME  = 'price_kc'"
    )->fetchColumn();
    if ($hasPriceKc === 0) {
        $pdo->exec('ALTER TABLE ny_reservations ADD COLUMN price_kc INT NOT NULL DEFAULT 0 AFTER payment_method');
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ny_credit_topups (
            id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id       INT UNSIGNED NOT NULL,
            amount_kc     INT NOT NULL,
            status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            note          VARCHAR(255) NOT NULL DEFAULT '',
            admin_note    VARCHAR(255) NOT NULL DEFAULT '',
            requested_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            decided_at    DATETIME NULL,
            decided_by    INT UNSIGNED NULL,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY status (status, requested_at)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ny_credit_ledger (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id     INT UNSIGNED NOT NULL,
            delta_kc    INT NOT NULL,
            balance_kc  INT NOT NULL,
            kind        ENUM('topup','reservation','refund','adjustment') NOT NULL,
            ref_type    VARCHAR(32) NOT NULL DEFAULT '',
            ref_id      INT UNSIGNED NULL,
            note        VARCHAR(255) NOT NULL DEFAULT '',
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id, created_at)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    // Places an admin holds back in one class occurrence (walk-ins, friends,
    // a teacher's guest). They count against capacity like real bookings.
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ny_class_blocks (
            class_id    INT UNSIGNED NOT NULL,
            class_date  DATE NOT NULL,
            seats       INT UNSIGNED NOT NULL DEFAULT 0,
            updated_by  INT UNSIGNED NULL,
            updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (class_id, class_date)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Period validity on classes – NULL = open-ended. Used by the schedule to
    // hide a recurring class outside of its valid date window.
    $hasStartsOn = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_classes'
            AND COLUMN_NAME  = 'starts_on'"
    )->fetchColumn();
    if ($hasStartsOn === 0) {
        $pdo->exec('ALTER TABLE ny_classes ADD COLUMN starts_on DATE NULL AFTER active');
    }
    $hasEndsOn = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_classes'
            AND COLUMN_NAME  = 'ends_on'"
    )->fetchColumn();
    if ($hasEndsOn === 0) {
        $pdo->exec('ALTER TABLE ny_classes ADD COLUMN ends_on DATE NULL AFTER starts_on');
    }
    $hasPrice = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_classes'
            AND COLUMN_NAME  = 'price'"
    )->fetchColumn();
    if ($hasPrice === 0) {
        $pdo->exec('ALTER TABLE ny_classes ADD COLUMN price VARCHAR(60) NOT NULL DEFAULT "" AFTER capacity');
    }
    // kind – 'therapy' marks massage / physio slots managed in admin/therapy.php
    // (own calendar, no public roster). Existing slots named masáž/fyzio are
    // migrated once when the column is added.
    $hasKind = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_classes'
            AND COLUMN_NAME  = 'kind'"
    )->fetchColumn();
    if ($hasKind === 0) {
        $pdo->exec("ALTER TABLE ny_classes ADD COLUMN kind VARCHAR(16) NOT NULL DEFAULT 'class' AFTER price");
        $upd = $pdo->prepare("UPDATE ny_classes SET kind = 'therapy' WHERE id = ?");
        foreach ($pdo->query('SELECT id, name FROM ny_classes') as $r) {
            if (ny_category((string)$r['name']) === 'massage') {
                $upd->execute([(int)$r['id']]);
            }
        }
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_massages (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name        VARCHAR(190) NOT NULL,
            duration    VARCHAR(60)  NOT NULL DEFAULT "",
            price       VARCHAR(60)  NOT NULL DEFAULT "",
            description TEXT NULL,
            sort_order  INT NOT NULL DEFAULT 100,
            active      TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_categories (
            slug        VARCHAR(40)  NOT NULL,
            label       VARCHAR(120) NOT NULL,
            description TEXT NULL,
            sort_order  INT NOT NULL DEFAULT 100,
            active      TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (slug)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_newsletter_subscribers (
            id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
            email        VARCHAR(190) NOT NULL,
            name         VARCHAR(120) NOT NULL DEFAULT "",
            token        CHAR(32)     NOT NULL,
            confirmed_at DATETIME NULL,
            unsubscribed_at DATETIME NULL,
            source       VARCHAR(40)  NOT NULL DEFAULT "footer",
            created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY email (email),
            KEY token (token)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_password_resets (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id     INT UNSIGNED NOT NULL,
            token_hash  CHAR(64)     NOT NULL,
            expires_at  DATETIME     NOT NULL,
            used_at     DATETIME NULL,
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY token_hash (token_hash),
            KEY user_id (user_id)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_vouchers (
            id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
            code         VARCHAR(32) NOT NULL,
            buyer_name   VARCHAR(160) NOT NULL DEFAULT "",
            buyer_email  VARCHAR(190) NOT NULL DEFAULT "",
            for_whom     VARCHAR(160) NOT NULL DEFAULT "",
            amount_czk   INT NOT NULL DEFAULT 0,
            amount_raw   VARCHAR(80) NOT NULL DEFAULT "",
            message      TEXT NULL,
            status       ENUM("pending","paid","issued","redeemed","cancelled") NOT NULL DEFAULT "pending",
            valid_until  DATE NULL,
            note         TEXT NULL,
            created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            issued_at    DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY code (code),
            KEY status (status)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $hasIssuedAt = (int)$pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME   = 'ny_vouchers'
            AND COLUMN_NAME  = 'issued_at'"
    )->fetchColumn();
    if ($hasIssuedAt === 0) {
        $pdo->exec('ALTER TABLE ny_vouchers ADD COLUMN issued_at DATETIME NULL AFTER updated_at');
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_gallery (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            section     VARCHAR(40)  NOT NULL DEFAULT "studio",
            title       VARCHAR(190) NOT NULL DEFAULT "",
            alt         VARCHAR(190) NOT NULL DEFAULT "",
            file        VARCHAR(190) NOT NULL,
            sort_order  INT NOT NULL DEFAULT 100,
            active      TINYINT(1) NOT NULL DEFAULT 1,
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY section (section, sort_order)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_gallery_albums (
            slug        VARCHAR(40)  NOT NULL,
            label       VARCHAR(120) NOT NULL,
            description TEXT NULL,
            sort_order  INT NOT NULL DEFAULT 100,
            is_public   TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (slug)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ny_events (
            id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug          VARCHAR(80)  NOT NULL,
            title         VARCHAR(190) NOT NULL,
            subtitle      VARCHAR(255) NOT NULL DEFAULT "",
            summary       TEXT NULL,
            body          LONGTEXT NULL,
            image         VARCHAR(190) NOT NULL DEFAULT "",
            event_date    DATE NULL,
            event_time    VARCHAR(60)  NOT NULL DEFAULT "",
            location      VARCHAR(190) NOT NULL DEFAULT "",
            price         VARCHAR(80)  NOT NULL DEFAULT "",
            cta_label     VARCHAR(80)  NOT NULL DEFAULT "",
            cta_url       VARCHAR(255) NOT NULL DEFAULT "",
            sort_order    INT NOT NULL DEFAULT 100,
            is_published  TINYINT(1) NOT NULL DEFAULT 1,
            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug),
            KEY event_date (event_date)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $c = (int)$pdo->query('SELECT COUNT(*) FROM ny_gallery_albums')->fetchColumn();
    if ($c === 0) {
        $ins = $pdo->prepare(
            'INSERT INTO ny_gallery_albums (slug, label, description, sort_order, is_public) VALUES (?, ?, ?, ?, ?)'
        );
        $seed = [
            ['studio',       'Studio',                  'Zákoutí studia Namasté – prostory, kde probíhá naše praxe.',             10, 1],
            ['lekce',        'Lekce a akce',            'Momentky z lekcí jógy, pilates a doprovodných akcí.',                    20, 1],
            ['festivaly',    'Jóga festivaly',          'Vzpomínky na festivaly, retreaty a workshopy, kterých jsme se účastnili.', 30, 1],
            ['home_classes', 'Domů – Vyberte si lekci', '',                                                                       80, 0],
            ['home_events',  'Domů – Nenechte si ujít', '',                                                                       90, 0],
        ];
        foreach ($seed as $r) $ins->execute($r);
    }

    // Seed defaults only when tables are empty (first run).
    $c = (int)$pdo->query('SELECT COUNT(*) FROM ny_teachers')->fetchColumn();
    if ($c === 0) {
        $ins = $pdo->prepare('INSERT INTO ny_teachers (name, role, bio, sort_order) VALUES (?, ?, ?, ?)');
        $seed = [
            ['Mgr. Klára Bigasová',           'Majitelka studia · jóga a pilates',    'Zakladatelka studia. Propojuje zdravotní, kondiční i terapeutickou rovinu jógy – od klidných po dynamické formy. Jóga je pro ni „cestou z vnějšího labyrintu do ráje srdce".', 10],
            ['Petr Klika, Ing. arch. et Bc.', 'Fyzioterapeut · Chi-kung',             'Hledá harmonii skrze Chi-kung a aikido. Do studia přináší terapeutický pohled a bohatou zkušenost, kterou rád sdílí s ostatními.',                                    20],
            ['Dominika Koníčková',            'Masérka',                              'Skvělá masérka a milá společnice studia. Klienti oceňují její empatický přístup i pečlivost.',                                                                       30],
            ['Jitka Šenkeříková',             'Masérka · lektorka jógy',              'Kombinuje masáže s vedením jógových lekcí. Praxi vede s citem, klidem a důrazem na dech.',                                                                          40],
        ];
        foreach ($seed as $r) $ins->execute($r);
    }

    $c = (int)$pdo->query('SELECT COUNT(*) FROM ny_massages')->fetchColumn();
    if ($c === 0) {
        $ins = $pdo->prepare('INSERT INTO ny_massages (name, duration, price, description, sort_order) VALUES (?, ?, ?, ?, ?)');
        $seed = [
            ['Klasická relaxační',        '60 / 90 min', '850 / 1 200 Kč', 'Uvolní napětí, prohřeje záda, ramena a šíji. Ideální po dlouhých dnech v kanceláři.', 10],
            ['Sportovní',                 '60 min',      '900 Kč',         'Hlubší tlak, cílené uvolnění po tréninku. Skvělá pro běžce a cyklisty.',              20],
            ['Thajská olejová',           '90 min',      '1 350 Kč',       'Kombinace protahování a olejové masáže – pro tělo i mysl.',                          30],
            ['Lávové kameny',             '90 min',      '1 400 Kč',       'Hlubokou relaxaci umocňuje teplo horkých čedičových kamenů.',                        40],
            ['Reflexní masáž chodidel',   '45 min',      '650 Kč',         'Práce s reflexními body na chodidlech – uvolnění celého těla.',                      50],
            ['Prenatal masáž',            '60 min',      '950 Kč',         'Jemná masáž pro budoucí maminky (od 2. trimestru).',                                 60],
        ];
        foreach ($seed as $r) $ins->execute($r);
    }

    $c = (int)$pdo->query('SELECT COUNT(*) FROM ny_categories')->fetchColumn();
    if ($c === 0) {
        $ins = $pdo->prepare('INSERT INTO ny_categories (slug, label, description, sort_order) VALUES (?, ?, ?, ?)');
        $seed = [
            ['yoga',       'Jóga',              'Hatha, Vinyasa, Yin, Ashtanga i Restorative.', 10],
            ['pilates',    'Pilates',           'Pilates matwork a core training.',              20],
            ['workshop',   'Kurzy a workshopy', 'Uzavřené kurzy a víkendové akce.',              30],
            ['individual', 'Individuální',      'Praxe 1:1 na míru.',                            40],
            ['massage',    'Masáže',            'Regenerace po pohybu.',                         50],
        ];
        foreach ($seed as $r) $ins->execute($r);
    }

    // First-run seed for Akce (events) – migrates the former puppyvibe page.
    if (ny_setting('events_seeded', '') !== '1') {
        $evDir = __DIR__ . '/../assets/events';
        if (!is_dir($evDir)) @mkdir($evDir, 0755, true);
        $puppySrc = __DIR__ . '/../assets/puppy.png';
        $puppyDst = $evDir . '/puppy.png';
        if (is_file($puppySrc) && !is_file($puppyDst)) @copy($puppySrc, $puppyDst);

        $exists = (int)$pdo->query("SELECT COUNT(*) FROM ny_events WHERE slug = 'puppy-vibe'")->fetchColumn();
        if ($exists === 0) {
            $body = "<p>Puppy &amp; štěněcí vibe jsou lekce jógy a pilates, které kombinují klidný pohyb, dech a nekonečnou dávku roztomilé přítomnosti čtyřnohých parťáků. Cvičíte v příjemné atmosféře studia, mezi sériemi se protahujete se štěňátky, koťátky nebo vlastními mazlíčky a odcházíte s úsměvem od ucha k uchu.</p>"
                 . "<p>Není potřeba žádná předchozí zkušenost – lekce vedeme pro začátečníky i pokročilé a přizpůsobujeme je náladě skupiny i zvířat. Chováme se k nim ohleduplně: pauzy, pití a mazlení jsou přirozenou součástí každé lekce.</p>"
                 . "<h3>Proč si lekce zamilujete</h3>"
                 . "<ul>"
                 . "<li><strong>Uvolnění stresu</strong> – mazlení a přítomnost zvířat prokazatelně snižují hladinu kortizolu.</li>"
                 . "<li><strong>Pohyb bez tlaku</strong> – lekce jsou vedeny s citem, s prostorem pro smích i pauzy na hlazení.</li>"
                 . "<li><strong>Setkání s podobně naladěnými lidmi</strong> – sejde se parta, která má ráda zvířata i chvíli pro sebe.</li>"
                 . "<li><strong>Zážitek, ne jen lekce</strong> – odnesete si fotky, vzpomínky a pocit, že jste udělali něco jen pro sebe.</li>"
                 . "</ul>";
            $pdo->prepare(
                'INSERT INTO ny_events (slug, title, subtitle, summary, body, image, event_time, cta_label, cta_url, sort_order, is_published)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([
                'puppy-vibe',
                'Puppy & štěněcí vibe',
                'Místo, kde stres končí a skutečná radost začíná',
                'Lekce jógy a pilates se štěňátky, koťátky a vlastními mazlíčky ve studiu Namasté v Uherském Brodě.',
                $body,
                'puppy.png',
                'Dle rozpisu, 60–75 min',
                'Mám zájem',
                'kontakt.php',
                10,
            ]);
        }
        ny_settings_save(['events_seeded' => '1']);
    }

    // First-run seed for homepage promo tiles (Vyberte si lekci / Nenechte si ujít).
    // Files ship in /assets/ and are copied into /assets/gallery/ so the standard
    // gallery admin can manage them. Guarded by a setting flag so re-running is a no-op.
    if (ny_setting('home_promo_seeded', '') !== '1') {
        $assetsSrc = __DIR__ . '/../assets';
        $galDest   = __DIR__ . '/../assets/gallery';
        if (!is_dir($galDest)) @mkdir($galDest, 0755, true);

        $copy = static function (string $file) use ($assetsSrc, $galDest): bool {
            $src = $assetsSrc . '/' . $file;
            $dst = $galDest . '/' . $file;
            if (!is_file($src)) return false;
            if (is_file($dst)) return true;
            return @copy($src, $dst);
        };
        $ins = $pdo->prepare(
            'INSERT INTO ny_gallery (section, title, alt, file, sort_order, active)
             VALUES (?, ?, ?, ?, ?, 1)'
        );

        $classesSeed = [
            ['Pilates – otevřená lekce', 'namasteyoga.cz_pilates_open_zari26_2.jpg'],
            ['Power jóga',               'namasteyoga.cz_power_zari26.jpg'],
            ['Restorativní jóga',        'namasteyoga.cz_restorativni_zari26.jpg'],
            ['Těhotenská jóga',          'namasteyoga.cz_tehotenska_zari26_OK.jpg'],
            ['Yin jóga',                 'namasteyoga.cz_yin_zari26_streda_2.jpg'],
            ['Core jóga',                'namasteyoga.cz_core_zari26_streda_2.jpg'],
        ];
        $order = 10;
        foreach ($classesSeed as [$title, $file]) {
            if ($copy($file)) {
                $ins->execute(['home_classes', $title, $title, $file, $order]);
                $order += 10;
            }
        }

        $eventsSeed = [
            ['Blacklight pilates & jóga – říjen 2026',  'namasteyoga.cz_blacklight_pilates-a-yoga_rijen2026_368.jpg'],
            ['Puppy vibe – jóga se štěňaty',            'namasteyoga.cz_puppyvibe_zari.jpg'],
            ['Pilates, jóga & brunch – září 2026',      'namasteyoga.cz_pilates_yoga_brunch_zari2026_368.jpg'],
            ['Pilates, jóga & brunch – říjen 2026',     'namasteyoga.cz_pilates_yoga_brunch_rijen2026_369.jpg'],
            ['Pilates, jóga & brunch – listopad 2026',  'namasteyoga.cz_pilates_yoga_brunch_listopad2026_369.jpg'],
            ['Dárkový poukaz 2026',                     'namasteyoga.cz_darkovypoukaz_2026.jpg'],
        ];
        $order = 10;
        foreach ($eventsSeed as [$title, $file]) {
            if ($copy($file)) {
                $ins->execute(['home_events', $title, $title, $file, $order]);
                $order += 10;
            }
        }

        ny_settings_save(['home_promo_seeded' => '1']);
    }

    $done = true;
}

/**
 * Generate a short human-readable voucher code (uppercase, hyphen-separated).
 * Uniqueness is checked against ny_vouchers.
 */
function ny_voucher_generate_code(): string {
    ny_ensure_content_tables();
    $pdo = ny_db();
    $stmt = $pdo->prepare('SELECT 1 FROM ny_vouchers WHERE code = ? LIMIT 1');
    for ($i = 0; $i < 8; $i++) {
        $code = 'NY-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt->execute([$code]);
        if (!$stmt->fetch()) return $code;
    }
    // Extremely unlikely – fall back to timestamp-based code.
    return 'NY-' . strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
}

function ny_voucher_create_from_order(array $data): int {
    ny_ensure_content_tables();
    $pdo    = ny_db();
    $months = max(1, (int)ny_setting('voucher_validity_months', '2'));
    $valid  = (new DateTimeImmutable('today'))->modify('+' . $months . ' months')->format('Y-m-d');
    $stmt = $pdo->prepare(
        'INSERT INTO ny_vouchers
            (code, buyer_name, buyer_email, for_whom, amount_czk, amount_raw, message, status, valid_until)
         VALUES (?, ?, ?, ?, ?, ?, ?, "pending", ?)'
    );
    $code = ny_voucher_generate_code();
    $stmt->execute([
        $code,
        (string)($data['buyer_name']  ?? ''),
        (string)($data['buyer_email'] ?? ''),
        (string)($data['for_whom']    ?? ''),
        (int)($data['amount_czk']     ?? 0),
        (string)($data['amount_raw']  ?? ''),
        (string)($data['message']     ?? '') ?: null,
        $valid,
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Handle a dárkový poukaz order (public price list or My profile): stores the
 * pending voucher and e-mails the admin. Inputs must already be validated.
 * $source is a short note for the admin mail (e.g. "Můj profil").
 * Returns the new voucher id, or 0 when the DB insert failed.
 */
function ny_voucher_order_submit(string $name, string $from, string $amount, string $forWhom, string $msg, string $source = ''): int {
    $amountCzk  = (int)preg_replace('/[^0-9]/', '', $amount);
    $voucherId  = 0;
    $voucherRow = null;
    try {
        $voucherId = ny_voucher_create_from_order([
            'buyer_name'  => $name,
            'buyer_email' => $from,
            'for_whom'    => $forWhom,
            'amount_czk'  => $amountCzk,
            'amount_raw'  => $amount,
            'message'     => $msg,
        ]);
        if ($voucherId) {
            $vq = ny_db()->prepare('SELECT * FROM ny_vouchers WHERE id = ? LIMIT 1');
            $vq->execute([$voucherId]);
            $voucherRow = $vq->fetch() ?: null;
        }
    } catch (Throwable $e) {
        $voucherId = 0;
    }

    $s        = ny_settings_all();
    $adminTo  = ny_admin_notify_email() ?: (string)($s['email'] ?? '');
    $siteName = $s['site_name'] ?: 'Studio Namasté';
    $base     = ny_base_url();
    $validTxt = $voucherRow && !empty($voucherRow['valid_until'])
        ? (new DateTimeImmutable($voucherRow['valid_until']))->format('j. n. Y')
        : '';
    $vCode    = $voucherRow['code'] ?? '';

    $subject = 'Dárkový poukaz – nová objednávka od ' . $name;
    $lines = [
        'V administraci přistála nová objednávka dárkového poukazu.',
        '',
        'Objednatel:   ' . $name,
        'E-mail:       ' . $from,
        'Hodnota:      ' . $amount . ($amountCzk > 0 ? ' (' . $amountCzk . ' Kč)' : ''),
    ];
    if ($forWhom !== '') $lines[] = 'Poukaz pro:   ' . $forWhom;
    if ($vCode !== '')   $lines[] = 'Kód poukazu:  ' . $vCode;
    if ($validTxt !== '')$lines[] = 'Platnost do:  ' . $validTxt;
    if ($source !== '')  $lines[] = 'Odkud:        ' . $source;
    $lines[] = 'Čas:          ' . date('j. n. Y H:i');
    $lines[] = '';
    $lines[] = 'Zpráva od objednatele:';
    $lines[] = $msg !== '' ? $msg : '(bez zprávy)';
    if ($voucherId) {
        $lines[] = '';
        $lines[] = 'Správa v adminu:';
        $lines[] = $base . '/admin/vouchers.php?action=edit&id=' . $voucherId;
        if ($vCode !== '') {
            $lines[] = 'Náhled poukazu k tisku:';
            $lines[] = $base . '/voucher.php?code=' . rawurlencode((string)$vCode);
        }
    }
    $lines[] = '';
    $lines[] = '-- ';
    $lines[] = $siteName;
    $body = implode("\r\n", $lines) . "\r\n";

    if ($adminTo !== '') {
        ny_mail($adminTo, $subject, $body, ['reply_to' => $from]);
    }
    return $voucherId;
}

/**
 * Send a dárkový poukaz by e-mail. Returns true on success and stamps
 * ny_vouchers.issued_at. If the voucher is pending/paid it is promoted
 * to "issued" so the admin list reflects it.
 *
 * With $paidConfirmation the mail is a "payment received" confirmation:
 * different subject/intro, no payment details, and the status stays "paid".
 */
function ny_voucher_send_email(int $voucherId, ?string $overrideEmail = null, bool $paidConfirmation = false): bool {
    ny_ensure_content_tables();
    $pdo  = ny_db();
    $stmt = $pdo->prepare('SELECT * FROM ny_vouchers WHERE id = ? LIMIT 1');
    $stmt->execute([$voucherId]);
    $v = $stmt->fetch();
    if (!$v) {
        throw new RuntimeException('Poukaz nenalezen.');
    }
    $to = trim((string)($overrideEmail ?? $v['buyer_email']));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Objednatel nemá vyplněný platný e-mail.');
    }

    $s        = ny_settings_all();
    $siteName = $s['site_name'] ?: 'Studio Namasté';
    $base     = ny_base_url();
    $greeting = trim((string)$v['buyer_name']) !== ''
        ? 'Dobrý den ' . $v['buyer_name'] . ','
        : 'Dobrý den,';
    $amount   = (int)$v['amount_czk'] > 0
        ? number_format((int)$v['amount_czk'], 0, ',', ' ') . ' Kč'
        : (string)$v['amount_raw'];
    $valid    = $v['valid_until']
        ? (new DateTimeImmutable($v['valid_until']))->format('j. n. Y')
        : '';

    $lines = [];
    $lines[] = $greeting;
    $lines[] = '';
    $intro   = $paidConfirmation
        ? 'děkujeme, Vaši platbu jsme přijali. Níže najdete Váš dárkový poukaz do studia ' . $siteName . '.'
        : 'posíláme Vám dárkový poukaz do studia ' . $siteName . '.';
    $lines[] = $intro;
    $lines[] = '';
    $lines[] = 'Kód poukazu: ' . $v['code'];
    if ($amount !== '')  $lines[] = 'Hodnota: ' . $amount;
    if ($v['for_whom'])  $lines[] = 'Pro: ' . $v['for_whom'];
    if ($valid !== '')   $lines[] = 'Platnost do: ' . $valid;
    if (trim((string)($v['message'] ?? '')) !== '') {
        $lines[] = '';
        $lines[] = 'Vzkaz: ' . $v['message'];
    }
    $voucherUrl = $base . '/voucher.php?code=' . rawurlencode((string)$v['code']);
    $lines[] = '';
    $lines[] = 'Náhled poukazu k vytištění:';
    $lines[] = $voucherUrl;

    // Payment details (bank account + QR platba) unless already settled.
    $bankAccount = trim((string)($s['bank_account_number'] ?? ''));
    $iban        = trim((string)($s['bank_iban'] ?? ''));
    $holder      = trim((string)($s['bank_holder'] ?? '')) ?: $siteName;
    $payMsg      = 'Darkovy poukaz ' . $v['code'];
    $amountCzk   = (int)$v['amount_czk'];
    $showPay     = !$paidConfirmation && in_array((string)$v['status'], ['pending', 'issued'], true)
                && ($bankAccount !== '' || $iban !== '');
    $qrPng       = '';
    if ($showPay) {
        $lines[] = '';
        $lines[] = 'Platba převodem:';
        $lines[] = 'Majitel účtu: ' . $holder;
        if ($bankAccount !== '') $lines[] = 'Číslo účtu: ' . $bankAccount;
        if ($iban !== '')        $lines[] = 'IBAN: ' . $iban;
        if ($amountCzk > 0)      $lines[] = 'Částka: ' . number_format($amountCzk, 0, ',', ' ') . ' Kč';
        $lines[] = 'Zpráva pro příjemce: ' . $payMsg;
        if ($iban !== '') {
            try {
                require_once __DIR__ . '/qr.php';
                $qrPng = ny_qr_png(ny_spayd($iban, $amountCzk > 0 ? (float)$amountCzk : null, $payMsg), 6);
                $lines[] = '(QR kód pro platbu najdete v HTML verzi e-mailu.)';
            } catch (Throwable $e) {
                $qrPng = '';
            }
        }
    }

    $lines[] = '';
    $lines[] = 'Poukaz uplatníte na recepci studia nebo při rezervaci lekce –';
    $lines[] = 'stačí uvést kód poukazu výše.';
    $lines[] = '';
    $lines[] = 'Děkujeme a budeme se těšit na Vaši návštěvu.';
    $lines[] = '';
    $lines[] = $siteName;
    if (!empty($s['phone'])) $lines[] = $s['phone'];
    if (!empty($s['email'])) $lines[] = $s['email'];

    $subject = ($paidConfirmation ? 'Platba přijata – dárkový poukaz ' : 'Dárkový poukaz ') . $siteName . ' – ' . $v['code'];
    $body    = implode("\r\n", $lines) . "\r\n";

    // HTML version (same content) so the QR code can be shown inline.
    $h   = static fn($x): string => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    $row = static fn(string $k, string $val): string =>
        '<tr><td style="padding:3px 16px 3px 0;color:#777;white-space:nowrap">' . $h($k) . '</td>'
        . '<td style="padding:3px 0;font-weight:600">' . $val . '</td></tr>';
    $info = $row('Kód poukazu', '<span style="font-family:monospace;font-size:16px">' . $h($v['code']) . '</span>');
    if ($amount !== '')  $info .= $row('Hodnota', $h($amount));
    if ($v['for_whom'])  $info .= $row('Pro', $h($v['for_whom']));
    if ($valid !== '')   $info .= $row('Platnost do', $h($valid));
    $html  = '<!doctype html><html><body style="margin:0;padding:24px;background:#f6f3ee;font-family:Arial,Helvetica,sans-serif;color:#333;font-size:14px;line-height:1.5">';
    $html .= '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:8px;padding:28px">';
    $html .= '<p>' . $h($greeting) . '</p>';
    $html .= '<p>' . $h($intro) . '</p>';
    $html .= '<table style="border-collapse:collapse;margin:12px 0">' . $info . '</table>';
    if (trim((string)($v['message'] ?? '')) !== '') {
        $html .= '<p style="font-style:italic">„' . nl2br($h($v['message'])) . '“</p>';
    }
    $html .= '<p><a href="' . $h($voucherUrl) . '" style="display:inline-block;background:#8a6d4b;color:#fff;text-decoration:none;padding:10px 18px;border-radius:6px">Zobrazit poukaz k vytištění</a></p>';
    if ($showPay) {
        $pay = $row('Majitel účtu', $h($holder));
        if ($bankAccount !== '') $pay .= $row('Číslo účtu', '<span style="font-family:monospace">' . $h($bankAccount) . '</span>');
        if ($iban !== '')        $pay .= $row('IBAN', '<span style="font-family:monospace">' . $h($iban) . '</span>');
        if ($amountCzk > 0)      $pay .= $row('Částka', $h(number_format($amountCzk, 0, ',', ' ') . ' Kč'));
        $pay .= $row('Zpráva pro příjemce', $h($payMsg));
        $html .= '<h3 style="margin:24px 0 8px;font-size:16px">Platba převodem</h3>';
        $html .= '<table style="border-collapse:collapse">' . $pay . '</table>';
        if ($qrPng !== '') {
            $html .= '<p style="margin:16px 0 4px"><img src="cid:qr-platba" alt="QR platba" width="200" height="200" style="display:block;width:200px;height:200px"></p>';
            $html .= '<p style="color:#777;font-size:12px;margin:0">Naskenujte QR kód v aplikaci své banky.</p>';
        }
    }
    $html .= '<p style="margin-top:24px">Poukaz uplatníte na recepci studia nebo při rezervaci lekce – stačí uvést kód poukazu výše.</p>';
    $html .= '<p>Děkujeme a budeme se těšit na Vaši návštěvu.</p>';
    $html .= '<p style="color:#777">' . $h($siteName);
    if (!empty($s['phone'])) $html .= '<br>' . $h($s['phone']);
    if (!empty($s['email'])) $html .= '<br>' . $h($s['email']);
    $html .= '</p></div></body></html>';

    $ok = ny_mail($to, $subject, $body, [
        'html'   => $html,
        'inline' => $qrPng !== '' ? [['cid' => 'qr-platba', 'name' => 'qr-platba.png', 'type' => 'image/png', 'data' => $qrPng]] : [],
    ]);
    if (!$ok) {
        throw new RuntimeException('E-mail se nepodařilo odeslat (zkontrolujte SMTP nastavení).');
    }
    $newStatus = $paidConfirmation
        ? (string)$v['status']
        : (in_array((string)$v['status'], ['pending', 'paid'], true) ? 'issued' : (string)$v['status']);
    $pdo->prepare('UPDATE ny_vouchers SET issued_at = NOW(), status = ? WHERE id = ?')
        ->execute([$newStatus, $voucherId]);
    return true;
}

/**
 * Credit (permanent-pass) wallet. Balance lives on ny_users.credit_balance_kc;
 * every change is also written to ny_credit_ledger so admins can audit the
 * trail. All amounts are whole koruna – no decimals.
 */
function ny_user_balance_kc(int $userId): int {
    ny_ensure_content_tables();
    $stmt = ny_db()->prepare('SELECT credit_balance_kc FROM ny_users WHERE id = ?');
    $stmt->execute([$userId]);
    return (int)($stmt->fetchColumn() ?: 0);
}

/**
 * Append a ledger row and move ny_users.credit_balance_kc by $delta.
 * Must be called inside an open transaction – throws if the resulting balance
 * would go negative, so callers can rely on the invariant that balance >= 0.
 */
function ny_credit_apply(int $userId, int $delta, string $kind, string $refType = '', ?int $refId = null, string $note = ''): int {
    $pdo = ny_db();
    $stmt = $pdo->prepare('SELECT credit_balance_kc FROM ny_users WHERE id = ? FOR UPDATE');
    $stmt->execute([$userId]);
    $current = (int)($stmt->fetchColumn() ?: 0);
    $next    = $current + $delta;
    if ($next < 0) {
        throw new RuntimeException('Nedostatek kreditu.');
    }
    $pdo->prepare('UPDATE ny_users SET credit_balance_kc = ? WHERE id = ?')->execute([$next, $userId]);
    $pdo->prepare(
        'INSERT INTO ny_credit_ledger (user_id, delta_kc, balance_kc, kind, ref_type, ref_id, note)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$userId, $delta, $next, $kind, $refType, $refId, $note]);
    return $next;
}

// Allowed range for a member's credit top-up request (Kč).
const NY_CREDIT_TOPUP_MIN = 1900;
const NY_CREDIT_TOPUP_MAX = 20000;

function ny_credit_topup_request(int $userId, int $amountKc, string $note = ''): int {
    ny_ensure_content_tables();
    if ($amountKc < NY_CREDIT_TOPUP_MIN || $amountKc > NY_CREDIT_TOPUP_MAX) {
        throw new RuntimeException(t('my.credits.err.amount_range'));
    }
    $pdo = ny_db();
    $pdo->prepare(
        'INSERT INTO ny_credit_topups (user_id, amount_kc, note) VALUES (?, ?, ?)'
    )->execute([$userId, $amountKc, mb_substr(trim($note), 0, 255)]);
    return (int)$pdo->lastInsertId();
}

function ny_credit_topup_decide(int $topupId, int $adminId, bool $approve, string $adminNote = ''): void {
    ny_ensure_content_tables();
    $pdo = ny_db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM ny_credit_topups WHERE id = ? FOR UPDATE');
        $stmt->execute([$topupId]);
        $row = $stmt->fetch();
        if (!$row || $row['status'] !== 'pending') {
            throw new RuntimeException('Žádost už byla vyřízena.');
        }
        $status = $approve ? 'approved' : 'rejected';
        $pdo->prepare(
            'UPDATE ny_credit_topups SET status = ?, admin_note = ?, decided_at = NOW(), decided_by = ? WHERE id = ?'
        )->execute([$status, mb_substr(trim($adminNote), 0, 255), $adminId, $topupId]);
        if ($approve) {
            ny_credit_apply(
                (int)$row['user_id'],
                (int)$row['amount_kc'],
                'topup',
                'topup',
                (int)$row['id'],
                $adminNote !== '' ? $adminNote : (string)$row['note']
            );
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Admin manual adjustment – positive or negative. Used for refunds outside
 * the normal reservation flow or to correct mistakes. Reason text is required
 * so the ledger stays self-explanatory.
 */
function ny_credit_adjust(int $userId, int $deltaKc, int $adminId, string $note): void {
    ny_ensure_content_tables();
    if ($deltaKc === 0) {
        throw new RuntimeException('Zadejte nenulovou částku.');
    }
    if (trim($note) === '') {
        throw new RuntimeException('Zadejte prosím důvod úpravy.');
    }
    $pdo = ny_db();
    $pdo->beginTransaction();
    try {
        ny_credit_apply($userId, $deltaKc, 'adjustment', 'admin', $adminId, $note);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Member redeems a dárkový poukaz into their credit wallet. Only paid/issued,
 * non-expired vouchers with a numeric amount qualify; the voucher is flipped
 * to "redeemed" in the same transaction so a code can be used only once.
 * Returns the credited amount in Kč.
 */
function ny_credit_redeem_voucher(int $userId, string $code): int {
    ny_ensure_content_tables();
    $code = strtoupper(trim($code));
    if ($code === '') {
        throw new RuntimeException(t('my.credits.voucher.err.empty'));
    }
    $pdo = ny_db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM ny_vouchers WHERE code = ? LIMIT 1 FOR UPDATE');
        $stmt->execute([$code]);
        $v = $stmt->fetch();
        if (!$v || in_array((string)$v['status'], ['pending', 'cancelled'], true)) {
            throw new RuntimeException(t('my.credits.voucher.err.invalid'));
        }
        if ($v['status'] === 'redeemed') {
            throw new RuntimeException(t('my.credits.voucher.err.used'));
        }
        if (!empty($v['valid_until']) && $v['valid_until'] < (new DateTimeImmutable('today'))->format('Y-m-d')) {
            throw new RuntimeException(t('my.credits.voucher.err.expired'));
        }
        $amount = (int)$v['amount_czk'];
        if ($amount <= 0) {
            throw new RuntimeException(t('my.credits.voucher.err.no_amount'));
        }
        $stamp = 'Uplatněno na kredit uživatele #' . $userId . ' (' . date('j. n. Y H:i') . ')';
        $note  = trim((string)($v['note'] ?? ''));
        $pdo->prepare('UPDATE ny_vouchers SET status = "redeemed", note = ? WHERE id = ?')
            ->execute([$note !== '' ? $note . "\n" . $stamp : $stamp, (int)$v['id']]);
        ny_credit_apply($userId, $amount, 'topup', 'voucher', (int)$v['id'], 'Poukaz ' . $v['code']);
        $pdo->commit();
        return $amount;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function ny_credit_topups_pending(): array {
    ny_ensure_content_tables();
    return ny_db()->query(
        "SELECT t.*, u.display_name, u.email
           FROM ny_credit_topups t
           JOIN ny_users u ON u.id = t.user_id
          WHERE t.status = 'pending'
          ORDER BY t.requested_at ASC"
    )->fetchAll();
}

function ny_credit_topups_recent(int $limit = 50): array {
    ny_ensure_content_tables();
    $limit = max(1, min(500, $limit));
    $stmt = ny_db()->prepare(
        "SELECT t.*, u.display_name, u.email
           FROM ny_credit_topups t
           JOIN ny_users u ON u.id = t.user_id
          ORDER BY t.requested_at DESC
          LIMIT $limit"
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function ny_credit_ledger_recent(int $userId, int $limit = 10): array {
    ny_ensure_content_tables();
    $limit = max(1, min(200, $limit));
    $stmt = ny_db()->prepare(
        "SELECT * FROM ny_credit_ledger
          WHERE user_id = ?
          ORDER BY created_at DESC, id DESC
          LIMIT $limit"
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function ny_teachers_active(): array {
    ny_ensure_content_tables();
    return ny_db()->query('SELECT * FROM ny_teachers WHERE active = 1 ORDER BY sort_order, name')->fetchAll();
}

function ny_massages_active(): array {
    ny_ensure_content_tables();
    return ny_db()->query('SELECT * FROM ny_massages WHERE active = 1 ORDER BY sort_order, name')->fetchAll();
}

function ny_categories_active(): array {
    ny_ensure_content_tables();
    return ny_db()->query('SELECT * FROM ny_categories WHERE active = 1 ORDER BY sort_order, label')->fetchAll();
}

function ny_gallery_sections(): array {
    ny_ensure_content_tables();
    $rows = ny_db()->query(
        'SELECT slug, label FROM ny_gallery_albums ORDER BY sort_order, label'
    )->fetchAll();
    $out = [];
    foreach ($rows as $r) $out[(string)$r['slug']] = (string)$r['label'];
    return $out;
}

/**
 * Public gallery "albums" with descriptions, in display order.
 * Only sections marked as public (is_public=1) appear in the public gallery page.
 */
function ny_gallery_albums(): array {
    ny_ensure_content_tables();
    $rows = ny_db()->query(
        'SELECT slug, label, description FROM ny_gallery_albums
          WHERE is_public = 1
          ORDER BY sort_order, label'
    )->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[(string)$r['slug']] = [
            'label'       => (string)$r['label'],
            'description' => (string)($r['description'] ?? ''),
        ];
    }
    return $out;
}

function ny_events_published(): array {
    ny_ensure_content_tables();
    return ny_db()->query(
        'SELECT * FROM ny_events
          WHERE is_published = 1
          ORDER BY (event_date IS NULL),
                   CASE WHEN event_date IS NULL OR event_date >= CURDATE() THEN 0 ELSE 1 END,
                   CASE WHEN event_date >= CURDATE() THEN event_date END ASC,
                   CASE WHEN event_date <  CURDATE() THEN event_date END DESC,
                   sort_order, id'
    )->fetchAll();
}

function ny_event_by_slug(string $slug): ?array {
    ny_ensure_content_tables();
    $stmt = ny_db()->prepare('SELECT * FROM ny_events WHERE slug = ? AND is_published = 1 LIMIT 1');
    $stmt->execute([$slug]);
    return $stmt->fetch() ?: null;
}

function ny_gallery_by_section(string $slug): array {
    ny_ensure_content_tables();
    $stmt = ny_db()->prepare(
        'SELECT * FROM ny_gallery WHERE section = ? AND active = 1 ORDER BY sort_order, id'
    );
    $stmt->execute([$slug]);
    return $stmt->fetchAll();
}

/**
 * Newsletter — subscribe / unsubscribe / lookup helpers.
 * Idempotent: subscribing an already-subscribed email refreshes name/source and (if applicable) clears the unsubscribe flag.
 */
function ny_newsletter_subscribe(string $email, string $name = '', string $source = 'footer'): array {
    ny_ensure_content_tables();
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Zadejte platnou e-mailovou adresu.');
    }
    $pdo = ny_db();
    $stmt = $pdo->prepare('SELECT * FROM ny_newsletter_subscribers WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row) {
        $pdo->prepare(
            'UPDATE ny_newsletter_subscribers
                SET name = ?, source = ?, unsubscribed_at = NULL,
                    confirmed_at = COALESCE(confirmed_at, NOW())
              WHERE id = ?'
        )->execute([$name, $source, $row['id']]);
        return array_merge($row, ['name' => $name, 'source' => $source, 'unsubscribed_at' => null]);
    }
    $token = bin2hex(random_bytes(16));
    $pdo->prepare(
        'INSERT INTO ny_newsletter_subscribers (email, name, token, confirmed_at, source)
         VALUES (?, ?, ?, NOW(), ?)'
    )->execute([$email, $name, $token, $source]);
    return [
        'id'    => (int)$pdo->lastInsertId(),
        'email' => $email,
        'name'  => $name,
        'token' => $token,
    ];
}

function ny_newsletter_unsubscribe_by_token(string $token): bool {
    ny_ensure_content_tables();
    if ($token === '') return false;
    $pdo = ny_db();
    $stmt = $pdo->prepare('UPDATE ny_newsletter_subscribers SET unsubscribed_at = NOW() WHERE token = ? AND unsubscribed_at IS NULL');
    $stmt->execute([$token]);
    return $stmt->rowCount() > 0;
}

function ny_newsletter_unsubscribe_by_email(string $email): bool {
    ny_ensure_content_tables();
    $email = strtolower(trim($email));
    if ($email === '') return false;
    $pdo = ny_db();
    $stmt = $pdo->prepare('UPDATE ny_newsletter_subscribers SET unsubscribed_at = NOW() WHERE email = ? AND unsubscribed_at IS NULL');
    $stmt->execute([$email]);
    return $stmt->rowCount() > 0;
}

/**
 * Returns whether the given e-mail is an active (confirmed, non-unsubscribed)
 * newsletter recipient. Used by the profile page to render the toggle state.
 */
function ny_newsletter_is_subscribed(string $email): bool {
    ny_ensure_content_tables();
    $email = strtolower(trim($email));
    if ($email === '') return false;
    $stmt = ny_db()->prepare(
        'SELECT 1 FROM ny_newsletter_subscribers
          WHERE email = ? AND unsubscribed_at IS NULL AND confirmed_at IS NOT NULL
          LIMIT 1'
    );
    $stmt->execute([$email]);
    return (bool)$stmt->fetchColumn();
}

/**
 * Absolute base URL of the site (scheme + host + subdir). Used to build links
 * inside outgoing e-mails, where relative URLs would be useless.
 */
function ny_base_url(): string {
    // Prefer the admin-configured site URL — bulletproof against shared hosts
    // that expose a filesystem path in SCRIPT_NAME (e.g. /domains/site/novy/...).
    $cfg = trim((string)ny_setting('site_url', ''));
    if ($cfg !== '') {
        return rtrim($cfg, '/');
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    // Derive the site root from REQUEST_URI (what the browser requested)
    // rather than SCRIPT_NAME (which can be a filesystem path on some hosts).
    $uri = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?') ?: '';
    $script = rtrim(str_replace('\\', '/', dirname($uri)), '/');
    // When called from /admin/*.php, strip the trailing /admin so public links resolve.
    if (preg_match('#^(.*)/admin$#', $script, $m)) {
        $script = $m[1];
    }
    if ($script === '/' || $script === '.') $script = '';
    return $scheme . '://' . $host . $script;
}

/**
 * UTF-8 aware mailer. Uses authenticated SMTP when config.mail.smtp_host is
 * set (see config.php); otherwise falls back to PHP's mail(). From/Reply-To
 * pull from config.mail first, then optional per-call overrides in $opts.
 */
function ny_mail(string $to, string $subject, string $body, array $opts = []): bool {
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;

    $cfg      = ny_config()['mail'] ?? [];
    $s        = ny_settings_all();
    $siteName = $s['site_name'] ?: 'Studio Namasté';

    $from = trim($opts['from'] ?? '')
         ?: trim((string)($cfg['from'] ?? ''))
         ?: trim($s['mail_from'] ?? '')
         ?: trim($s['email'] ?? '');
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) return false;

    $fromName    = $opts['from_name'] ?? (trim((string)($cfg['from_name'] ?? '')) ?: $siteName);
    $encodedName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';

    $headers   = [];
    $headers[] = 'From: ' . $encodedName . ' <' . $from . '>';
    $headers[] = 'Reply-To: ' . ($opts['reply_to'] ?? $from);
    $headers[] = 'MIME-Version: 1.0';
    $html = (string)($opts['html'] ?? '');
    if ($html !== '') {
        // multipart/related( multipart/alternative(text, html), inline images… )
        $relB = 'rel_' . bin2hex(random_bytes(8));
        $altB = 'alt_' . bin2hex(random_bytes(8));
        $headers[] = 'Content-Type: multipart/related; boundary="' . $relB . '"';
        $parts   = [];
        $parts[] = '--' . $relB;
        $parts[] = 'Content-Type: multipart/alternative; boundary="' . $altB . '"';
        $parts[] = '';
        $parts[] = '--' . $altB;
        $parts[] = 'Content-Type: text/plain; charset=UTF-8';
        $parts[] = 'Content-Transfer-Encoding: base64';
        $parts[] = '';
        $parts[] = rtrim(chunk_split(base64_encode($body), 76, "\r\n"));
        $parts[] = '--' . $altB;
        $parts[] = 'Content-Type: text/html; charset=UTF-8';
        $parts[] = 'Content-Transfer-Encoding: base64';
        $parts[] = '';
        $parts[] = rtrim(chunk_split(base64_encode($html), 76, "\r\n"));
        $parts[] = '--' . $altB . '--';
        foreach ((array)($opts['inline'] ?? []) as $img) {
            $cid  = (string)$img['cid'];
            $name = (string)($img['name'] ?? $cid);
            $parts[] = '--' . $relB;
            $parts[] = 'Content-Type: ' . ($img['type'] ?? 'image/png') . '; name="' . $name . '"';
            $parts[] = 'Content-Transfer-Encoding: base64';
            $parts[] = 'Content-ID: <' . $cid . '>';
            $parts[] = 'Content-Disposition: inline; filename="' . $name . '"';
            $parts[] = '';
            $parts[] = rtrim(chunk_split(base64_encode((string)$img['data']), 76, "\r\n"));
        }
        $parts[] = '--' . $relB . '--';
        $body = implode("\r\n", $parts) . "\r\n";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
    }
    $headers[] = 'X-Mailer: PHP/' . phpversion();

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

    $smtpHost = trim((string)($cfg['smtp_host'] ?? ''));
    if ($smtpHost !== '') {
        require_once __DIR__ . '/smtp.php';
        return ny_smtp_send($to, $encodedSubject, $body, $headers, [
            'host'   => $smtpHost,
            'port'   => (int)($cfg['smtp_port'] ?? 587),
            'user'   => (string)($cfg['smtp_user'] ?? ''),
            'pass'   => (string)($cfg['smtp_pass'] ?? ''),
            'secure' => (string)($cfg['smtp_secure'] ?? 'tls'),
            'from'   => $from,
        ]);
    }

    return @mail($to, $encodedSubject, $body, implode("\r\n", $headers));
}

function ny_admin_notify_email(): string {
    $cfg = ny_config()['mail'] ?? [];
    $to  = trim((string)($cfg['admin_notify'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $s  = ny_settings_all();
        $to = trim($s['mail_admin'] ?? '') ?: trim($s['email'] ?? '');
    }
    return $to;
}

/**
 * Password reset — issue token, verify, consume. Tokens are stored as SHA-256
 * hashes so a DB dump cannot be replayed to hijack accounts.
 */
function ny_password_reset_create(int $userId, int $ttlMinutes = 60): string {
    ny_ensure_content_tables();
    $pdo = ny_db();
    // Invalidate any prior unused tokens for the same user.
    $pdo->prepare('UPDATE ny_password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
        ->execute([$userId]);
    $token = bin2hex(random_bytes(32));
    $hash  = hash('sha256', $token);
    $expires = (new DateTimeImmutable('now'))->modify('+' . $ttlMinutes . ' minutes')->format('Y-m-d H:i:s');
    $pdo->prepare(
        'INSERT INTO ny_password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)'
    )->execute([$userId, $hash, $expires]);
    return $token;
}

/**
 * Create a reset token for the user and e-mail them the reset.php link.
 * Shared by forgot.php (anonymous) and myprofile.php (logged-in member).
 */
function ny_password_reset_send(int $userId, string $email, string $displayName = ''): bool {
    $token    = ny_password_reset_create($userId);
    $link     = ny_base_url() . '/reset.php?t=' . rawurlencode($token);
    $siteName = ny_setting('site_name', 'Studio Namasté');
    $body     = "Ahoj " . ($displayName ?: 'jogíne') . ",\n\n"
              . "obdrželi jsme žádost o obnovení hesla k účtu na webu " . $siteName . ".\n\n"
              . "Nové heslo si můžete nastavit tímto odkazem (platí 60 minut):\n"
              . $link . "\n\n"
              . "Pokud jste o obnovení hesla nežádali, tento e-mail ignorujte – k účtu se nikdo nedostane.\n\n"
              . "-- \n" . $siteName;
    return ny_mail($email, 'Obnovení hesla · ' . $siteName, $body);
}

function ny_password_reset_find(string $token): ?array {
    ny_ensure_content_tables();
    if ($token === '') return null;
    $hash = hash('sha256', $token);
    $stmt = ny_db()->prepare(
        'SELECT r.*, u.email, u.display_name, u.is_guest
           FROM ny_password_resets r
           JOIN ny_users u ON u.id = r.user_id
          WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW()
          LIMIT 1'
    );
    $stmt->execute([$hash]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function ny_password_reset_consume(int $resetId, int $userId, string $newHash): void {
    $pdo = ny_db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE ny_password_resets SET used_at = NOW() WHERE id = ? AND used_at IS NULL')
            ->execute([$resetId]);
        $pdo->prepare('UPDATE ny_users SET password_hash = ? WHERE id = ?')
            ->execute([$newHash, $userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Build a "add event to Google Calendar" URL. Times are emitted in local
 * (studio) timezone and Europe/Prague is passed via ctz so imported events
 * land at the correct local time regardless of the user's account timezone.
 */
function ny_gcal_url(string $date, string $startHms, string $endHms, string $title, string $details = '', string $location = ''): string {
    $tz    = ny_config()['app']['timezone'] ?? 'Europe/Prague';
    $start = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date . ' ' . $startHms, new DateTimeZone($tz));
    $end   = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date . ' ' . $endHms,   new DateTimeZone($tz));
    if (!$start || !$end) return '';
    $fmt = 'Ymd\THis';
    return 'https://calendar.google.com/calendar/render?' . http_build_query([
        'action'   => 'TEMPLATE',
        'text'     => $title,
        'dates'    => $start->format($fmt) . '/' . $end->format($fmt),
        'ctz'      => $tz,
        'details'  => $details,
        'location' => $location,
    ], '', '&', PHP_QUERY_RFC3986);
}

/**
 * Send pre-class reminder e-mails for every booked reservation whose class
 * starts within the configured lead-time window. Idempotent: rows get
 * `reminded_at` stamped so a second cron run won't resend. Returns the number
 * of e-mails actually delivered.
 */
function ny_reminders_send_due(?int $overrideHours = null): int {
    ny_ensure_content_tables();

    $hours = $overrideHours ?? (int)ny_setting('reminder_hours', '24');
    if ($hours <= 0) return 0;

    $pdo = ny_db();
    $tz  = new DateTimeZone(ny_config()['app']['timezone'] ?? 'Europe/Prague');
    $now = new DateTimeImmutable('now', $tz);
    $end = $now->modify('+' . $hours . ' hours');

    $stmt = $pdo->prepare(
        "SELECT r.id, r.class_date, c.name, c.teacher, c.room, c.start_time, c.end_time,
                u.email, u.display_name, u.is_guest
           FROM ny_reservations r
           JOIN ny_classes c ON c.id = r.class_id
           JOIN ny_users   u ON u.id = r.user_id
          WHERE r.status = 'booked'
            AND r.reminded_at IS NULL
            AND CONCAT(r.class_date, ' ', c.start_time) BETWEEN ? AND ?"
    );
    $stmt->execute([$now->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]);

    $mark    = $pdo->prepare('UPDATE ny_reservations SET reminded_at = NOW() WHERE id = ?');
    $site    = ny_setting('site_name', 'Studio Namasté');
    $baseUrl = ny_base_url();
    $sent    = 0;

    while ($r = $stmt->fetch()) {
        // Skip rows we can't e-mail (missing / malformed address). Hosts count
        // as recipients — they gave us a validated e-mail at guest login.
        if (empty($r['email']) || !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
            $mark->execute([$r['id']]);
            continue;
        }

        $classDt = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $r['class_date'] . ' ' . $r['start_time'],
            $tz
        );
        if (!$classDt || $classDt < $now) {
            $mark->execute([$r['id']]);
            continue;
        }

        $subject = 'Připomínka lekce: ' . $r['name'] . ' – ' . $classDt->format('j. n. Y H:i');
        $body    = 'Dobrý den ' . $r['display_name'] . ",\n\n"
                 . "připomínáme si Vaši rezervaci lekce:\n\n"
                 . $r['name'] . "\n"
                 . 'Datum: ' . $classDt->format('j. n. Y') . "\n"
                 . 'Čas: ' . substr($r['start_time'], 0, 5) . ' – ' . substr($r['end_time'], 0, 5) . "\n"
                 . 'Lektor: ' . $r['teacher'] . "\n"
                 . ($r['room'] ? 'Sál: ' . $r['room'] . "\n" : '')
                 . "\nRezervaci můžete spravovat na " . $baseUrl . "/myprofile.php\n"
                 . "\nTěšíme se na Vás!\n" . $site;

        if (ny_mail($r['email'], $subject, $body)) {
            $mark->execute([$r['id']]);
            $sent++;
        }
    }
    return $sent;
}

function ny_gallery_active_grouped(): array {
    ny_ensure_content_tables();
    $rows = ny_db()->query(
        'SELECT * FROM ny_gallery WHERE active = 1 ORDER BY section, sort_order, id'
    )->fetchAll();
    $out = [];
    foreach (ny_gallery_sections() as $slug => $label) {
        $out[$slug] = ['label' => $label, 'items' => []];
    }
    foreach ($rows as $r) {
        $slug = $r['section'] ?: 'studio';
        if (!isset($out[$slug])) {
            $out[$slug] = ['label' => ucfirst($slug), 'items' => []];
        }
        $out[$slug]['items'][] = $r;
    }
    return $out;
}
