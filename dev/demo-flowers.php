<?php
/**
 * Fills the local shop with flower shop sample content (made-up products and prices).
 * Removes PrestaShop's own demo products first. Safe to run again.
 */
if (PHP_SAPI !== 'cli' && !defined('GOLBARG_SETUP')) {
    http_response_code(404);
    exit;
}
// In the XAMPP package this file sits in <shop>/golbarg-setup/.
$shop = getenv('SHOP_DIR') ?: dirname(__DIR__);
define('_PS_ADMIN_DIR_', array_values(array_filter(glob($shop . '/{admin*,panel}', GLOB_ONLYDIR | GLOB_BRACE), static fn ($dir) => is_dir($dir . '/themes')))[0]);
require $shop . '/config/config.inc.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$context = Context::getContext();
$context->employee = new Employee(1);
$lang = (int) Configuration::get('PS_LANG_DEFAULT');
$all = static fn (string $text): array => array_fill_keys(Language::getIDs(false), $text);
$photos = __DIR__ . '/demo-flowers/';
$db = Db::getInstance();

$categories = [
    'bouquets' => ['دسته‌گل', 'دسته‌گل‌های دست‌پیچ با گل شاخه‌بریده.'],
    'boxes' => ['باکس و سبد گل', 'گل چیده‌شده در باکس و سبد، آماده‌ی هدیه.'],
    'plants' => ['گل آپارتمانی', 'گلدان‌های کم‌دردسر برای خانه و محل کار.'],
    'seasonal' => ['گل فصل', 'گل‌هایی که فقط چند هفته در سال هستند.'],
];
// photo => [name, slug, price in Rial, discount %, categories (first = main), short description]
$products = [
    'rose' => ['دسته‌گل رز صورتی و اکالیپتوس', 'pink-rose-bouquet', 14500000, 0, ['bouquets'], 'رز باغی صورتی با برگ اکالیپتوس، پیچیده در کاغذ شیری.'],
    'tulip' => ['دسته‌گل لاله‌ی مرجانی و سفید', 'coral-tulip-bouquet', 11800000, 15, ['bouquets', 'seasonal'], 'لاله‌ی مرجانی و سفید، پیچیده در کاغذ ساده.'],
    'rosebox' => ['باکس رز قرمز', 'red-rose-box', 23900000, 0, ['boxes'], 'رز قرمز فشرده در باکس استوانه‌ای سبز تیره.'],
    'narcissus' => ['نرگس شیراز', 'shiraz-narcissus', 4900000, 0, ['seasonal', 'bouquets'], 'یک بغل نرگس شیراز، بسته‌شده با نخ کنفی.'],
    'sunflower' => ['دسته‌گل آفتابگردان', 'sunflower-bouquet', 8700000, 0, ['bouquets'], 'پنج شاخه آفتابگردان در کاغذ کرافت.'],
    'basket' => ['سبد گل داوودی و میخک', 'chrysanthemum-basket', 17200000, 10, ['boxes'], 'داوودی سفید، میخک صورتی و استاتیس بنفش در سبد حصیری.'],
    'orchid' => ['ارکیده‌ی سفید دوشاخه', 'white-orchid', 19500000, 0, ['plants'], 'فالانوپسیس سفید دوشاخه در گلدان سرامیکی.'],
    'snakeplant' => ['سانسوریا در گلدان سفالی', 'snake-plant', 7600000, 0, ['plants'], 'مقاوم و کم‌نیاز به آب، در گلدان سفالی مات.'],
];

