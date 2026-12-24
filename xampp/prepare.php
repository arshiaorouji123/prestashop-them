<?php
/**
 * Prepares XAMPP for the shop; started by install-xampp.bat. PrestaShop's own installer does the rest in the
 * browser. Messages are in English because the Windows console cannot show Persian properly.
 *
 * Exit code 0 = the shop's address is in address.txt, 1 = stopped with a message.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$unattended = getenv('GOLBARG_CI') !== false;

function stop(string $message): void
{
    echo "\nERROR: $message\n";
    exit(1);
}

echo "Golbarg flower shop - preparing XAMPP\n\n";
[$minimum, $maximum] = require __DIR__ . '/php-versions.php';
$php = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
if (version_compare($php, $minimum, '<') || version_compare($php, $maximum, '>')) {
    stop('This XAMPP has PHP ' . PHP_VERSION . ", but this package needs PHP $minimum to $maximum. XAMPP 8.2.12 is a good choice.");
}

// Where are we inside XAMPP, and which ports does it use?
$xampp = dirname(PHP_BINARY, 2);
$htdocs = realpath("$xampp/htdocs");
$here = str_replace('\\', '/', realpath($root));
$base = $htdocs ? str_replace('\\', '/', $htdocs) . '/' : '';
if ($base === '' || stripos("$here/", $base) !== 0) {
    stop("This folder must be inside $xampp" . DIRECTORY_SEPARATOR . 'htdocs.');
}
$folder = trim(substr($here, strlen($base) - 1), '/');
if (!preg_match('~^[A-Za-z0-9/_-]*$~', $folder)) {
    stop('Use only English letters, digits, - and _ in the folder name.');
}
$setting = static fn (string $file, string $pattern, string $default): string => is_file($file) && preg_match($pattern, (string) file_get_contents($file), $m) ? $m[1] : $default;
$httpPort = $setting("$xampp/apache/conf/httpd.conf", '/^\s*Listen\s+(?:[\d.]+:)?(\d+)/m', '80');
$dbPort = $setting("$xampp/mysql/bin/my.ini", '/^\s*port\s*=\s*(\d+)/m', '3306');
$answers = static function (string $port): bool {
    $connection = @fsockopen('127.0.0.1', (int) $port, $errno, $error, 2);

    return $connection && fclose($connection);
};

// XAMPP ships some required PHP extensions switched off. Enable them, keeping a copy of php.ini.
$iniFile = php_ini_loaded_file();
if (!$iniFile) {
    stop('No php.ini found.');
}
$ini = $before = (string) file_get_contents($iniFile);
foreach (['curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'zip'] as $name) {
    if (!extension_loaded($name)) {
        $ini = preg_replace('/^;\s*extension\s*=\s*(?:php_)?' . $name . '(?:\.dll)?\s*$/mi', "extension=$name", $ini, 1);
    }
}
// The same extension switched on twice, often after editing php.ini by hand, makes PHP print a warning at every start.
$seen = [];
$ini = preg_replace_callback('/^[ \t]*extension[ \t]*=[ \t]*"?(?:[^"\r\n;]*[\\\\\/])?(?:php_)?(\w+)(?:\.dll)?"?[ \t]*(?=;|\r|\n|$)/mi', static function (array $m) use (&$seen): string {
    $name = strtolower($m[1]);
    $again = isset($seen[$name]);
    $seen[$name] = true;

    return $again ? ";$m[0]" : $m[0];
}, $ini);
$bytes = static fn (string $value): int => (int) $value * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr(trim($value), -1))] ?? 1);
foreach (['memory_limit' => '512M', 'post_max_size' => '64M', 'upload_max_filesize' => '64M', 'max_execution_time' => '300', 'max_input_vars' => '20000'] as $name => $wanted) {
    // Never lower a value; -1 means unlimited. The command line always reports 0 for max_execution_time.
    $current = preg_match('/^\s*' . $name . '\s*=\s*(-?\w+)/mi', $ini, $m) ? $m[1] : (string) ini_get($name);
    if ($current !== '-1' && !($name === 'max_execution_time' && $current === '0') && $bytes($current) < $bytes($wanted)) {
        $ini = preg_replace('/^;?\s*' . $name . '\s*=.*$/mi', "$name=$wanted", $ini, 1, $count);
        $ini .= $count ? '' : "\n$name=$wanted\n";
    }
}
if ($ini !== $before) {
    $backup = "$iniFile.before-golbarg";
    if ((!is_file($backup) && !copy($iniFile, $backup)) || file_put_contents($iniFile, $ini) === false) {
        stop("Cannot write $iniFile. Run install-xampp.bat as administrator.");
    }
    echo "Updated $iniFile (extensions and limits).\nOriginal kept as $backup\n\n";
}
// MySQL of XAMPP (MariaDB 10.4) crashes or hangs in about half of its starts on Windows 11 24H2 and newer, also
// without this shop. In 25 test starts each, only these two settings together made it as stable as on older Windows.
$myIni = "$xampp/mysql/bin/my.ini";
$mysqlChanged = false;
if (PHP_OS_FAMILY === 'Windows' && PHP_WINDOWS_VERSION_BUILD >= 26100 && is_file($myIni)) {
    $before = (string) file_get_contents($myIni);
    $lines = '';
    foreach (['innodb_use_native_aio' => '0', 'thread_handling' => 'one-thread-per-connection'] as $name => $value) {
        if (!preg_match('/^\s*' . str_replace('_', '[_-]', $name) . '\b/mi', $before)) {
            $lines .= "$name=$value\r\n";
        }
    }
    $after = $lines === '' ? $before : preg_replace('/^\[mysqld\]\h*\r?\n/mi', '$0' . $lines, $before, 1);
    if ($after !== $before) {
        if ((!is_file("$myIni.before-golbarg") && !copy($myIni, "$myIni.before-golbarg")) || file_put_contents($myIni, $after) === false) {
            stop("Cannot write $myIni. Run install-xampp.bat as administrator.");
        }
        $mysqlChanged = true;
        echo "Updated $myIni (two settings that keep MySQL stable on this Windows).\nOriginal kept as $myIni.before-golbarg\n\n";
    }
}
// A new process reads the new php.ini. The brackets separate the answer from warnings PHP may print around it.
$check = 'echo "[[", implode(", ", array_filter(["curl", "dom", "fileinfo", "gd", "iconv", "intl", "mbstring", "openssl", "pdo_mysql", "simplexml", "zip"], fn ($e) => !extension_loaded($e))), "]]";';
$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . (PHP_OS_FAMILY === 'Windows' ? '"' . str_replace('"', "'", $check) . '"' : escapeshellarg($check)) . ' 2>&1');
if (!preg_match('/\[\[(.*?)\]\]/', $output, $m)) {
    stop("PHP does not start with the settings in $iniFile:\n" . trim($output));
}
if ($m[1] !== '') {
    stop("PHP extensions still missing: $m[1]. Enable them in $iniFile\n" . trim(str_replace($m[0], '', $output)));
}
echo "PHP is ready.\n\n";

if (!$unattended) {
    $wait = static function (string $question): void {
        echo $question, ' Then press Enter here.';
        fgets(STDIN);
    };
    // Running servers still have the old settings.
    if ($restart = array_keys(array_filter(['Apache' => $answers($httpPort), 'MySQL' => $mysqlChanged && $answers($dbPort)]))) {
        $wait('New settings need a restart. In the XAMPP Control Panel press Stop, then Start, next to ' . implode(' and ', $restart) . '.');
    }
    while ($closed = array_keys(array_filter(['Apache' => !$answers($httpPort), 'MySQL' => !$answers($dbPort)]))) {
        $wait("\nIn the XAMPP Control Panel press Start next to " . implode(' and ', $closed) . '.');
    }
}
$url = 'http://localhost' . ($httpPort === '80' ? '' : ":$httpPort") . '/' . ($folder === '' ? '' : "$folder/");
file_put_contents(__DIR__ . '/address.txt', $url);
echo "\nThe installer opens in your browser. If it does not, open this address:\n\n  $url\n\n";
