<?php
/**
 * Last step of the web installer: flower shop content, a fixed back office address and cleaning up.
 * Called by the installer's page with the token of that installation; useless afterwards.
 */
$root = dirname(__DIR__);
$token = is_file(__DIR__ . '/token.php') ? require __DIR__ . '/token.php' : '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($token) || $token === '' || !is_string($_POST['token'] ?? null)
    || !hash_equals($token, $_POST['token']) || !is_file("$root/app/config/parameters.php")) {
    http_response_code(404);
    exit;
}
@set_time_limit(0);
ignore_user_abort(true);
ob_start();
$done = false;
$answer = static function (bool $success, string $message = '') use (&$done): void {
    $done = true;
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json');
    echo json_encode(['success' => $success, 'message' => $message]);
};
register_shutdown_function(static function () use (&$done, $answer): void {
    if (!$done) {
        $answer(false, error_get_last()['message'] ?? 'finish.php stopped');
    }
});

try {
    if (!empty($_POST['flowers'])) {
        define('GOLBARG_SETUP', true);
        require __DIR__ . '/demo-flowers.php';
    }
} catch (Throwable $e) {
    $answer(false, $e->getMessage());
    exit;
}

// PrestaShop gives the back office a random folder name; a fixed one is easier to remember on localhost.
if (!is_dir("$root/panel")) {
    $admin = array_values(array_filter(glob("$root/admin*", GLOB_ONLYDIR), static fn ($dir) => is_file("$dir/index.php") && is_dir("$dir/themes")))[0] ?? '';
    // An open file or a virus scanner can hold the folder for a moment on Windows.
    for ($try = 0; $admin && $try < 20 && !@rename($admin, "$root/panel"); ++$try) {
        usleep(500000);
    }
    if (!is_dir("$root/panel")) {
        $answer(false, 'The folder ' . basename($admin) . ' could not be renamed to panel. Close programs that use it and reload this page.');
        exit;
    }
}
$delete = static function (string $path) use (&$delete): void {
    foreach (is_dir($path) && !is_link($path) ? array_diff(scandir($path), ['.', '..']) : [] as $item) {
        $delete("$path/$item");
    }
    is_dir($path) && !is_link($path) ? @rmdir($path) : @unlink($path);
};
$answer(true);
// Anything loaded after this point could be missing, so end the shop's own work first.
$delete("$root/var/cache/prod");
$delete("$root/var/cache/dev");
$delete("$root/install"); // the back office stays locked while the installer exists
$delete(__DIR__);
