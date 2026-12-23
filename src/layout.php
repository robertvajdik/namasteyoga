<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/i18n.php';

function e(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ny_flash_set(string $type, string $msg): void {
    ny_session_start();
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function ny_flash_get(): array {
    ny_session_start();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function ny_redirect(string $to): void {
    header('Location: ' . $to);
    exit;
}

/**
 * Bot-resistant email rendering. Emits <a class="email-obf" data-e="{base64}"> whose href
 * gets rewritten to mailto: by JS on load. The no-JS fallback shows "user (at) domain (dot) tld".
 */
function ny_email_obf(?string $email, string $iconHtml = '', array $attrs = []): string {
    $email = trim((string)$email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return '';
    [$user, $domain] = explode('@', $email, 2);
    $parts    = explode('.', $domain);
    $tld      = array_pop($parts);
    $mid      = implode('.', $parts);
    $fallback = e($user) . ' <span class="email-at" aria-hidden="true">(at)</span> ' . e($mid) . ' <span class="email-dot" aria-hidden="true">(dot)</span> ' . e($tld);
    $data      = base64_encode($email);
    $extraClass = '';
    $extra      = '';
    foreach ($attrs as $k => $v) {
        if ($k === 'class') { $extraClass = ' ' . (string)$v; continue; }
        $extra .= ' ' . e((string)$k) . '="' . e((string)$v) . '"';
    }
    return '<a href="#" class="email-obf' . e($extraClass) . '" data-e="' . e($data) . '" rel="nofollow"' . $extra . '>'
         . $iconHtml
         . '<span class="email-text">' . $fallback . '</span>'
         . '</a>';
}

/**
 * Bot-resistant phone rendering. Emits <a class="phone-obf" data-p="{base64}"> whose
 * href gets rewritten to tel: by JS on load. Decoy letters are interleaved into the
 * visible digits inside display:none spans so a scraper reading innerHTML/textContent
 * sees garbled text, while humans and copy-paste still see the original formatted number.
 */
function ny_phone_obf(?string $phone, string $iconHtml = '', array $attrs = []): string {
    $phone = trim((string)$phone);
    if ($phone === '') return '';
    $compact = preg_replace('/\s+/', '', $phone);
    if ($compact === '') return '';
    $decoy = ['xq', 'wv', 'fz', 'bp', 'jm', 'kg', 'nh', 'ry', 'ct', 'ld'];
    $visible = '';
    $len = mb_strlen($phone);
    for ($i = 0; $i < $len; $i++) {
        $visible .= e(mb_substr($phone, $i, 1));
        if ($i < $len - 1) {
            $visible .= '<span class="phone-noise" aria-hidden="true">' . e($decoy[$i % count($decoy)]) . '</span>';
        }
    }
    $data      = base64_encode($compact);
    $extraClass = '';
    $extra      = '';
    foreach ($attrs as $k => $v) {
        if ($k === 'class') { $extraClass = ' ' . (string)$v; continue; }
        $extra .= ' ' . e((string)$k) . '="' . e((string)$v) . '"';
    }
    return '<a href="#" class="phone-obf' . e($extraClass) . '" data-p="' . e($data) . '" rel="nofollow"' . $extra . '>'
         . $iconHtml
         . '<span class="phone-text">' . $visible . '</span>'
         . '</a>';
}

/**
 * Strip diacritics and anything outside a safe ASCII set – some banking apps
 * reject SPAYD payloads with non-ASCII characters in MSG.
 */
function ny_ascii(string $s): string {
    $s = strtr($s, [
        'á'=>'a','č'=>'c','ď'=>'d','é'=>'e','ě'=>'e','í'=>'i','ň'=>'n','ó'=>'o','ř'=>'r','š'=>'s','ť'=>'t','ú'=>'u','ů'=>'u','ý'=>'y','ž'=>'z',
        'Á'=>'A','Č'=>'C','Ď'=>'D','É'=>'E','Ě'=>'E','Í'=>'I','Ň'=>'N','Ó'=>'O','Ř'=>'R','Š'=>'S','Ť'=>'T','Ú'=>'U','Ů'=>'U','Ý'=>'Y','Ž'=>'Z',
        'ä'=>'a','ö'=>'o','ü'=>'u','ľ'=>'l','ĺ'=>'l','ŕ'=>'r','ô'=>'o','Ä'=>'A','Ö'=>'O','Ü'=>'U','Ľ'=>'L','Ĺ'=>'L','Ŕ'=>'R','Ô'=>'O','ß'=>'ss',
        '–'=>'-','—'=>'-',
    ]);
    if (class_exists('Normalizer')) {
        $n = Normalizer::normalize($s, Normalizer::FORM_D);
        if ($n !== false) $s = preg_replace('/\p{Mn}+/u', '', $n);
    }
    $s = preg_replace('/[^A-Za-z0-9 .,\-]/', '', $s);
    return trim(preg_replace('/ +/', ' ', $s));
}

/**
 * SPAYD (Short Payment Descriptor) – the Czech QR platba payload.
 * Amount optional; when null the QR still works for a free-form transfer.
 */
function ny_spayd(string $iban, ?float $amount, string $msg): string {
    $iban  = preg_replace('/\s+/', '', strtoupper($iban));
    $parts = ['SPD*1.0*ACC:' . $iban];
    if ($amount !== null && $amount > 0) {
        $parts[] = 'AM:' . number_format($amount, 2, '.', '');
    }
    $parts[] = 'CC:CZK';
    $clean = trim(ny_ascii($msg));
    if ($clean !== '') {
        $parts[] = 'MSG:' . substr($clean, 0, 60);
    }
    return implode('*', $parts);
}

/**
 * Extract an integer CZK amount from a free-form price string like "250 Kč" or "2 200 Kč".
 * Returns null when there is no numeric content.
 */
function ny_price_amount(?string $price): ?int {
    $digits = preg_replace('/[^0-9]/', '', (string)$price);
    if ($digits === '' || $digits === null) return null;
    return (int)$digits;
}

/**
 * reCAPTCHA v3 – returns true when disabled (no keys), or verified with a good score.
 * Fails closed (returns false) if the API cannot be reached and keys ARE configured.
 */
function ny_recaptcha_verify(?string $token, string $action, float $minScore = 0.5): bool {
    $secret = trim((string)ny_setting('recaptcha_secret'));
    if ($secret === '') return true; // not configured — treat as disabled
    if (!$token) return false;

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content'       => http_build_query([
                'secret'   => $secret,
                'response' => $token,
                'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
            ]),
            'timeout'       => 5,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents('https://www.google.com/recaptcha/api/siteverify', false, $ctx);
    if ($raw === false) return false;
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['success'])) return false;
    if (isset($data['action']) && $data['action'] !== $action) return false;
    $score = isset($data['score']) ? (float)$data['score'] : 0.0;
    return $score >= $minScore;
}

