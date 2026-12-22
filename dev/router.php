<?php
/**
 * Router for PHP's built-in server. Reproduces the rules PrestaShop writes to .htaccess.
 * Local development only.
 */
$root = $_SERVER['DOCUMENT_ROOT'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Arena preview: the browser sees another domain than the Host header we receive, inside a
// cross-site iframe, over HTTPS. So absolute links must become relative.
// Cookies never come back from there either, so the shop's cookies stay in a server-side jar.
// Its random id travels in the URL (_ps); preview-session.js adds it to links, forms and AJAX.
// Whoever has such a URL shares that session: acceptable for a throwaway preview only.
$host = $_SERVER['HTTP_HOST'] ?? '';
$preview = str_ends_with($host, '.e2b.app');
if ($preview) {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

    $relative = static function (string $text) use ($host): string {
        $h = preg_quote($host, '~');
        // Plain and JSON-escaped ("https:\/\/host\/path") forms.
        $text = preg_replace('~(?:https?:)?//' . $h . '(?=/)~', '', $text);
        $text = preg_replace('~(?:https?:)?//' . $h . '(?![\w.:-])~', '/', $text);
        $text = preg_replace('~(?:https?:)?\\\\/\\\\/' . $h . '(?=\\\\/)~', '', $text);

        return preg_replace('~(?:https?:)?\\\\/\\\\/' . $h . '(?![\w.:-])~', '\\/', $text);
    };

    $jarDir = sys_get_temp_dir() . '/cookie-jars';
    is_dir($jarDir) || @mkdir($jarDir, 0700, true);
    $jarFile = static fn (string $id): string => $jarDir . '/' . hash('sha256', $id) . '.json';
    preg_match('/[?&]_ps=([0-9a-f]{64})/', $_SERVER['HTTP_REFERER'] ?? '', $m);
    $jarId = '';
    foreach ([$_GET['_ps'] ?? '', $m[1] ?? '', $_COOKIE['ps_preview'] ?? ''] as $id) {
        if (is_string($id) && preg_match('/^[0-9a-f]{64}$/', $id) && is_file($jarFile($id))) {
            $jarId = $id;
            break;
        }
    }
    // PrestaShop must not see the parameter.
    unset($_GET['_ps'], $_POST['_ps'], $_REQUEST['_ps']);
    $strip = static fn (string $url): string => rtrim(preg_replace('/(?<=[?&])_ps=[^&#]*&?/', '', $url), '?&');
    $_SERVER['REQUEST_URI'] = $strip($_SERVER['REQUEST_URI']);
    $_SERVER['QUERY_STRING'] = $strip('?' . ($_SERVER['QUERY_STRING'] ?? ''));
    $_SERVER['QUERY_STRING'] = ltrim($_SERVER['QUERY_STRING'], '?');
    if (isset($_SERVER['HTTP_REFERER'])) {
        $_SERVER['HTTP_REFERER'] = $strip($_SERVER['HTTP_REFERER']);
    }

    // Ignore shop cookies the browser may still hold from outside the jar.
    $_COOKIE = array_filter($_COOKIE, static fn ($name) => !preg_match('/^(ps_preview$|PHPSESSID$|REMEMBERME$|PrestaShop-)/', (string) $name), ARRAY_FILTER_USE_KEY);
    $newJar = $jarId === '';
    if ($newJar) {
        $jarId = bin2hex(random_bytes(32));
        file_put_contents($jarFile($jarId), '{}');
    } else {
        $file = fopen($jarFile($jarId), 'r');
        flock($file, LOCK_SH);
        $_COOKIE = (json_decode((string) stream_get_contents($file), true) ?: []) + $_COOKIE;
        fclose($file);
    }

    header_register_callback(static function () use ($relative, $jarFile, $jarId, $newJar): void {
        $cookies = [];
        foreach (headers_list() as $header) {
            [$name, $value] = explode(':', $header, 2);
            if (strcasecmp($name, 'Location') === 0) {
                $location = $relative(trim($value));
                if (!preg_match('#^([a-z]+:)?//#i', $location)) {
                    [$url, $hash] = explode('#', $location, 2) + [1 => null];
                    $location = $url . (str_contains($url, '?') ? '&' : '?') . '_ps=' . $jarId . ($hash === null ? '' : '#' . $hash);
                }
                header('Location: ' . $location, true, http_response_code());
            } elseif (strcasecmp($name, 'Set-Cookie') === 0) {
                $parts = explode(';', trim($value));
                [$cookie, $content] = explode('=', array_shift($parts), 2) + [1 => ''];
                $expired = $content === '' || preg_match('/;\s*max-age=(0|-\d+)\s*(;|$)/i', $value);
                $cookies[urldecode($cookie)] = $expired ? null : urldecode($content);
            }
        }
        header_remove('Set-Cookie');
        header('Referrer-Policy: same-origin');
        if (!$cookies) {
            return;
        }

        $file = fopen($jarFile($jarId), 'c+');
        flock($file, LOCK_EX);
        $jar = json_decode((string) stream_get_contents($file), true) ?: [];
        $jar = array_filter(array_replace($jar, $cookies), static fn ($content) => $content !== null);
        rewind($file);
        ftruncate($file, 0);
        fwrite($file, json_encode($jar, JSON_THROW_ON_ERROR));
        fclose($file);
        if ($newJar) {
            header('Set-Cookie: ps_preview=' . $jarId . '; Max-Age=2592000; Path=/; HttpOnly; Secure; SameSite=None; Partitioned');
        }
    });

    $script = '<script>' . str_replace('__ID__', $jarId, file_get_contents(__DIR__ . '/preview-session.js')) . '</script>';
    ob_start(static function (string $body) use ($relative, $script): string {
        $html = true;
        foreach (headers_list() as $header) {
            if (preg_match('#^content-type:(?!.*(text/|json|javascript|xml))#i', $header)) {
                return $body;
            }
            if (stripos($header, 'content-type:') === 0) {
                $html = stripos($header, 'text/html') !== false;
            }
        }
        if (!headers_sent()) {
            header_remove('Content-Length');
        }

        $body = $relative($body);

        return $html ? preg_replace_callback('/<head(\s[^>]*)?>/i', static fn ($m) => $m[0] . $script, $body, 1) : $body;
    });
}

// Never expose source, config, logs or dotfiles.
if (preg_match('#(^|/)\.(?!well-known)|^/(app|bin|cache|config|install-dev|src|tests|tools|translations|var|vendor|download)(/|$)|^/[^/]+\.(json|lock|neon|md|yml)$|\.(tpl|twig|yml|sql|log)$#i', $path)
    && !preg_match('#^/themes/[^/]+/assets/#', $path)) {
    http_response_code(403);
    exit('Forbidden');
}

$sendImage = static function (string $file): void {
    if (!is_file($file)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . mime_content_type($file));
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: public, max-age=3600');
    readfile($file);
    exit;
};
$ext = '\.(?:jpe?g|webp|png|avif)';

// /12-home_default/name.jpg -> /img/p/1/2/12-home_default.jpg
if (preg_match('#^/(\d+)((?:-[\w-]*)?)/.+(' . $ext . ')$#', $path, $m)) {
    $sendImage($root . '/img/p/' . implode('/', str_split($m[1])) . '/' . $m[1] . $m[2] . $m[3]);
}
// /c/3-category_default/name.jpg -> /img/c/3-category_default.jpg
if (preg_match('#^/c/([\w]+?)(|_thumb)(-[.*\w-]*)?/.+(' . $ext . ')$#', $path, $m)) {
    $sendImage($root . '/img/c/' . $m[1] . $m[2] . $m[3] . $m[4]);
}

// Pick the script to run; anything else that exists is served as a static file.
$script = '/index.php';
$pathInfo = null;
if (preg_match('#^/api(?:/(.*))?$#', $path, $m)) {
    $script = '/webservice/dispatcher.php';
    $_GET['url'] = $m[1] ?? '';
} elseif (preg_match('#^(/.+?\.php)(/.*)?$#', $path, $m) && is_file($root . $m[1])) {
    $script = $m[1];
    $pathInfo = $m[2] ?? null;
} elseif ($path !== '/' && !str_starts_with($path, '/upload/') && is_file($root . $path)) {
    return false;
} elseif ($path !== '/' && is_dir($root . $path) && is_file($root . rtrim($path, '/') . '/index.php')) {
    if (!str_ends_with($path, '/')) {
        header('Location: ' . $path . '/', true, 301);
        exit;
    }
    $script = $path . 'index.php';
} elseif (preg_match('#^/(admin-dev|admin-api)/#', $path, $m)) {
    // The back office and the admin API have their own Symfony front controllers.
    $script = '/' . $m[1] . '/index.php';
}

$_SERVER['SCRIPT_NAME'] = $script;
$_SERVER['PHP_SELF'] = $script . $pathInfo;
$_SERVER['SCRIPT_FILENAME'] = $root . $script;
unset($_SERVER['PATH_INFO']);
if ($pathInfo !== null) {
    $_SERVER['PATH_INFO'] = $pathInfo;
}
chdir(dirname($root . $script));
require $root . $script;
