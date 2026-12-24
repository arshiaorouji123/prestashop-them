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
// name => swatch; a file name is used as a picture.
$colors = [
    'قرمز' => '#a3122a',
    'صورتی' => '#e58fa3',
    'مرجانی' => '#ef6f5c',
    'هلویی' => '#f2b27a',
    'زرد' => '#f4c91d',
    'سفید' => '#ffffff',
    'بنفش' => '#5b1f66',
    'چندرنگ' => 'mixed.jpg',
];
// photo => [name, slug, price in Rial, discount %, categories (first = main), short description, colour => photo (first = default), flower, occasions]
$products = [
    'rose' => ['دسته‌گل رز و اکالیپتوس', 'rose-eucalyptus-bouquet', 14500000, 0, ['bouquets'], 'رز باغی در چهار رنگ با برگ اکالیپتوس، پیچیده در کاغذ شیری.',
        ['صورتی' => 'rose', 'قرمز' => 'rose-red', 'سفید' => 'rose-white', 'هلویی' => 'rose-peach'], 'رز', ['تولد', 'سالگرد', 'تشکر']],
    'tulip' => ['دسته‌گل لاله', 'tulip-bouquet', 11800000, 15, ['bouquets', 'seasonal'], 'لاله‌ی تازه در سه رنگ، پیچیده در کاغذ ساده. دسته‌ی مرجانی چند شاخه لاله‌ی سفید هم دارد.',
        ['مرجانی' => 'tulip', 'زرد' => 'tulip-yellow', 'بنفش' => 'tulip-purple'], 'لاله', ['تولد', 'تشکر']],
    'rosebox' => ['باکس رز', 'rose-box', 23900000, 0, ['boxes'], 'رز فشرده در باکس استوانه‌ای سبز تیره، قرمز یا سفید.',
        ['قرمز' => 'rosebox', 'سفید' => 'rosebox-white'], 'رز', ['سالگرد', 'تولد']],
    'narcissus' => ['نرگس شیراز', 'shiraz-narcissus', 4900000, 0, ['seasonal', 'bouquets'], 'یک بغل نرگس شیراز، بسته‌شده با نخ کنفی.',
        ['سفید' => 'narcissus'], 'نرگس', ['تشکر', 'خانه‌ی نو']],
    'sunflower' => ['دسته‌گل آفتابگردان', 'sunflower-bouquet', 8700000, 0, ['bouquets'], 'پنج شاخه آفتابگردان در کاغذ کرافت.',
        ['زرد' => 'sunflower'], 'آفتابگردان', ['تولد', 'تشکر']],
    'basket' => ['سبد گل داوودی و میخک', 'chrysanthemum-basket', 17200000, 10, ['boxes'], 'داوودی سفید، میخک صورتی و استاتیس بنفش در سبد حصیری.',
        ['چندرنگ' => 'basket'], 'داوودی و میخک', ['همدردی', 'تشکر']],
    'orchid' => ['ارکیده‌ی سفید دوشاخه', 'white-orchid', 19500000, 0, ['plants'], 'فالانوپسیس سفید دوشاخه در گلدان سرامیکی.',
        ['سفید' => 'orchid'], 'ارکیده', ['خانه‌ی نو', 'سالگرد', 'همدردی']],
    'snakeplant' => ['سانسوریا در گلدان سفالی', 'snake-plant', 7600000, 0, ['plants'], 'مقاوم و کم‌نیاز به آب، در گلدان سفالی مات.',
        [], 'سانسوریا', ['خانه‌ی نو']],
];
// photo => [category, title, text, button, description of the photo]
$banners = [
    'hero' => ['bouquets', 'امروز برای کی گل می‌خری؟', 'دسته‌گل رز و لاله، باکس گل، و گلدان برای خانه.', 'دیدن دسته‌گل‌ها', 'میز کار گل‌فروشی با رز، لاله و اکالیپتوس'],
    'hero-roses' => ['rose', 'رنگ رز را خودت انتخاب کن', 'قرمز، صورتی، سفید یا هلویی، با برگ اکالیپتوس.', 'انتخاب رنگ', 'چهار دسته رز قرمز، صورتی، سفید و زرد در شیشه'],
    'hero-boxes' => ['boxes', 'یک باکس، پر از رز', 'باکس و سبد گل چیده‌شده، آماده‌ی هدیه.', 'دیدن باکس‌ها', 'باکس رز قرمز و باکس کوچک رز سفید و صورتی'],
    'hero-plants' => ['plants', 'سبزی خانه، بدون دردسر', 'ارکیده و سانسوریا با آبیاری کم زنده می‌مانند.', 'دیدن گلدان‌ها', 'ارکیده، سانسوریا و پوتوس کنار آب‌پاش برنجی'],
    'hero-seasonal' => ['seasonal', 'فصل نرگس رسید', 'گل‌هایی که فقط چند هفته در سال هستند.', 'دیدن گل‌های فصل', 'یک بغل گل نرگس در گلدان شیشه‌ای'],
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

// PrestaShop's clothing sizes, colours and materials, and what an earlier run created, as long as no product uses them.
$flowerFeatures = ['نوع گل', 'مناسبت'];
foreach ($db->executeS('SELECT DISTINCT g.id_attribute_group AS id FROM ' . _DB_PREFIX_ . 'attribute_group g JOIN ' . _DB_PREFIX_ . 'attribute_group_lang l USING (id_attribute_group)
    WHERE (g.id_attribute_group <= 4 OR l.name = "رنگ") AND NOT EXISTS (SELECT 1 FROM ' . _DB_PREFIX_ . 'attribute a JOIN ' . _DB_PREFIX_ . 'product_attribute_combination c USING (id_attribute) WHERE a.id_attribute_group = g.id_attribute_group)') as $row) {
    (new AttributeGroup((int) $row['id']))->delete();
}
foreach ($db->executeS('SELECT DISTINCT f.id_feature AS id FROM ' . _DB_PREFIX_ . 'feature f JOIN ' . _DB_PREFIX_ . 'feature_lang l USING (id_feature)
    WHERE (f.id_feature <= 2 OR l.name IN ("' . implode('","', $flowerFeatures) . '")) AND NOT EXISTS (SELECT 1 FROM ' . _DB_PREFIX_ . 'feature_product p WHERE p.id_feature = f.id_feature)') as $row) {
    (new Feature((int) $row['id']))->delete();
}

$group = new AttributeGroup();
$group->name = $group->public_name = $all('رنگ');
$group->group_type = 'color';
$group->is_color_group = true;
$group->add();
$colorIds = [];
foreach ($colors as $name => $swatch) {
    $color = new ProductAttribute();
    $color->id_attribute_group = (int) $group->id;
    $color->name = $all($name);
    $color->color = $swatch[0] === '#' ? $swatch : '';
    $color->position = count($colorIds);
    $color->add();
    if ($swatch[0] !== '#') {
        copy($photos . $swatch, _PS_COL_IMG_DIR_ . $color->id . '.jpg');
    }
    $colorIds[$name] = (int) $color->id;
}
$featureIds = $valueIds = [];
foreach ($flowerFeatures as $name) {
    $feature = new Feature();
    $feature->name = $all($name);
    $feature->add();
    $featureIds[$name] = (int) $feature->id;
}
$setFeature = static function (Product $product, string $feature, string $name) use ($all, $featureIds, &$valueIds): void {
    if (!isset($valueIds[$feature][$name])) {
        $value = new FeatureValue();
        $value->id_feature = $featureIds[$feature];
        $value->value = $all($name);
        $value->custom = false;
        $value->add();
        $valueIds[$feature][$name] = (int) $value->id;
    }
    $product->addFeaturesToDB($featureIds[$feature], $valueIds[$feature][$name]);
};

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

$addImage = static function (Product $product, string $file, string $legend, int $position) use ($all): int {
    $image = new Image();
    $image->id_product = (int) $product->id;
    $image->position = $position;
    $image->cover = $position === 1;
    $image->legend = $all($legend);
    $image->add();
    $image->associateTo([1]);
    $path = $image->getPathForCreation();
    copy($file, $path . '.jpg');
    foreach (ImageType::getImagesTypes('products') as $type) {
        ImageManager::resize($file, $path . '-' . $type['name'] . '.jpg', (int) $type['width'], (int) $type['height'], 'jpg');
    }

    return (int) $image->id;
};

$position = 0;
$productIds = [];
foreach ($products as $photo => [$name, $slug, $price, $discount, $in, $text, $variants, $flower, $occasions]) {
    $product = new Product();
    $product->reference = 'GOL-' . (101 + $position++);
    $product->name = $all($name);
    $product->link_rewrite = $all($slug);
    $product->description_short = $all("<p>$text</p>");
    $product->price = $price;
    $product->id_tax_rules_group = 0;
    $product->id_category_default = $ids[$in[0]];
    $product->active = true;
    $product->product_type = $variants ? 'combinations' : 'standard';
    $product->add();
    $productIds[$photo] = (int) $product->id;
    $product->addToCategories(array_merge([$home], array_map(static fn ($c) => $ids[$c], $in)));
    $setFeature($product, 'نوع گل', $flower);
    foreach ($occasions as $occasion) {
        $setFeature($product, 'مناسبت', $occasion);
    }
    if (!$variants) {
        StockAvailable::setQuantity((int) $product->id, 0, 25);
        $addImage($product, $photos . $photo . '.jpg', $name, 1);
    }
    $number = 0;
    foreach ($variants as $color => $file) {
        ++$number;
        $image = $addImage($product, $photos . $file . '.jpg', count($variants) > 1 ? "$name، $color" : $name, $number);
        $combination = new Combination();
        $combination->id_product = (int) $product->id;
        $combination->reference = $product->reference . '-' . $number;
        $combination->minimal_quantity = 1;
        $combination->default_on = $number === 1;
        $combination->add();
        $combination->setAttributes([$colorIds[$color]]);
        $combination->setImages([$image]);
        StockAvailable::setQuantity((int) $product->id, (int) $combination->id, 25);
    }
    if ($variants) {
        Product::updateDefaultAttribute((int) $product->id);
    }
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

// Filters beside the product lists. New colours and features values appear in them by themselves.
if (($filters = Module::getInstanceByName('ps_facetedsearch')) && $filters->id) {
    $show = ['filter_type' => 0, 'filter_show_limit' => 0];
    $template = [
        'categories' => array_merge([$home], array_values($ids)),
        'controllers' => ['category', 'manufacturer', 'supplier', 'new-products', 'best-sales', 'prices-drop'],
        'shop_list' => [1 => 1],
        'layered_selection_ag_' . $group->id => $show,
    ];
    foreach ($featureIds as $id) {
        $template["layered_selection_feat_$id"] = $show;
    }
    $template += ['layered_selection_price_slider' => $show, 'layered_selection_extras' => $show, 'layered_selection_stock' => $show];
    foreach (['layered_filter', 'layered_filter_shop'] as $table) {
        $db->execute('DELETE FROM ' . _DB_PREFIX_ . $table);
    }
    $db->insert('layered_filter', ['name' => 'گلبرگ', 'filters' => pSQL(serialize($template)), 'n_categories' => count($template['categories']), 'date_add' => date('Y-m-d H:i:s')]);
    $filterId = (int) $db->Insert_ID();
    $db->insert('layered_filter_shop', ['id_layered_filter' => $filterId, 'id_shop' => 1]);
    Configuration::updateValue('PS_LAYERED_DEFAULT_CATEGORY_TEMPLATE', $filterId); // for categories added later
    $filters->indexAttributeGroup();
    $filters->indexFeatures();
    $filters->indexAttributes();
    $filters->fullPricesIndexProcess();
    $filters->buildLayeredCategories();
}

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
// The installer puts the owner's own address here, and the footer shows it to everybody.
foreach (['EMAIL' => 'info@example.com', 'PHONE' => '045-12345690', 'FAX' => '0914-123-4567', 'DETAILS' => 'هر روز ۹ تا ۲۱', 'CITY' => 'اردبیل', 'COUNTRY_ID' => Country::getByIso('IR')] as $name => $value) {
    Configuration::updateValue("PS_SHOP_$name", $value);
}
copy($photos . 'logo.png', _PS_IMG_DIR_ . 'golbarg-logo.png');
Configuration::updateValue('PS_LOGO', 'golbarg-logo.png');
$db->execute('UPDATE ' . _DB_PREFIX_ . "currency_lang SET pattern = '#,##0.00 ¤' WHERE symbol = 'ریال'");

// Own banners instead of the three samples; hide the Lorem ipsum block and sample banner.
$slides = _PS_MODULE_DIR_ . 'ps_imageslider/images/';
foreach (['homeslider', 'homeslider_slides', 'homeslider_slides_lang'] as $table) {
    $db->execute('DELETE FROM ' . _DB_PREFIX_ . $table);
}
$number = 0;
foreach ($banners as $photo => [$target, $title, $text, $button, $legend]) {
    ++$number;
    copy("$photos$photo.jpg", "{$slides}golbarg-$photo.jpg");
    copy("$photos$photo.jpg", "{$slides}golbarg-{$photo}_rtl.jpg");
    $link = isset($ids[$target]) ? $context->link->getCategoryLink($ids[$target]) : $context->link->getProductLink($productIds[$target]);
    $db->insert('homeslider', ['id_homeslider_slides' => $number, 'id_shop' => 1]);
    $db->insert('homeslider_slides', ['id_homeslider_slides' => $number, 'position' => $number, 'active' => 1]);
    foreach (Language::getIDs(false) as $id) {
        $db->insert('homeslider_slides_lang', [
            'id_homeslider_slides' => $number,
            'id_lang' => (int) $id,
            'title' => pSQL($title),
            'description' => pSQL("<p>$text</p><span class=\"btn btn-primary btn-lg\">$button</span>", true),
            'legend' => pSQL($legend),
            'url' => pSQL(substr(parse_url($link, PHP_URL_PATH), strlen(__PS_BASE_URI__) - 1)), // the module adds the shop's folder
            'image' => "golbarg-$photo.jpg",
        ]);
    }
}
Configuration::updateValue('HOMESLIDER_SPEED', 7000);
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