/**
 * Lightweight offline "human check" — a math question stored in the session.
 * Runs independently of reCAPTCHA so the form is still protected on installs
 * where the reCAPTCHA keys are not filled in.
 */
function ny_captcha_generate(string $scope): array {
    ny_session_start();
    $a = random_int(2, 9);
    $b = random_int(2, 9);
    $_SESSION['captcha'][$scope] = $a + $b;
    return ['a' => $a, 'b' => $b];
}

function ny_captcha_verify(string $scope, string $answer): bool {
    ny_session_start();
    $expected = $_SESSION['captcha'][$scope] ?? null;
    unset($_SESSION['captcha'][$scope]);
    if ($expected === null || $answer === '') return false;
    return (int)$answer === (int)$expected;
}

/**
 * Renders the math "human check" from ny_captcha_generate() as a styled box.
 */
function ny_captcha_field(string $label, array $captcha, string $extraClass = ''): void {
    $id = 'captcha-' . bin2hex(random_bytes(3));
    ?>
    <div class="captcha-field<?= $extraClass !== '' ? ' ' . e($extraClass) : '' ?>">
        <label for="<?= $id ?>" class="captcha-label">
            <svg class="captcha-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m8.5 12 2.5 2.5 4.5-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <?= e($label) ?>
        </label>
        <div class="captcha-row">
            <span class="captcha-eq"><?= (int)$captcha['a'] ?> + <?= (int)$captcha['b'] ?> =</span>
            <input id="<?= $id ?>" type="text" name="captcha" inputmode="numeric" pattern="[0-9]+" maxlength="3" autocomplete="off" required placeholder="?">
        </div>
    </div>
    <?php
}

function ny_week_start(?string $iso): DateTimeImmutable {
    $ref = $iso ? new DateTimeImmutable($iso) : new DateTimeImmutable('today');
    $dow = (int)$ref->format('N');
    return $ref->modify('-' . ($dow - 1) . ' days')->setTime(0, 0, 0);
}

/**
 * Book a class for a user. Shared by reserve.php and the auto-book flow after
 * a guest signs in from a class card. Returns ['ok' => true, 'class' => row,
 * 'date' => DateTimeImmutable] on success, or ['ok' => false, 'msg' => string]
 * on any validation / capacity / DB error.
 */
/**
 * Loose categorization by class name → design's category colour set and
 * cenik_open_* price slot. Shared between the schedule UI and the backend
 * reserve flow so credit charges use the same price the UI displays.
 */
function ny_category(string $name): string {
    $n = mb_strtolower($name);
    if (str_contains($n, 'pilates'))      return 'pilates';
    // Massage + physio slots share one category: they are booked from
    // masaze.php and never show attendee rosters.
    if (str_contains($n, 'masáž') || str_contains($n, 'masaz') || str_contains($n, 'massage')
        || str_contains($n, 'fyzio') || str_contains($n, 'physio')) return 'massage';
    if (str_contains($n, 'workshop'))     return 'workshop';
    if (str_contains($n, 'individ'))      return 'individual';
    return 'yoga';
}

/**
 * Massage / physio slot (admin → Masáže – termíny) rather than a group class.
 * Falls back to the name check for rows read before the kind column existed.
 */
function ny_is_therapy_class(array $class): bool {
    if (isset($class['kind'])) {
        return $class['kind'] === 'therapy';
    }
    return ny_category((string)($class['name'] ?? '')) === 'massage';
}

function ny_class_price(string $name): ?string {
    $cat = ny_category($name);
    if ($cat === 'workshop' || $cat === 'individual' || $cat === 'massage') {
        return null;
    }
    $n = mb_strtolower($name);
    $i = 1;
    if (str_contains($n, 'fly'))                                                $i = 5;
    elseif (str_contains($n, 'wall'))                                           $i = 6;
    elseif (str_contains($n, 'děts') || str_contains($n, 'dets') || str_contains($n, 'kids') || str_contains($n, 'child')) $i = 4;
    $s = ny_settings_all();
    $o = trim((string)($s['cenik_open_' . $i . '_amount'] ?? ''));
    return $o !== '' ? $o : t('cenik.open.' . $i . '.amount');
}

/**
 * Discount for members paying a class with credits (Kč off the drop-in price),
 * editable in admin → Nastavení → Kredit.
 */
/**
 * Where reserve.php / cancel.php / login.php send the user back to. Only
 * whitelisted page keys are accepted so the param can't be an open redirect.
 */
function ny_booking_return_url(string $return, string $classDate = ''): string {
    if ($return === 'masaze') {
        return 'masaze.php#terminy';
    }
    if ($return === 'myprofile') {
        return 'myprofile.php#upcoming';
    }
    return $classDate !== '' ? 'rezervace.php?week=' . rawurlencode($classDate) : 'rezervace.php';
}

function ny_credit_discount(): int {
    return max(0, (int)ny_setting('credit_discount_kc', '10'));
}

function ny_credit_price(int $priceKc): int {
    return max(0, $priceKc - ny_credit_discount());
}

