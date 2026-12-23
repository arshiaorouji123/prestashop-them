<?php
/**
 * Prepares PrestaShop's own web installer for this package. Run on an unpacked PrestaShop release:
 *   php patch-installer.php <shop directory> <database name>
 *
 * The installer keeps its steps. It starts in Persian with the usual XAMPP answers filled in, creates the
 * database itself, chooses golbarg, and ends with one more step (finish.php) for the flower shop content.
 */
[, $shop, $database] = $argv;
chdir($shop) || exit(1);

function patch(string $file, string $from, string $to): void
{
    $code = str_replace("\r\n", "\n", file_get_contents($file));
    if (substr_count($code, $from) !== 1) {
        fwrite(STDERR, "$file changed upstream, this text was not found once:\n$from\n");
        exit(1);
    }
    file_put_contents($file, str_replace($from, $to, $code));
}

$version = require_once_version('install/install_version.php');
function require_once_version(string $file): string
{
    preg_match("/_PS_INSTALL_VERSION_', '([\\d.]+)'/", file_get_contents($file), $m);

    return $m[1];
}
$is8 = str_starts_with($version, '8.');

// PrestaShop 8.2 refuses PHP 8.2, but that is what the current XAMPP contains. The package test installs and
// uses the shop on both XAMPP versions.
if ($is8) {
    patch('install/install_version.php', "MAXIMUM_PHP_VERSION_ID_', 81099", "MAXIMUM_PHP_VERSION_ID_', 80299");
    patch('install/install_version.php', "MAXIMUM_PHP_VERSION_', '8.1'", "MAXIMUM_PHP_VERSION_', '8.2'");
}

