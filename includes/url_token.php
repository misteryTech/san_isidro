<?php
/**
 * Opaque URL tokens: links carry an encrypted token instead of a database
 * id or OSCA ID, e.g.  staff/view_user-q8Xv2...  instead of  view_user.php?id=1616
 *
 * - AES-256-GCM with a server-only key: tokens can't be read, guessed or
 *   edited into another id (tampering fails the check).
 * - Each token is bound to a "kind" ('user', 'osca', 'chapter', 'pay'), so a
 *   member token can't be used where a payment token is expected.
 * - The same value always gives the same token (stable links, bookmarks and
 *   browser caching keep working).
 *
 * Tokens hide ids; they do not replace the login / role checks on each page.
 *
 * Key: 'app_key' in database/db_config.php, or database/app_key.php which is
 * created automatically on first use (ignored by Git, blocked from the web).
 */

function url_token_key()
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $config = @include __DIR__ . '/../database/db_config.php';
    if (is_array($config) && !empty($config['app_key'])) {
        return $key = hash('sha256', $config['app_key'], true);
    }
    $file = __DIR__ . '/../database/app_key.php';
    if (!is_file($file)) {
        $new = bin2hex(random_bytes(32));
        // Written once; if two requests race, the first file wins.
        @file_put_contents($file, "<?php\n// Secret for URL tokens. Keep private; changing it breaks old links.\nreturn '$new';\n", LOCK_EX | FILE_APPEND);
    }
    $secret = @include $file;
    if (!is_string($secret) || strlen($secret) < 32) {
        throw new RuntimeException('URL token key missing: add app_key to database/db_config.php');
    }
    return $key = hash('sha256', $secret, true);
}

function b64url_encode($bin)
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64url_decode($txt)
{
    return base64_decode(strtr($txt, '-_', '+/'), true);
}

/** Token for a value of a given kind. */
function url_token($kind, $value)
{
    $plain = $kind . ':' . $value;
    $key   = url_token_key();
    // Deterministic IV from an HMAC of the content (same value -> same token)
    $iv    = substr(hash_hmac('sha256', $plain, $key, true), 0, 12);
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return b64url_encode($iv . $tag . $cipher);
}

/** The value inside a token, or null if it is invalid / of another kind. */
function url_token_value($kind, $token)
{
    if (!is_string($token) || $token === '' || strlen($token) > 400 || !preg_match('/^[A-Za-z0-9_-]+$/', $token)) {
        return null;
    }
    $bin = b64url_decode($token);
    if ($bin === false || strlen($bin) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', url_token_key(), OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
    if ($plain === false || strpos($plain, $kind . ':') !== 0) {
        return null;
    }
    return substr($plain, strlen($kind) + 1);
}

/** Read ?ref=<token> (also set by the .htaccess clean URLs) for this kind. */
function ref_value($kind)
{
    return url_token_value($kind, $_GET['ref'] ?? '');
}

/** Clean link to a page in the same folder: page_link('view_user', 'user', 12) -> "view_user-<token>" */
function page_link($page, $kind, $value)
{
    return $page . '-' . url_token($kind, $value);
}