function ny_reserve_class(int $userId, int $classId, string $classDate, string $paymentMethod = 'none'): array {
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $classDate);
    if (!$classId || !$dateObj || $dateObj->format('Y-m-d') !== $classDate) {
        return ['ok' => false, 'msg' => t('reserve.err.invalid')];
    }
    if ($dateObj < new DateTimeImmutable('today')) {
        return ['ok' => false, 'msg' => t('reserve.err.past')];
    }
    if (!in_array($paymentMethod, ['none', 'qr', 'credits', 'other'], true)) {
        $paymentMethod = 'none';
    }
    $pdo = ny_db();
    $pdo->beginTransaction();
    try {
        $c = $pdo->prepare('SELECT * FROM ny_classes WHERE id = ? AND active = 1 FOR UPDATE');
        $c->execute([$classId]);
        $class = $c->fetch();
        if (!$class) {
            throw new RuntimeException(t('reserve.err.not_found'));
        }
        if ((int)$class['day_of_week'] !== (int)$dateObj->format('N')) {
            throw new RuntimeException(t('reserve.err.day_mismatch'));
        }
        // Outside the class's validity window (e.g. a one-off massage slot).
        if ((!empty($class['starts_on']) && $classDate < $class['starts_on'])
            || (!empty($class['ends_on']) && $classDate > $class['ends_on'])) {
            throw new RuntimeException(t('reserve.err.not_found'));
        }
        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM ny_reservations
              WHERE class_id = ? AND class_date = ? AND status = 'booked' FOR UPDATE"
        );
        $countStmt->execute([$classId, $classDate]);
        $occupied = (int)$countStmt->fetchColumn() + ny_class_blocked_seats($classId, $classDate, true);
        if ($occupied >= (int)$class['capacity']) {
            throw new RuntimeException(t('reserve.err.full'));
        }
        // Price snapshot – free-form "250 Kč" strings reduce to the integer koruna.
        $priceStr = trim((string)($class['price'] ?? ''));
        if ($priceStr === '' && !ny_is_therapy_class($class)) {
            $priceStr = (string)ny_class_price((string)$class['name']);
        }
        $priceKc = ny_price_amount($priceStr) ?? 0;

        // Only an *active* credit-paid booking counts as paid. A cancelled one
        // was already refunded, so a re-book must pay again – otherwise
        // book → cancel → book → cancel would mint credit on every cycle.
        $exists = $pdo->prepare(
            "SELECT status, payment_method, price_kc FROM ny_reservations
              WHERE user_id = ? AND class_id = ? AND class_date = ?
              FOR UPDATE"
        );
        $exists->execute([$userId, $classId, $classDate]);
        $prev = $exists->fetch();
        $alreadyPaid = $prev && $prev['status'] === 'booked' && $prev['payment_method'] === 'credits';
        if ($alreadyPaid) {
            // Keep the original payment snapshot so a later cancel refunds
            // exactly what was charged (and a re-book can't drop the refund).
            $paymentMethod = 'credits';
            $priceKc       = (int)$prev['price_kc'];
        } elseif ($paymentMethod === 'credits') {
            if ($priceKc <= 0) {
                throw new RuntimeException(t('reserve.err.no_price'));
            }
            $priceKc = ny_credit_price($priceKc);
            ny_credit_apply(
                $userId,
                -$priceKc,
                'reservation',
                'reservation',
                null,
                (string)$class['name'] . ' · ' . $classDate
            );
        }

        $ins = $pdo->prepare(
            "INSERT INTO ny_reservations (user_id, class_id, class_date, status, payment_method, price_kc)
             VALUES (?, ?, ?, 'booked', ?, ?)
             ON DUPLICATE KEY UPDATE status = 'booked',
                                     payment_method = VALUES(payment_method),
                                     price_kc = VALUES(price_kc),
                                     created_at = CURRENT_TIMESTAMP"
        );
        $ins->execute([$userId, $classId, $classDate, $paymentMethod, $priceKc]);
        $pdo->commit();
        return ['ok' => true, 'class' => $class, 'date' => $dateObj, 'payment_method' => $paymentMethod, 'price_kc' => $priceKc];
    } catch (Throwable $ex) {
        $pdo->rollBack();
        return ['ok' => false, 'msg' => $ex->getMessage()];
    }
}

/**
 * Seats an admin has blocked for one class occurrence (see ny_class_blocks).
 * Pass $lock inside a transaction to serialise against ny_class_block_change().
 */
function ny_class_blocked_seats(int $classId, string $classDate, bool $lock = false): int {
    $stmt = ny_db()->prepare(
        'SELECT seats FROM ny_class_blocks WHERE class_id = ? AND class_date = ?' . ($lock ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$classId, $classDate]);
    return (int)$stmt->fetchColumn();
}

/**
 * Admin: block (+delta) or release (-delta) places in a class occurrence.
 * Never blocks beyond the free capacity and never goes below zero.
 * Returns ['ok' => bool, 'seats' => int, 'msg' => string].
 */
function ny_class_block_change(int $classId, string $classDate, int $delta, int $adminId): array {
    $pdo = ny_db();
    $pdo->beginTransaction();
    try {
        $c = $pdo->prepare('SELECT capacity FROM ny_classes WHERE id = ? FOR UPDATE');
        $c->execute([$classId]);
        $capacity = $c->fetchColumn();
        if ($capacity === false) {
            throw new RuntimeException(t('reserve.err.not_found'));
        }
        $seats = ny_class_blocked_seats($classId, $classDate, true);
        $cnt = $pdo->prepare(
            "SELECT COUNT(*) FROM ny_reservations
              WHERE class_id = ? AND class_date = ? AND status = 'booked'"
        );
        $cnt->execute([$classId, $classDate]);
        $booked = (int)$cnt->fetchColumn();

        $new = max(0, $seats + $delta);
        if ($delta > 0 && $booked + $new > (int)$capacity) {
            throw new RuntimeException(t('rezervace.block.err.full'));
        }
        $pdo->prepare(
            'INSERT INTO ny_class_blocks (class_id, class_date, seats, updated_by) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE seats = VALUES(seats), updated_by = VALUES(updated_by)'
        )->execute([$classId, $classDate, $new, $adminId]);
        $pdo->commit();
        return ['ok' => true, 'seats' => $new, 'msg' => ''];
    } catch (Throwable $ex) {
        $pdo->rollBack();
        return ['ok' => false, 'seats' => 0, 'msg' => $ex->getMessage()];
    }
}

