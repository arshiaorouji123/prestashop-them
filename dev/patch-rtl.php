<?php
// Fixes two PrestaShop bugs that break the back office in right-to-left languages.
// Run from the shop directory, before installing the language. Safe to run twice.
function patch(string $file, string $from, string $to): void
{
    $code = file_get_contents($file);
    if (str_contains($code, $to)) {
        return;
    }
    if (substr_count($code, $from) !== 1) {
        fwrite(STDERR, "$file changed upstream: check whether dev/patch-rtl.php is still needed\n");
        exit(1);
    }
    file_put_contents($file, str_replace($from, $to, $code));
}

// "theme.css?v=9.2.2" never matched its _rtl variant, so the Dashboard stayed left-to-right.
patch(
    'classes/Media.php',
    <<<'PHP'
    preg_replace('/(^[^.].*)(\.css)$/', '$1_rtl.css', $cssUri)
    PHP,
    <<<'PHP'
    preg_replace('/(^[^.].*)(\.css)(\?.*)?$/', '$1_rtl.css$3', $cssUri)
    PHP
);

// CSSJanus does not mirror four-value padding/margin containing var() or calc(), so the side menu
// covered the page content.
patch(
    'src/Core/Localization/RTL/StylesheetGenerator.php',
    '$rendered = CSSJanus::transform($content);',
    <<<'PHP'
    $rendered = CSSJanus::transform($content);
            $rendered = preg_replace_callback(
                '/(?(DEFINE)(?<paren>\((?:[^()]|(?&paren))*\))(?<value>(?:[^\s;{}()!]|(?&paren))+))'
                    . '(?<=[{;\s])((?:padding|margin)\s*:\s*)((?&value))\s+((?&value))\s+((?&value))\s+((?&value))(?=\s*[;}!])/',
                fn ($m) => str_contains($m[0], '(') ? "$m[3]$m[4] $m[7] $m[6] $m[5]" : $m[0],
                $rendered
            );
    PHP
);
