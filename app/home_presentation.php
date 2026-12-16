<?php
declare(strict_types=1);

const WN_HOME_HERO_SIZES = '(max-width: 380px) calc(100vw - 67px), (max-width: 560px) calc(100vw - 82px), (max-width: 820px) calc(100vw - 122px), (max-width: 1050px) 330px, 480px';

/** Keep the preload and the actual image on the same responsive candidate. */
function wn_home_preload(): string {
    if (!function_exists('discovery_image_attributes')) return '';
    $hero = discovery_image_attributes(asset('images/journey/speaking.webp'), [], WN_HOME_HERO_SIZES);
    if (empty($hero['srcset']) || empty($hero['sizes'])) return '';
    // No href fallback. Browsers without responsive preloading can use the img directly.
    return '<link rel="preload" as="image" fetchpriority="high" imagesrcset="'.e($hero['srcset']).'" imagesizes="'.e($hero['sizes']).'">';
}

/** The homepage has no article, journey, newsletter form or reader widgets.
 * Inline its styles in the original cascade order. All other pages keep using
 * cacheable external files. Fall back as a unit if the page or CSS grows,
 * or a stylesheet starts depending on a separate URL base.
 */
function wn_home_styles(int $contentBytes): string {
    $remaining = 170000 - $contentBytes; // reserve 30 KB for layout under the 200 KB continuity limit
    $output = '';
    foreach (['site','experience','impact','personal-refresh','brand-refresh','unified-experience','layout-refinement'] as $name) {
        $path = __DIR__.'/../assets/css/'.$name.'.css';
        if ($remaining < 1 || !is_readable($path) || is_link($path)) return '';
        $css = file_get_contents($path, false, null, 0, $remaining + 1);
        if (!is_string($css) || $css === '' || strlen($css) > $remaining
            || preg_match('~</|@(?:import|charset)|url\s*\(~i', $css) !== 0) return '';
        $tag = '<style data-source="'.$name.'.css">'.$css.'</style>'."\n";
        $remaining -= strlen($tag);
        if ($remaining < 0) return '';
        $output .= $tag;
    }
    return $output;
}
