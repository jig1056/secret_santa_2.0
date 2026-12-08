<?php
// ============================================================
// helpers.php
// General utility functions used across the app.
// ============================================================

// ------------------------------------------------------------
// Safely output a string to HTML (prevents XSS)
// ------------------------------------------------------------
function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// ------------------------------------------------------------
// Generate a unique USER_ID in the format FirstNameX_1234
// Retries on collision (extremely rare with 15 users)
// ------------------------------------------------------------
function generateUserId(string $firstName, string $lastName, PDO $pdo): string {
    do {
        $id = $firstName . strtoupper($lastName[0]) . '_' . str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM SS_USERS WHERE USER_ID = ?");
        $stmt->execute([$id]);
    } while ($stmt->fetchColumn() > 0);

    return $id;
}

// ------------------------------------------------------------
// Get a config value from SS_CONFIG by key.
// Returns $default if the key doesn't exist.
// ------------------------------------------------------------
function getConfig(string $key, string $default = ''): string {
    static $cache = [];

    if (!isset($cache[$key])) {
        $pdo  = getDB();
        $stmt = $pdo->prepare("SELECT CONFIG_VALUE FROM SS_CONFIG WHERE CONFIG_KEY = ?");
        $stmt->execute([$key]);
        $row  = $stmt->fetch();
        $cache[$key] = $row ? $row['CONFIG_VALUE'] : $default;
    }

    return $cache[$key];
}

// ------------------------------------------------------------
// Get / set a per-user, per-season UI preference from SS_USER_PREFS.
// Default is 'grid' so new users / new seasons start in grid view.
// ------------------------------------------------------------
function getUserPref(string $userId, string $prefKey, string $xmasYear, string $default = 'grid'): string {
    $pdo  = getDB();
    $stmt = $pdo->prepare("SELECT PREF_VALUE FROM SS_USER_PREFS WHERE USER_ID = ? AND PREF_KEY = ? AND XMAS_YEAR = ?");
    $stmt->execute([$userId, $prefKey, $xmasYear]);
    $val  = $stmt->fetchColumn();
    return $val !== false ? $val : $default;
}

function setUserPref(string $userId, string $prefKey, string $xmasYear, string $value): void {
    $pdo = getDB();
    $pdo->prepare("
        INSERT INTO SS_USER_PREFS (USER_ID, PREF_KEY, XMAS_YEAR, PREF_VALUE)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE PREF_VALUE = VALUES(PREF_VALUE), UPDATED_AT = NOW()
    ")->execute([$userId, $prefKey, $xmasYear, $value]);
}

// ------------------------------------------------------------
// Check whether Secret Santa matches have been generated
// for the current year.
// ------------------------------------------------------------
function matchesGenerated(): bool {
    $pdo  = getDB();
    $year = getConfig('XMAS_YEAR', date('Y'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM SS_MATCHES WHERE YEAR = ?");
    $stmt->execute([$year]);
    return $stmt->fetchColumn() > 0;
}

// ------------------------------------------------------------
// Get the match (receiver) for a given giver USER_ID.
// Returns the receiver's row from SS_USERS, or null.
// ------------------------------------------------------------
function getMatchForUser(string $userId): ?array {
    $pdo  = getDB();
    $year = getConfig('XMAS_YEAR', date('Y'));
    $stmt = $pdo->prepare("
        SELECT u.USER_ID, u.FIRST_NAME, u.LAST_NAME, u.SEX
        FROM SS_MATCHES m
        JOIN SS_USERS u ON u.USER_ID = m.RECEIVER_USER_ID
        WHERE m.GIVER_USER_ID = ? AND m.YEAR = ?
    ");
    $stmt->execute([$userId, $year]);
    return $stmt->fetch() ?: null;
}

// ------------------------------------------------------------
// Return a pronoun for a given SEX value and grammatical case.
// $case: 'subject' (he/she/they), 'object' (him/her/them),
//        'possessive' (his/her/their)
// Falls back to "their/them/they" if SEX is null/unset.
// ------------------------------------------------------------
function pronoun(?string $sex, string $case = 'possessive'): string {
    $sex = strtoupper((string) $sex);

    $map = [
        'MALE'   => ['subject' => 'he',   'object' => 'him',  'possessive' => 'his'],
        'FEMALE' => ['subject' => 'she',  'object' => 'her',  'possessive' => 'her'],
    ];

    return $map[$sex][$case] ?? ['subject' => 'they', 'object' => 'them', 'possessive' => 'their'][$case];
}
// ------------------------------------------------------------
// Fill the standard placeholders in a config/message text for
// the logged-in user: {FIRST_NAME} {LAST_NAME} {YEAR}
// {DATE_GIFT_DEADLINE} {DATE_SANTA_MATCH} {WEB_SITE_URL}.
// Pass $extra for page-specific ones, e.g. ['{WHO}' => 'your family'].
// Returns plain text: escape it with h() before output.
// ------------------------------------------------------------
function fillPlaceholders(string $text, array $extra = []): string {
    $map = [
        '{FIRST_NAME}'         => $_SESSION['FIRST_NAME'] ?? '',
        '{LAST_NAME}'          => $_SESSION['LAST_NAME']  ?? '',
        '{YEAR}'               => getConfig('XMAS_YEAR', date('Y')),
        '{DATE_GIFT_DEADLINE}' => getConfig('DATE_GIFT_DEADLINE', 'TBD'),
        '{DATE_SANTA_MATCH}'   => getConfig('DATE_SANTA_MATCH', 'TBD'),
        '{WEB_SITE_URL}'       => defined('APP_URL') ? APP_URL : '',
    ] + $extra;
    return strtr($text, $map);
}

// ------------------------------------------------------------
// One-time message shown on the next page load.
// flashRedirect() saves a success message and reloads the page
// after a form save, so refreshing can't submit the form again.
// takeFlash() returns the saved message ('' if none) and clears it.
// Messages are printed the same way as the page's own $msg.
// ------------------------------------------------------------
function flashRedirect(string $path, string $msg): void {
    $_SESSION['FLASH_MSG'] = $msg;
    redirect($path);
}
function takeFlash(): string {
    $msg = $_SESSION['FLASH_MSG'] ?? '';
    unset($_SESSION['FLASH_MSG']);
    return $msg;
}