/**
 * Cancel a reservation. If the slot was paid with credits, the amount is
 * refunded automatically in the same transaction so the ledger stays clean.
 * Returns ['ok' => bool, 'refunded_kc' => int].
 */
function ny_cancel_reservation(int $userId, int $classId, string $classDate): array {
    $pdo = ny_db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT id, payment_method, price_kc, status
               FROM ny_reservations
              WHERE user_id = ? AND class_id = ? AND class_date = ?
              FOR UPDATE"
        );
        $stmt->execute([$userId, $classId, $classDate]);
        $row = $stmt->fetch();
        if (!$row || $row['status'] !== 'booked') {
            $pdo->commit();
            return ['ok' => false, 'refunded_kc' => 0];
        }
        $pdo->prepare("UPDATE ny_reservations SET status = 'cancelled' WHERE id = ?")
            ->execute([$row['id']]);
        $refunded = 0;
        if ($row['payment_method'] === 'credits' && (int)$row['price_kc'] > 0) {
            $refunded = (int)$row['price_kc'];
            ny_credit_apply(
                $userId,
                $refunded,
                'refund',
                'reservation',
                (int)$row['id'],
                'Zrušení lekce · ' . $classDate
            );
        }
        $pdo->commit();
        return ['ok' => true, 'refunded_kc' => $refunded];
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/**
 * Minimal inline-SVG helper for Lucide-style icons (matches the design's stroke look).
 */