// After a module was installed, version 8 rebuilds its cache once the answer is ready. Windows does not let it copy
// the locked files there, and that failure turned the finished answer into an error 500. The next request simply
// builds what is missing.
if ($is8) {
    patch('src/Adapter/Cache/Clearer/SymfonyCacheClearer.php', "            } finally {\n", <<<'PHP'
            } catch (\Throwable $e) {
                error_log('Cache warmup failed: ' . get_class($e) . ' ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            } finally {

PHP);
}

// Stop early, in Persian, when XAMPP was not prepared.
patch('install/index.php', "|| !extension_loaded('zip')", "|| !extension_loaded('intl') || !extension_loaded('gd') || !extension_loaded('zip')");
patch('install/missing_requirement.php', '<div class="container">', <<<'HTML'
<div class="container">
  <div dir="rtl" style="font: 18px/2 Tahoma, sans-serif; background: #eef4f0; padding: 10px 25px; border-radius: 8px">
    <b>XAMPP هنوز آماده نیست.</b><br>
    در پوشه‌ی فروشگاه روی <b dir="ltr">install-xampp.bat</b> دوبار کلیک کنید. اگر این کار را کرده‌اید،
    در XAMPP Control Panel آپاچی را Stop و دوباره Start کنید و این صفحه را تازه کنید.
  </div>
HTML);

// Persian unless another language is chosen, and answers for a shop on XAMPP.
$http = 'install/classes/controllerHttp.php';
patch($http, "        // Set current language\n", <<<'PHP'
        if (empty($this->session->golbarg)) {
            $this->session->golbarg = bin2hex(random_bytes(16));
            $this->session->lang = 'fa';
            $this->session->shop_name = 'گلبرگ';
            $this->session->shop_country = 'ir';
            $this->session->shop_timezone = 'Asia/Tehran';
            $this->session->admin_firstname = 'مدیر';
            $this->session->admin_lastname = 'فروشگاه';
            $this->session->content_theme = 'golbarg';
        }

        // Set current language

PHP);

// Database: name, port of this XAMPP, created without a click, and never emptied unless the user says so.
patch('app/config/parameters.yml.dist', 'database_name:     prestashop', "database_name:     $database");
$db = 'install/controllers/http/database.php';
patch($db, '$this->database_clear = true;', <<<'PHP'
$this->database_clear = false;
            $ini = @file_get_contents(dirname(PHP_BINARY, 3) . '/mysql/bin/my.ini') ?: @file_get_contents('C:/xampp/mysql/bin/my.ini');
            if ($ini && preg_match('/^\s*port\s*=\s*(\d+)/m', $ini, $match) && $match[1] !== '3306') {
                $this->database_server = '127.0.0.1:' . $match[1];
            }
PHP);
foreach ([
    '$this->errors = $this->model_database->testDatabaseSettings(' => '$this->session->database_server, $this->session->database_name, $this->session->database_login, $this->session->database_password',
    '$errors = $this->model_database->testDatabaseSettings(' => '$server, $database, $login, $password',
] as $call => $arguments) {
    patch($db, "        $call", "        \$this->createMissingDatabase($arguments);\n        $call");
}
patch($db, "    /**\n     * Attempt to create the database\n     */", <<<'PHP'
    private function createMissingDatabase($server, $database, $login, $password): void
    {
        // 2 = the login works, but there is no such database
        if ($server && $login && preg_match('/^\w+$/', (string) $database) && Db::checkConnection($server, $login, $password, $database, true) === 2) {
            $this->model_database->createDatabase($server, $database, $login, $password);
        }
    }

    /**
     * Attempt to create the database
     */
PHP);

// The installer tests its rights by creating and dropping one table several times in a row. On Windows MySQL can wait
// for minutes when a virus scanner still holds the file of the dropped table, so every test gets its own name.
foreach (['checkCreatePrivilege', 'checkSelectPrivilege'] as $function) {
    $start = "function $function(\$server, \$user, \$pwd, \$db, \$prefix, \$engine = null)\n    {\n";
    patch('classes/db/DbPDO.php', $start, $start . "        \$prefix .= bin2hex(random_bytes(4)) . '_';\n");
}

// Encryption keys need an openssl.cnf, and PHP does not find one on many Windows machines.
file_put_contents('config/openssl.cnf', "[req]\ndistinguished_name = dn\n[dn]\n");
$key = "'private_key_type' => OPENSSL_KEYTYPE_RSA,";
patch('classes/ConfigurationTest.php', $key, "$key\n            'config' => _PS_ROOT_DIR_ . '/config/openssl.cnf',");
patch('src/PrestaShopBundle/Install/Install.php', $key, "$key\n            'config' => _PS_ROOT_DIR_ . '/config/openssl.cnf',");
patch('src/PrestaShopBundle/Install/Install.php', 'openssl_pkey_export($privateKey, $apiPrivateKey);', "openssl_pkey_export(\$privateKey, \$apiPrivateKey, null, ['config' => _PS_ROOT_DIR_ . '/config/openssl.cnf']);");

// The theme's parent needs its mirrored stylesheets too, and one more step follows PrestaShop's own.
$process = 'install/controllers/http/process.php';
if ($is8) {
    patch($process, "setProcessFOThemes(['classic'])", "setProcessFOThemes(['classic', 'hummingbird'])");
    // As in version 9: modules first, because the theme switches some of them off.
    $theme = "        \$this->process_steps[] = ['key' => 'installTheme', 'lang' => \$this->translator->trans('Install theme', [], 'Install')];\n";
    $modules = "        \$this->process_steps[] = ['key' => 'installModules', 'lang' => \$this->translator->trans('Install modules', [], 'Install')];\n";
    patch($process, $theme . $modules, $modules . $theme);
    patch($process, "Tools::getValue('installTheme') && !empty(\$this->session->process_validated['configureShop'])", "Tools::getValue('installTheme') && !empty(\$this->session->process_validated['installModules'])");
    patch($process, "Tools::getValue('installModules') && (!empty(\$this->session->process_validated['installTheme'])", "Tools::getValue('installModules') && (!empty(\$this->session->process_validated['configureShop'])");
}
patch($process, "        \$this->displayContent('process');", <<<'PHP'
        // finish.php only obeys the browser that did this installation.
        file_put_contents(_PS_CORE_DIR_ . '/golbarg-setup/token.php', '<?php return ' . var_export($this->session->golbarg, true) . ';');
        $this->process_steps[] = [
            'key' => 'golbarg',
            'lang' => $this->session->content_install_fixtures ? 'چیدن گل‌ها در فروشگاه' : 'آماده کردن قالب گلبرگ',
            'url' => '../golbarg-setup/finish.php',
            'data' => ['token' => $this->session->golbarg, 'flowers' => $this->session->content_install_fixtures ? 1 : 0],
        ];

        $this->displayContent('process');
PHP);
patch('install/theme/js/process.js', "    url: 'index.php',\n    data: step.key + '=true',", <<<'JS'
    url: step.url || 'index.php',
    type: step.url ? 'POST' : 'GET',
    data: step.data || step.key + '=true',
JS);
$view = 'install/theme/views/process.php';
$code = file_get_contents($view);
$code = preg_replace('/<h3 class="(?:infos|messages)Block">.*?<\/h3>/s', '<h3 class="infosBlock">پوشه‌ی نصب پاک شد. آدرس پنل مدیریت: <span dir="ltr">panel/</span></h3>', $code, 1, $a);
$code = $is8
    ? str_replace('onclick="window.open(admin)"', 'onclick="window.open(\'../panel/\')"', $code, $b)
    : str_replace("onclick=\"window.open('<?php echo '../' . \$this->session->adminFolderName; ?>')\"", 'onclick="window.open(\'../panel/\')"', $code, $b);
if ($a !== 1 || $b !== 1) {
    fwrite(STDERR, "$view changed upstream\n");
    exit(1);
}
file_put_contents($view, $code);
echo "Installer of PrestaShop $version prepared\n";