// Remove the stock demo catalogue (references demo_*) and what an earlier run created (GOL-*).
foreach ($db->executeS('SELECT id_product FROM ' . _DB_PREFIX_ . 'product WHERE reference LIKE "demo\_%" OR reference LIKE "GOL-%"') as $row) {
    (new Product((int) $row['id_product']))->delete();
}
$slugs = "'clothes','men','women','accessories','stationery','home-accessories','art','" . implode("','", array_keys($categories)) . "'";
$home = (int) Configuration::get('PS_HOME_CATEGORY');
$old = $db->executeS('SELECT DISTINCT c.id_category FROM ' . _DB_PREFIX_ . 'category c JOIN ' . _DB_PREFIX_ . "category_lang l USING (id_category)
    WHERE c.id_category > $home AND (l.link_rewrite IN ($slugs) OR c.id_category <= 9) AND NOT EXISTS (SELECT 1 FROM " . _DB_PREFIX_ . 'category_product p WHERE p.id_category = c.id_category)');
foreach ($old as $row) {
    $category = new Category((int) $row['id_category']);
    if (Validate::isLoadedObject($category)) {
        $category->delete();
    }
}

$ids = [];
foreach ($categories as $slug => [$name, $description]) {
    $category = new Category();
    $category->name = $all($name);
    $category->link_rewrite = $all($slug);
    $category->description = $all("<p>$description</p>");
    $category->id_parent = $home;
    $category->active = true;
    $category->groupBox = array_column(Group::getGroups($lang), 'id_group');
    $category->add();
    $ids[$slug] = (int) $category->id;
}

$addImage = static function (Product $product, string $file) use ($all): void {
    $image = new Image();
    $image->id_product = (int) $product->id;
    $image->position = 1;
    $image->cover = true;
    $image->legend = $all(reset($product->name));
    $image->add();
    $image->associateTo([1]);
    $path = $image->getPathForCreation();
    copy($file, $path . '.jpg');
    foreach (ImageType::getImagesTypes('products') as $type) {
        ImageManager::resize($file, $path . '-' . $type['name'] . '.jpg', (int) $type['width'], (int) $type['height'], 'jpg');
    }
};

$position = 0;
foreach ($products as $photo => [$name, $slug, $price, $discount, $in, $text]) {
    $product = new Product();
    $product->reference = 'GOL-' . (101 + $position++);
    $product->name = $all($name);
    $product->link_rewrite = $all($slug);
    $product->description_short = $all("<p>$text</p>");
    $product->price = $price;
    $product->id_tax_rules_group = 0;
    $product->id_category_default = $ids[$in[0]];
    $product->active = true;
    $product->add();
    $product->addToCategories(array_merge([$home], array_map(static fn ($c) => $ids[$c], $in)));
    StockAvailable::setQuantity((int) $product->id, 0, 25);
    $addImage($product, $photos . $photo . '.jpg');
    if ($discount) {
        $special = new SpecificPrice();
        $special->id_product = (int) $product->id;
        $special->id_shop = $special->id_currency = $special->id_country = $special->id_group = $special->id_customer = 0;
        $special->price = -1;
        $special->from_quantity = 1;
        $special->reduction = $discount / 100;
        $special->reduction_type = 'percentage';
        $special->reduction_tax = 1;
        $special->from = $special->to = '0000-00-00 00:00:00';
        $special->add();
    }
}
Category::regenerateEntireNtree();

// Installed from the command line, PrestaShop 8 stores these icons as //modules/..., which browsers read as a host name.
Db::getInstance()->execute('UPDATE ' . _DB_PREFIX_ . "psreassurance SET icon = SUBSTRING(icon, 2) WHERE icon LIKE '//modules/%'");

// PrestaShop's sample carriers do not deliver to Iran, so nobody could order. Offer free pickup in the shop.
$iran = new Country(Country::getByIso('IR'));
foreach (Carrier::getCarriers($lang, true) as $row) {
    $carrier = new Carrier($row['id_carrier']);
    if ($carrier->is_free && !$carrier->getZone($iran->id_zone)) {
        $carrier->addZone($iran->id_zone);
    }
}

// Menu, name, logo, "۱۲۳ ریال" instead of "ریال۱۲۳".
Configuration::updateValue('MOD_BLOCKTOPMENU_ITEMS', implode(',', array_map(static fn ($id) => "CAT$id", $ids)));
Configuration::updateValue('HOME_FEATURED_NBR', 8);
Configuration::updateValue('PS_DETECT_COUNTRY', 0); // else an English browser makes the customer American
Configuration::updateValue('PS_SHOP_NAME', 'گلبرگ');
$db->execute('UPDATE ' . _DB_PREFIX_ . 'shop SET name = "گلبرگ" WHERE id_shop = 1');
// Made-up contact details. The theme reads WhatsApp from the fax field and opening hours from the registration field.
foreach (['PHONE' => '045-12345690', 'FAX' => '0914-123-4567', 'DETAILS' => 'هر روز ۹ تا ۲۱', 'CITY' => 'اردبیل', 'COUNTRY_ID' => Country::getByIso('IR')] as $name => $value) {
    Configuration::updateValue("PS_SHOP_$name", $value);
}
copy($photos . 'logo.png', _PS_IMG_DIR_ . 'golbarg-logo.png');
Configuration::updateValue('PS_LOGO', 'golbarg-logo.png');
$db->execute('UPDATE ' . _DB_PREFIX_ . "currency_lang SET pattern = '#,##0.00 ¤' WHERE symbol = 'ریال'");

// One banner instead of the three samples; hide the Lorem ipsum block and sample banner.
$slides = _PS_MODULE_DIR_ . 'ps_imageslider/images/';
copy($photos . 'hero.jpg', $slides . 'golbarg-hero.jpg');
copy($photos . 'hero.jpg', $slides . 'golbarg-hero_rtl.jpg');
$db->execute('DELETE FROM ' . _DB_PREFIX_ . 'homeslider WHERE id_homeslider_slides > 1');
$db->execute('DELETE FROM ' . _DB_PREFIX_ . 'homeslider_slides WHERE id_homeslider_slides > 1');
$db->execute('DELETE FROM ' . _DB_PREFIX_ . 'homeslider_slides_lang WHERE id_homeslider_slides > 1');
$db->update('homeslider_slides_lang', [
    'title' => pSQL('امروز برای کی گل می‌خری؟'),
    'description' => pSQL('<p>دسته‌گل رز و لاله، باکس گل، و گلدان برای خانه.</p><span class="btn btn-primary btn-lg">دیدن دسته‌گل‌ها</span>', true),
    'legend' => pSQL('میز کار گل‌فروشی با رز، لاله و اکالیپتوس'),
    'url' => pSQL(parse_url($context->link->getCategoryLink($ids['bouquets']), PHP_URL_PATH)),
    'image' => 'golbarg-hero.jpg',
], 'id_homeslider_slides = 1');
foreach (['ps_customtext', 'ps_banner'] as $name) {
    if ($module = Module::getInstanceByName($name)) {
        $module->disable();
    }
}

// PrestaShop skips words under three letters, but "گل" and "رز" have two.
// Searching inside words lets "گل" find "دسته‌گل".
Configuration::updateValue('PS_SEARCH_MINWORDLEN', 2);
Configuration::updateValue('PS_SEARCH_START', 1);
Search::indexation(true);

Tools::clearAllCache();
echo count($products), " products in ", count($ids), " categories\n";