function ny_icon(string $name, int $size = 18): string {
    $paths = [
        'phone'     => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.8a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.28-1.28a2 2 0 0 1 2.11-.45c.9.34 1.84.57 2.8.7A2 2 0 0 1 22 16.92z"/>',
        'mail'      => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
        'facebook'  => '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
        'instagram' => '<rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/>',
        'youtube'   => '<path d="M22.54 6.42a2.78 2.78 0 0 0-1.94-2C18.88 4 12 4 12 4s-6.88 0-8.6.46a2.78 2.78 0 0 0-1.94 2A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.4 19c1.72.46 8.6.46 8.6.46s6.88 0 8.6-.46a2.78 2.78 0 0 0 1.94-2 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.33z"/><polygon points="9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02"/>',
        'search'    => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'chevron-left'  => '<polyline points="15 18 9 12 15 6"/>',
        'chevron-right' => '<polyline points="9 18 15 12 9 6"/>',
        'chevron-down'  => '<polyline points="6 9 12 15 18 9"/>',
        'image'     => '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
        'calendar'  => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'user'      => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'log-out'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'menu'      => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'close'     => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'clock'     => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'map-pin'   => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'tag'       => '<path d="M20.59 13.41L13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'lock'      => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'qr-code'   => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><line x1="14" y1="14" x2="14" y2="17"/><line x1="17" y1="14" x2="17" y2="21"/><line x1="20" y1="17" x2="20" y2="21"/><line x1="14" y1="20" x2="17" y2="20"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true">' . $p . '</svg>';
}

/**
 * Emit HTTP security headers. Must be called before any output.
 * CSP is tuned for our own inline scripts + Google Fonts + optional GA + OSM map iframe.
 */
function ny_send_security_headers(): void {
    if (PHP_SAPI === 'cli' || headers_sent()) return;

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    $csp = [
        "default-src 'self'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
        "img-src 'self' data:",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net",
        "font-src 'self' https://fonts.gstatic.com",
        "script-src 'self' 'unsafe-inline' https://www.googletagmanager.com https://www.google-analytics.com https://www.google.com https://www.gstatic.com https://cdn.jsdelivr.net",
        "connect-src 'self' https://www.google-analytics.com https://region1.google-analytics.com https://www.google.com",
        "frame-src 'self' https://www.openstreetmap.org https://www.google.com https://www.youtube-nocookie.com https://www.youtube.com",
        "object-src 'none'",
    ];
    header('Content-Security-Policy: ' . implode('; ', $csp));
}

function ny_render_header(string $title, string $active = '', array $opts = []): void {
    ny_send_security_headers();
    $user       = ny_current_user();
    $bare       = !empty($opts['bare']);
    $overlayHdr = !empty($opts['overlay']);
    $noindex    = !empty($opts['noindex']);

    $s        = ny_settings_all();
    $siteName = $s['site_name'] ?: 'Studio Namasté';
    $phone    = $s['phone'];
    $email    = $s['email'];
    $address  = $s['address'];
    $fbUrl    = $s['facebook_url'];
    $igUrl    = $s['instagram_url'];
    $ytUrl    = $s['youtube_url'];
    $gaId     = trim($s['ga_id']);
    $mapLat   = $s['map_lat'];
    $mapLon   = $s['map_lon'];
    $lang = ny_lang();

    $defaultDesc = trim((string)($s['meta_description'] ?? ''))
        ?: 'Studio Namasté Yoga v Uherském Brodě – jóga, pilates, masáže a individuální lekce pro začátečníky i pokročilé.';
    $desc    = trim((string)($opts['description'] ?? '')) ?: $defaultDesc;
    $kw      = trim((string)($s['meta_keywords'] ?? ''));
    $ogImg   = trim((string)($opts['og_image'] ?? ''))
        ?: trim((string)($s['og_image'] ?? ''))
        ?: 'assets/logo_namasteyoga.png';

    $baseUrl = rtrim(ny_base_url(), '/');
    // Canonical URL: strip tracking + session params so crawlers consolidate
    // signals under one URL regardless of how visitors arrived.
    $reqUri   = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $reqPath  = strtok($reqUri, '?') ?: '/';
    $queryIn  = (string)parse_url($reqUri, PHP_URL_QUERY);
    $cleanQS  = '';
    if ($queryIn !== '') {
        parse_str($queryIn, $qs);
        $drop = ['lang','utm_source','utm_medium','utm_campaign','utm_term','utm_content','fbclid','gclid','mc_cid','mc_eid','ref','ref_src'];
        foreach ($drop as $k) unset($qs[$k]);
        if ($qs) $cleanQS = '?' . http_build_query($qs);
    }
    $canonical = $opts['canonical'] ?? ($baseUrl . $reqPath . $cleanQS);
    $ogImageAbs = preg_match('#^https?://#i', $ogImg) ? $ogImg : ($baseUrl . '/' . ltrim($ogImg, '/'));
    $ogImageType = match (strtolower((string)pathinfo($ogImg, PATHINFO_EXTENSION))) {
        'jpg','jpeg' => 'image/jpeg',
        'png'        => 'image/png',
        'webp'       => 'image/webp',
        'gif'        => 'image/gif',
        default      => 'image/png',
    };
    $ogImageAlt = trim((string)($opts['og_image_alt'] ?? ($siteName . ' – ' . $title)));
    $ogLocale = ($lang === 'cs') ? 'cs_CZ' : (($lang === 'en') ? 'en_US' : $lang);

    $langs = function_exists('ny_langs') ? array_keys(ny_langs()) : [$lang];
    // Canonical base for hreflang alternates — strip any ?lang= so we can
    // append a fresh one per language cleanly.
    $hrefBase = $baseUrl . $reqPath . $cleanQS;
    $preloadImg = trim((string)($opts['preload_image'] ?? ''));
    ?><!doctype html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e($siteName) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if ($kw !== ''): ?>
<meta name="keywords" content="<?= e($kw) ?>">
<?php endif; ?>
<meta name="theme-color" content="#5F9187">
<?php if ($noindex): ?>
<meta name="robots" content="noindex, nofollow">
<?php else: ?>
<meta name="robots" content="index, follow, max-image-preview:large">
<?php endif; ?>

<link rel="canonical" href="<?= e($canonical) ?>">
<?php foreach ($langs as $lc):
    $sep  = str_contains($hrefBase, '?') ? '&' : '?';
    $altH = $hrefBase . $sep . 'lang=' . $lc;
?>
<link rel="alternate" hreflang="<?= e($lc) ?>" href="<?= e($altH) ?>">
<?php endforeach; ?>
<link rel="alternate" hreflang="x-default" href="<?= e($canonical) ?>">

<meta property="og:title"            content="<?= e($title) ?> · <?= e($siteName) ?>">
<meta property="og:description"      content="<?= e($desc) ?>">
<meta property="og:type"             content="website">
<meta property="og:site_name"        content="<?= e($siteName) ?>">
<meta property="og:url"              content="<?= e($canonical) ?>">
<meta property="og:locale"           content="<?= e($ogLocale) ?>">
<?php foreach ($langs as $lc): if ($lc === $lang) continue; ?>
<meta property="og:locale:alternate" content="<?= e(($lc === 'cs') ? 'cs_CZ' : (($lc === 'en') ? 'en_US' : $lc)) ?>">
<?php endforeach; ?>
<meta property="og:image"            content="<?= e($ogImageAbs) ?>">
<meta property="og:image:type"       content="<?= e($ogImageType) ?>">
<meta property="og:image:alt"        content="<?= e($ogImageAlt) ?>">
<meta name="twitter:card"            content="summary_large_image">
<meta name="twitter:title"           content="<?= e($title) ?> · <?= e($siteName) ?>">
<meta name="twitter:description"     content="<?= e($desc) ?>">
<meta name="twitter:image"           content="<?= e($ogImageAbs) ?>">
<meta name="twitter:image:alt"       content="<?= e($ogImageAlt) ?>">

<link rel="icon" href="<?= e($baseUrl) ?>/favicon.ico" sizes="48x48">
<link rel="icon" href="<?= e($baseUrl) ?>/favicon-48.png" type="image/png" sizes="48x48">
<link rel="icon" href="<?= e($baseUrl) ?>/favicon-96.png" type="image/png" sizes="96x96">
<link rel="icon" href="<?= e($baseUrl) ?>/favicon-192.png" type="image/png" sizes="192x192">
<link rel="apple-touch-icon" href="<?= e($baseUrl) ?>/apple-touch-icon.png" sizes="180x180">
<?php if ($preloadImg !== ''):
    $preloadAbs = preg_match('#^https?://#i', $preloadImg) ? $preloadImg : ($baseUrl . '/' . ltrim($preloadImg, '/'));
?>
<link rel="preload" as="image" href="<?= e($preloadAbs) ?>" fetchpriority="high">
<?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@300;400;600;700&family=Playfair+Display:ital,wght@0,400;0,700;0,800;0,900;1,400&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css?v=<?= e((string)(@filemtime(__DIR__ . '/../style.css') ?: time())) ?>">

<?php
$sameAs    = array_values(array_filter([$fbUrl, $igUrl, $ytUrl], static fn($u) => trim((string)$u) !== ''));
$ldOpening = trim((string)($s['opening'] ?? '')) ?: 'Mo-Su';
$logoAbs   = $baseUrl . '/assets/logo_namasteyoga.png';
$business = [
    '@type'     => 'HealthAndBeautyBusiness',
    '@id'       => $baseUrl . '/#business',
    'name'      => $siteName,
    'url'       => $baseUrl . '/',
    'logo'      => $logoAbs,
    'image'     => $ogImageAbs,
    'telephone' => $phone,
    'email'     => $email,
    'address'   => [
        '@type'           => 'PostalAddress',
        'streetAddress'   => $address,
        'addressLocality' => 'Uherský Brod',
        'addressCountry'  => 'CZ',
    ],
    'geo' => ['@type' => 'GeoCoordinates', 'latitude' => $mapLat, 'longitude' => $mapLon],
    'openingHours'       => $ldOpening,
    'priceRange'         => '$$',
    'areaServed'         => 'Uherský Brod',
    'currenciesAccepted' => 'CZK',
    'paymentAccepted'    => 'Cash, Credit Card, Bank Transfer',
    'knowsLanguage'      => $langs,
];
if ($sameAs) { $business['sameAs'] = $sameAs; }

$website = [
    '@type'    => 'WebSite',
    '@id'      => $baseUrl . '/#website',
    'url'      => $baseUrl . '/',
    'name'     => $siteName,
    'inLanguage' => $lang,
    'publisher'  => ['@id' => $baseUrl . '/#business'],
    'potentialAction' => [
        '@type'       => 'SearchAction',
        'target'      => $baseUrl . '/rezervace?q={search_term_string}',
        'query-input' => 'required name=search_term_string',
    ],
];

$graph = [$business, $website];

if (!empty($opts['breadcrumbs']) && is_array($opts['breadcrumbs'])) {
    $items = [];
    foreach ($opts['breadcrumbs'] as $i => $bc) {
        $url  = (string)($bc['url']  ?? '');
        $name = (string)($bc['name'] ?? '');
        if ($name === '') continue;
        $abs = preg_match('#^https?://#i', $url) ? $url : ($baseUrl . '/' . ltrim($url, '/'));
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $i + 1,
            'name'     => $name,
            'item'     => $abs,
        ];
    }
    if ($items) {
        $graph[] = [
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }
}
?>
<script type="application/ld+json">
<?= json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>

<?php if ($gaId !== '' && preg_match('/^G-[A-Z0-9]+$/i', $gaId)): ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($gaId) ?>"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', <?= json_encode($gaId) ?>, { anonymize_ip: true });
</script>
<?php endif; ?>
<?php $rcSite = trim((string)($s['recaptcha_site'] ?? '')); if ($rcSite !== ''): ?>
<script src="https://www.google.com/recaptcha/api.js?render=<?= e($rcSite) ?>" async defer></script>
<script>
(function () {
    var siteKey = <?= json_encode($rcSite) ?>;
    function inject(form) {
        if (form.dataset.recaptchaBound) return;
        form.dataset.recaptchaBound = '1';
        var action = form.getAttribute('data-recaptcha');
        form.addEventListener('submit', function (e) {
            if (form.dataset.recaptchaReady === '1') return;
            e.preventDefault();
            if (typeof grecaptcha === 'undefined') { form.dataset.recaptchaReady = '1'; form.submit(); return; }
            // Safety net: if reCAPTCHA hangs or rejects (bad key, domain mismatch,
            // network block), submit the form anyway so the user sees a real
            // server-side error instead of a dead button.
            var submitted = false;
            var fallback = setTimeout(function () {
                if (submitted) return;
                submitted = true;
                form.dataset.recaptchaReady = '1';
                form.submit();
            }, 4000);
            grecaptcha.ready(function () {
                grecaptcha.execute(siteKey, { action: action }).then(function (token) {
                    if (submitted) return;
                    submitted = true;
                    clearTimeout(fallback);
                    var input = form.querySelector('input[name="g-recaptcha-response"]');
                    if (!input) {
                        input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'g-recaptcha-response';
                        form.appendChild(input);
                    }
                    input.value = token;
                    form.dataset.recaptchaReady = '1';
                    form.submit();
                }).catch(function () {
                    if (submitted) return;
                    submitted = true;
                    clearTimeout(fallback);
                    form.dataset.recaptchaReady = '1';
                    form.submit();
                });
            });
        });
    }
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form[data-recaptcha]').forEach(inject);
    });
})();
</script>
<?php endif; ?>
</head>
<body<?= $overlayHdr ? ' class="has-overlay-header"' : '' ?>>
<?php if (($notice = ny_active_notice()) !== ''): ?>
<div class="site-notice" role="status"><?= nl2br(e($notice)) ?></div>
<?php endif; ?>
<header class="site-header<?= $overlayHdr ? ' overlay' : '' ?>">
    <div class="topbar">
        <?= ny_phone_obf($phone, ny_icon('phone', 14) . ' ') ?>
        <?= ny_email_obf($email, ny_icon('mail', 14) . ' ', ['class' => 'topbar-mail']) ?>
        <span class="spacer"></span>
        <?php if ($fbUrl): ?><a href="<?= e($fbUrl) ?>" aria-label="Facebook" target="_blank" rel="noopener"><?= ny_icon('facebook', 15) ?></a><?php endif; ?>
        <?php if ($igUrl): ?><a href="<?= e($igUrl) ?>" aria-label="Instagram" target="_blank" rel="noopener"><?= ny_icon('instagram', 15) ?></a><?php endif; ?>
        <?php if ($ytUrl): ?><a href="<?= e($ytUrl) ?>" aria-label="YouTube" target="_blank" rel="noopener"><?= ny_icon('youtube', 15) ?></a><?php endif; ?>
        <div class="lang-switch" role="group" aria-label="Language">
            <?php foreach (ny_langs() as $lc => $lLabel): ?>
                <a href="<?= e(ny_lang_url($lc)) ?>" class="<?= $lang === $lc ? 'is-active' : '' ?>" hreflang="<?= e($lc) ?>"><?= e(strtoupper($lc)) ?></a>
            <?php endforeach; ?>
        </div>
        <div class="header-user">
            <?php if ($user): ?>
                <a class="header-user-link" href="myprofile.php" title="Moje rezervace">
                    <?php if (!empty($user['avatar'])): ?>
                        <span class="user-avatar"><img src="assets/avatars/<?= e(rawurlencode($user['avatar'])) ?>" alt=""></span>
                    <?php else: ?>
                        <span class="user-avatar"><?= e(mb_strtoupper(mb_substr((string)$user['display_name'], 0, 1))) ?></span>
                    <?php endif; ?>
                    <span class="header-user-name"><?= e($user['display_name']) ?><?php if ((int)$user['is_guest'] === 1): ?> <em><?= e(t('user.guest')) ?></em><?php endif; ?></span>
                </a>
                <?php if (ny_is_admin($user)): ?>
                    <a class="header-user-icon" href="admin/index.php" title="<?= e(t('user.admin')) ?>"><?= ny_icon('settings', 16) ?></a>
                <?php endif; ?>
                <a class="header-user-icon" href="logout.php" title="<?= e(t('user.logout')) ?>"><?= ny_icon('log-out', 16) ?></a>
            <?php else: ?>
                <a class="header-user-icon" href="login.php" title="<?= e(t('user.login')) ?>"><?= ny_icon('user', 15) ?> <span><?= e(t('user.login')) ?></span></a>
            <?php endif; ?>
        </div>
    </div>
    <div class="band">
        <a class="logo" href="index.php"><img src="assets/logo_namasteyoga.png" alt="<?= e($siteName) ?>"></a>
        <input type="checkbox" id="nav-toggle" class="nav-toggle-input" aria-hidden="true" autocomplete="off">
        <label for="nav-toggle" class="nav-toggle" aria-label="Menu" role="button" tabindex="0">
            <span class="nav-toggle-open"><?= ny_icon('menu', 22) ?></span>
            <span class="nav-toggle-close"><?= ny_icon('close', 22) ?></span>
        </label>
        <label for="nav-toggle" class="nav-backdrop" aria-hidden="true" tabindex="-1"></label>
        <nav id="site-nav">
            <label for="nav-toggle" class="nav-panel-close" aria-label="<?= e(t('nav.close') ?: 'Zavřít') ?>" tabindex="0"><?= ny_icon('close', 20) ?></label>
            <a href="index.php" class="nav-panel-logo" aria-label="<?= e($siteName) ?>"><img src="assets/logo_namasteyoga.png" alt=""></a>
            <a href="index.php"        class="<?= $active === 'home'       ? 'is-active' : '' ?>"><?= e(t('nav.home')) ?></a>
            <a href="rezervace.php"    class="<?= $active === 'schedule'   ? 'is-active' : '' ?>"><?= e(t('nav.schedule')) ?></a>
            <div class="nav-item has-submenu">
                <a href="lekce.php" class="<?= in_array($active, ['lekce','styly'], true) ? 'is-active' : '' ?>"><?= e(t('nav.lekce')) ?></a>
                <div class="nav-submenu">
                    <a href="styly.php" class="<?= $active === 'styly' ? 'is-active' : '' ?>"><?= e(t('nav.lekce.styly')) ?></a>
                </div>
            </div>
            <a href="individualni.php" class="<?= $active === 'individ'    ? 'is-active' : '' ?>"><?= e(t('nav.individ')) ?></a>
            <a href="masaze.php"       class="<?= $active === 'masaze'     ? 'is-active' : '' ?>"><?= e(t('nav.masaze')) ?></a>
            <a href="akce.php"         class="<?= $active === 'akce'       ? 'is-active' : '' ?>"><?= e(t('nav.akce')) ?></a>
            <a href="lektori.php"      class="<?= $active === 'lektori'    ? 'is-active' : '' ?>"><?= e(t('nav.lektori')) ?></a>
            <a href="galerie.php"      class="<?= $active === 'galerie'    ? 'is-active' : '' ?>"><?= e(t('nav.galerie')) ?></a>
            <a href="cenik.php"        class="<?= $active === 'cenik'      ? 'is-active' : '' ?>"><?= e(t('nav.cenik')) ?></a>
            <a href="kontakt.php"      class="<?= $active === 'kontakt'    ? 'is-active' : '' ?>"><?= e(t('nav.kontakt')) ?></a>
            <?php if ($user): ?>
                <a href="myprofile.php" class="<?= $active === 'my' ? 'is-active' : '' ?>"><?= e(t('nav.my')) ?></a>
            <?php else: ?>
                <a href="register.php" class="<?= $active === 'register' ? 'is-active' : '' ?>"><?= e(t('nav.register')) ?></a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main>
