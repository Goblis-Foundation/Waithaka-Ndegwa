<?php
declare(strict_types=1);
require_once __DIR__.'/../app/home_presentation.php';
$styles = wn_home_styles(27000);
if (substr_count($styles,'<style ') !== 7 || strlen($styles) + 27000 > 170000) {
    throw new RuntimeException('Homepage must fit its CSS budget.');
}
$offset = 0;
foreach (['site','experience','impact','personal-refresh','brand-refresh','unified-experience','layout-refinement'] as $name) {
    $expected = '<style data-source="'.$name.'.css">'.file_get_contents(__DIR__.'/../assets/css/'.$name.'.css').'</style>';
    if (strpos($styles, $expected, $offset) !== $offset) throw new RuntimeException('CSS order or bytes changed for '.$name);
    $offset += strlen($expected) + 1;
}
if (wn_home_styles(160000) !== '' || wn_home_styles(250000) !== '') {
    throw new RuntimeException('Large documents must use the complete external stylesheet fallback.');
}
echo "PASS: homepage style budget, source order and fallback.\n";
