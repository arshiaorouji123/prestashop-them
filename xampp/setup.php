<?php
/**
 * Installs the shop on XAMPP: Persian, flower shop theme and sample products included.
 * Started by install-xampp.bat. Messages are in English because the Windows console cannot
 * show Persian properly.
 *
 * Options: --db-user= --db-password= --db-name= --email= --password= --no-demo --yes
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$options = getopt('', ['db-user:', 'db-password:', 'db-name:', 'email:', 'password:', 'no-demo', 'yes', 'php-ini-done']);
$unattended = isset($options['yes']);

function stop(string $message): never
{
    fwrite(STDERR, "\nERROR: $message\n");
    exit(1);
}

function ask(string $question, string $default): string
{
    global $unattended;
    if ($unattended) {
        return $default;
    }
    echo $question, $default === '' ? ': ' : " [$default]: ";
    $answer = trim((string) fgets(STDIN));

    return $answer === '' ? $default : $answer;
}

function run(array $arguments, array $undo = []): void
{
    global $root;
    $process = proc_open([PHP_BINARY, '-d', 'memory_limit=1024M', '-d', 'display_errors=stderr', '-d', 'error_reporting=' . (E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED), ...$arguments], [STDIN, STDOUT, STDERR], $pipes, $root);
    if ($process === false || proc_close($process) !== 0) {
        array_map('unlink', array_filter($undo, 'is_file'));
        stop('This step failed: ' . basename($arguments[0]) . ". The reason is printed above.\nIf it says \"Link to database cannot be established\", MySQL stopped: start it in the XAMPP Control Panel and run install-xampp.bat again.");
    }
}

if (!isset($options['php-ini-done'])) {
    echo "Golbarg flower shop - XAMPP setup\n\n";
}

if (PHP_VERSION_ID < 80100) {
    stop('PHP ' . PHP_VERSION . ' is too old. Install XAMPP with PHP 8.1 or newer.');
}
if (is_file("$root/app/config/parameters.php")) {
    stop('This shop is already installed. To start over, extract a fresh copy of the zip.');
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
$baseUri = $folder === '' ? '/' : "/$folder/";
$setting = static fn (string $file, string $pattern, string $default): string => is_file($file) && preg_match($pattern, (string) file_get_contents($file), $m) ? $m[1] : $default;
$httpPort = $setting("$xampp/apache/conf/httpd.conf", '/^\s*Listen\s+(?:[\d.]+:)?(\d+)/m', '80');
$dbPort = $setting("$xampp/mysql/bin/my.ini", '/^\s*port\s*=\s*(\d+)/m', '3306');
$domain = 'localhost' . ($httpPort === '80' ? '' : ":$httpPort");

// XAMPP ships some required PHP extensions switched off. Enable them, keeping a copy of php.ini.
$required = ['curl', 'dom', 'fileinfo', 'gd', 'iconv', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'simplexml', 'zip'];
$missing = array_filter($required, static fn ($name) => !extension_loaded($name));
if (!isset($options['php-ini-done'])) {
    $iniFile = php_ini_loaded_file();
    if (!$iniFile) {
        stop('No php.ini found.');
    }
    $ini = $before = (string) file_get_contents($iniFile);
    foreach ($missing as $name) {
        $ini = preg_replace('/^;\s*extension\s*=\s*(?:php_)?' . $name . '(?:\.dll)?\s*$/mi', "extension=$name", $ini, 1);
    }
    $bytes = static fn (string $value): int => (int) $value * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr(trim($value), -1))] ?? 1);
    foreach (['memory_limit' => '512M', 'post_max_size' => '64M', 'upload_max_filesize' => '64M', 'max_execution_time' => '300', 'max_input_vars' => '20000'] as $name => $wanted) {
        // Never lower a value; -1 means unlimited. The command line always reports 0 for max_execution_time.
        $current = preg_match('/^\s*' . $name . '\s*=\s*(-?\w+)/mi', $ini, $m) ? $m[1] : (string) ini_get($name);
        if ($current !== '-1' && $bytes($current) < $bytes($wanted)) {
            $ini = preg_replace('/^;?\s*' . $name . '\s*=.*$/mi', "$name=$wanted", $ini, 1, $count);
            $ini .= $count ? '' : "\n$name=$wanted\n";
        }
    }
    if ($ini !== $before) {
        $backup = "$iniFile.before-golbarg";
        if ((!is_file($backup) && !copy($iniFile, $backup)) || file_put_contents($iniFile, $ini) === false) {
            stop("Cannot write $iniFile. Run install-xampp.bat as administrator.");
        }
        echo "Updated $iniFile (extensions and limits). Original kept as $backup\n";
        echo "IMPORTANT: if Apache is running, stop and start it in the XAMPP Control Panel afterwards.\n\n";
    }
    // Start again so this process sees the new php.ini.
    $process = proc_open([PHP_BINARY, __FILE__, '--php-ini-done', ...array_slice($argv, 1)], [STDIN, STDOUT, STDERR], $pipes, $root);
    exit($process === false ? 1 : proc_close($process));
}
if ($missing) {
    stop('PHP extensions still missing: ' . implode(', ', $missing) . '. Enable them in ' . php_ini_loaded_file());
}

// PHP cannot create the shop's encryption keys without an openssl.cnf, and XAMPP does not tell it where
// one is. The installer below inherits this setting; the file is removed with this folder.
$opensslConfig = __DIR__ . DIRECTORY_SEPARATOR . 'openssl.cnf';
file_put_contents($opensslConfig, "[req]\ndistinguished_name = dn\n[dn]\n");
putenv("OPENSSL_CONF=$opensslConfig");

// Database
$dbUser = $options['db-user'] ?? 'root';
$dbPassword = $options['db-password'] ?? '';
$dbName = $options['db-name'] ?? 'golbarg';
if (!preg_match('/^\w+$/', $dbName)) {
    stop('The database name may only contain English letters, digits and _.');
}
while (true) {
    try {
        $db = new PDO("mysql:host=127.0.0.1;port=$dbPort", $dbUser, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        break;
    } catch (PDOException $e) {
        if ((int) $e->getCode() !== 1045) {
            stop("MySQL does not answer on port $dbPort. Start MySQL in the XAMPP Control Panel and try again.\n(" . $e->getMessage() . ')');
        }
        if ($unattended) {
            stop('MySQL refused the user name or password.');
        }
        echo "MySQL refused user \"$dbUser\" with this password.\n";
        $dbUser = ask('MySQL user', $dbUser);
        $dbPassword = ask('MySQL password', '');
    }
}
$count = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?');
$count->execute([$dbName]);
if ($count->fetchColumn() > 0 && ask("Database \"$dbName\" is not empty. ALL ITS TABLES WILL BE DELETED. Type yes to continue", 'no') !== 'yes') {
    stop('Nothing was changed. Use another database: install-xampp.bat --db-name=golbarg2');
}
unset($db, $count);

// Administrator
$email = $options['email'] ?? ask('Administrator e-mail', 'admin@example.com');
$password = $options['password'] ?? ask('Administrator password, at least 8 characters', 'Gol-' . bin2hex(random_bytes(6)));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
    stop('The e-mail is not valid or the password is shorter than 8 characters.');
}

echo "\n[1/3] Installing PrestaShop in Persian. This takes a few minutes...\n";
run(['install/index_cli.php', '--language=fa', '--country=ir', '--timezone=Asia/Tehran', "--domain=$domain", "--base_uri=$baseUri",
    "--db_server=127.0.0.1:$dbPort", "--db_user=$dbUser", "--db_password=$dbPassword", "--db_name=$dbName", '--db_create=1',
    '--name=Golbarg', '--firstname=Shop', '--lastname=Admin', "--email=$email", "--password=$password", '--rewrite=1', '--fixtures=1'],
    // Without these files PrestaShop counts as not installed, so the user can simply run this again.
    ["$root/app/config/parameters.php", "$root/app/config/parameters.yml"]);
if (!is_file("$root/app/config/parameters.php")) {
    stop('PrestaShop was not installed. The reason is printed above.');
}

echo "\n[2/3] Activating the theme...\n";
run(['bin/console', 'prestashop:theme:enable', 'golbarg', '--no-interaction']);
if (!isset($options['no-demo'])) {
    run(['golbarg-setup/demo-flowers.php']);
}

echo "\n[3/3] Cleaning up...\n";
// PrestaShop gives the back office a random folder name; a fixed one is easier to remember on localhost.
$admin = basename((glob("$root/admin[0-9]*", GLOB_ONLYDIR) ?: ["$root/admin"])[0]);
if (!is_dir("$root/panel") && @rename("$root/$admin", "$root/panel")) {
    $admin = 'panel';
}
$delete = static function (string $path) use (&$delete): void {
    foreach (is_dir($path) && !is_link($path) ? array_diff(scandir($path), ['.', '..']) : [] as $item) {
        $delete("$path/$item");
    }
    is_dir($path) && !is_link($path) ? @rmdir($path) : @unlink($path);
};
// The back office stays locked while the installer exists.
$delete("$root/install");
foreach (['prod', 'dev'] as $environment) {
    $delete("$root/var/cache/$environment");
}
if (is_dir("$root/install")) {
    echo "Delete the folder \"install\" by hand, otherwise the back office stays locked.\n";
}

$url = "http://$domain$baseUri";
echo "\nDone.\n\n  Shop:     $url\n  Admin:    $url$admin/\n  E-mail:   $email\n  Password: $password\n\nWrite the password down; it is not stored anywhere.\n";
$connection = @fsockopen('127.0.0.1', (int) $httpPort, $errno, $error, 2);
echo $connection ? "If you see an error about PHP extensions, restart Apache in the XAMPP Control Panel.\n" : "Now start Apache in the XAMPP Control Panel and open the shop.\n";
// install-xampp.bat removes this folder afterwards: Windows does not let a running script delete itself.