<?php if (!$bare): ?>
<div class="container page">
<?php foreach (ny_flash_get() as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
<?php endif;
}

function ny_render_footer(bool $bare = false): void {
    $s        = ny_settings_all();
    $siteName = $s['site_name'] ?: 'Studio Namasté';
    ?>
<?php if (!$bare): ?>
</div>
<?php endif; ?>
</main>
<a href="rezervace.php" class="mobile-cta"><?= ny_icon('calendar', 16) ?> <?= e(t('mobile.reserve')) ?></a>
<footer class="site-footer">
    <div class="inner">
        <div class="foot-brand">
            <img src="assets/logo_namasteyoga.png" alt="<?= e($siteName) ?>">
            <p class="foot-tag"><?= e(t('footer.tag')) ?></p>
        </div>
        <div class="foot-col">
            <h4><?= e(t('footer.studio')) ?></h4>
            <a href="lekce.php"><?= e(t('nav.lekce')) ?></a>
            <a href="individualni.php"><?= e(t('nav.individ')) ?></a>
            <a href="masaze.php"><?= e(t('nav.masaze')) ?></a>
            <a href="akce.php"><?= e(t('nav.akce')) ?></a>
            <a href="lektori.php"><?= e(t('nav.lektori')) ?></a>
            <a href="galerie.php"><?= e(t('nav.galerie')) ?></a>
        </div>
        <div class="foot-col">
            <h4><?= e(t('footer.info')) ?></h4>
            <a href="cenik.php"><?= e(t('nav.cenik')) ?></a>
            <a href="cenik.php#poukaz"><?= e(t('nav.poukaz')) ?></a>
            <a href="rezervace.php"><?= e(t('nav.schedule')) ?></a>
            <a href="kontakt.php"><?= e(t('nav.kontakt')) ?></a>
            <a href="podminky.php"><?= e(t('footer.terms')) ?></a>
            <a href="gdpr.php"><?= e(t('footer.gdpr')) ?></a>
        </div>
        <div class="foot-col">
            <h4><?= e(t('footer.contact')) ?></h4>
            <?= ny_phone_obf($s['phone'], ny_icon('phone', 14) . ' ') ?>
            <?= ny_email_obf($s['email'], ny_icon('mail', 14) . ' ') ?>
            <div class="social">
                <?php if ($s['instagram_url']): ?><a href="<?= e($s['instagram_url']) ?>" aria-label="Instagram" target="_blank" rel="noopener"><?= ny_icon('instagram', 22) ?></a><?php endif; ?>
                <?php if ($s['facebook_url']): ?><a href="<?= e($s['facebook_url']) ?>" aria-label="Facebook" target="_blank" rel="noopener"><?= ny_icon('facebook', 22) ?></a><?php endif; ?>
                <?php if ($s['youtube_url']): ?><a href="<?= e($s['youtube_url']) ?>" aria-label="YouTube" target="_blank" rel="noopener"><?= ny_icon('youtube', 22) ?></a><?php endif; ?>
            </div>
        </div>
    </div>
    <a class="foot-newsletter-cta" href="newsletter.php">
        <?= ny_icon('mail', 16) ?>
        <span><?= e(t('footer.newsletter')) ?> — <?= e(t('footer.newsletter.desc')) ?></span>
        <span class="foot-newsletter-cta-btn"><?= e(t('footer.newsletter.submit')) ?> →</span>
    </a>
    <div class="foot-legal">
        <div><?= e(t('footer.legal', date('Y'))) ?></div>
        <div class="foot-ico"><?= e(t('footer.ico')) ?></div>
    </div>
</footer>

<div id="cookie-banner" class="cookie-banner" hidden>
    <div class="cookie-inner">
        <p><?= e(ny_setting('ga_id') !== '' ? t('cookie.text.full') : t('cookie.text.min')) ?></p>
        <button type="button" class="btn btn-primary btn-sm" id="cookie-accept"><?= e(t('cookie.accept')) ?></button>
    </div>
</div>

<script>
(function () {
    // Sticky header shrink on scroll.
    var header = document.querySelector('.site-header');
    var scrollHandler = function () {
        if (!header) return;
        header.classList.toggle('is-scrolled', window.scrollY > 40);
    };
    window.addEventListener('scroll', scrollHandler, { passive: true });
    scrollHandler();

    // Scroll reveal (opt-in via .reveal); skipped if user prefers reduced motion.
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduce && 'IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) {
                    en.target.classList.add('is-in');
                    io.unobserve(en.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
        document.querySelectorAll('.reveal').forEach(function (el) { io.observe(el); });
    } else {
        document.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('is-in'); });
    }

    // Deobfuscate email links – runs client-side so plaintext addresses never appear in HTML.
    document.querySelectorAll('a.email-obf[data-e]').forEach(function (a) {
        try {
            var addr = atob(a.getAttribute('data-e'));
            a.setAttribute('href', 'mailto:' + addr);
            var t = a.querySelector('.email-text');
            if (t) t.textContent = addr;
        } catch (e) {}
    });

    // Deobfuscate phone links – strip the decoy noise nodes after setting tel: href.
    document.querySelectorAll('a.phone-obf[data-p]').forEach(function (a) {
        try {
            a.setAttribute('href', 'tel:' + atob(a.getAttribute('data-p')));
            a.querySelectorAll('.phone-noise').forEach(function (n) { n.remove(); });
        } catch (e) {}
    });

    // Cookie banner (localStorage-based).
    var banner = document.getElementById('cookie-banner');
    var accept = document.getElementById('cookie-accept');
    try {
        if (banner && !localStorage.getItem('ny_cookie_ok')) {
            banner.hidden = false;
        }
        if (accept) accept.addEventListener('click', function () {
            try { localStorage.setItem('ny_cookie_ok', '1'); } catch (e) {}
            if (banner) banner.hidden = true;
        });
    } catch (e) { /* private mode: just hide */ if (banner) banner.hidden = true; }
})();
</script>
<?php if (ny_setting('snow_enabled') === '1'): ?>
<canvas id="snow" class="snow-canvas" aria-hidden="true"></canvas>
<script>
(function () {
    // Falling snow (admin → Nastavení → Efekty na webu).
    var canvas = document.getElementById('snow');
    var ctx = canvas.getContext('2d');
    if (!ctx || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { canvas.remove(); return; }

    var w = 0, h = 0, flakes = [], last = 0;

    function flake(y) {
        var depth = Math.random(); // 0 = far (small, slow), 1 = near
        return {
            x: Math.random() * w,
            y: y,
            r: 1.2 + depth * 2.4,
            speed: 25 + depth * 45,
            sway: 8 + Math.random() * 16,
            phase: Math.random() * Math.PI * 2,
            alpha: 0.5 + depth * 0.45
        };
    }

    function resize() {
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        var oldW = w;
        w = window.innerWidth;
        h = window.innerHeight;
        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        // Thin outline keeps white flakes visible on the light page background.
        ctx.fillStyle = '#fff';
        ctx.strokeStyle = '#8FAFC4';
        ctx.lineWidth = 0.7;
        if (oldW) flakes.forEach(function (f) { f.x *= w / oldW; });
        var count = Math.min(110, Math.max(30, Math.round(w * h / 14000)));
        while (flakes.length < count) flakes.push(flake(Math.random() * h));
        flakes.length = count;
    }

    function frame(now) {
        var dt = last ? Math.min((now - last) / 1000, 0.05) : 0; // no jump after a hidden tab
        last = now;
        ctx.clearRect(0, 0, w, h);
        for (var i = 0; i < flakes.length; i++) {
            var f = flakes[i];
            f.y += f.speed * dt;
            f.phase += dt;
            if (f.y > h + 5) f = flakes[i] = flake(-5);
            ctx.globalAlpha = f.alpha;
            ctx.beginPath();
            ctx.arc(f.x + Math.sin(f.phase) * f.sway, f.y, f.r, 0, Math.PI * 2);
            ctx.fill();
            ctx.stroke();
        }
        requestAnimationFrame(frame);
    }

    window.addEventListener('resize', resize);
    resize();
    requestAnimationFrame(frame);
})();
</script>
<?php endif; ?>
</body>
</html><?php
}
