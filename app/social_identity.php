<?php
declare(strict_types=1);
/** The public website and newly generated personal emails share local raster
 * icons. Keep text labels visible; a missing or blocked image is not a lost link.
 * No private community account, integration or ownership assertion is inferred. */
function social_icon_path(string $label): ?string {
    $icons=['LinkedIn'=>'linkedin','Facebook'=>'facebook','X'=>'x','Instagram'=>'instagram','Threads'=>'threads','YouTube'=>'youtube','TikTok'=>'tiktok'];
    return isset($icons[$label])?'/assets/images/social/'.$icons[$label].'.png':null;
}
function social_icon_markup(string $label): string {
    $path=social_icon_path($label);
    return $path===null?'':'<img class="public-social-icon" src="'.e(url($path)).'" width="20" height="20" alt="" aria-hidden="true" loading="lazy" decoding="async">';
}
