<?php
declare(strict_types=1);

/**
 * Public browsing uses the current tab; users remain free to open links in a
 * different tab themselves. Apply only at the public HTML presentation layer.
 * Preserve every other attribute and all saved/approved editorial snapshots.
 */
function wn_public_same_tab(string $html): string {
    // Match whole HTML tokens, including quoted values. Skip comments and raw
    // text elements so snippets, scripts, style sheets and form text are intact.
    $tokens=<<<'REGEX'
~<!--.*?-->|<(?<raw>script|style|textarea|title)(?=[\s/>])(?:[^>"']|"[^"]*"|'[^']*')*>.*?</\k<raw>\s*>|<(?<tag>[a-z][a-z0-9:-]*)(?=[\s/>])(?:[^>"']|"[^"]*"|'[^']*')*>~is
REGEX;
    $attributes=<<<'REGEX'
~\s+(?<name>[^\s=/"'<>]+)(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?~s
REGEX;
    $result=preg_replace_callback($tokens,static function(array $m)use($attributes):string{
        if(!in_array(strtolower($m['tag']??''),['a','area','base'],true))return $m[0];
        return preg_replace_callback($attributes,static function(array $attr):string{
            return strtolower($attr['name'])==='target'?'':$attr[0];
        },$m[0])??$m[0];
    },$html);
    if($result===null)throw new RuntimeException('Public navigation presentation failed.');
    return $result;
}

/** Public input pages intentionally suppress indexing and analytics, but still
 * belong to public navigation. Do not change private token/account workflows. */
function wn_public_navigation_required(bool $privatePage,string $path): bool {
    return !$privatePage||in_array($path,[
        '/founders/submit','/founders/follow-up/request',
        '/newsletter','/newsletter/preferences/request',
        '/opportunities/submit','/opportunities/suggest','/promote',
    ],true);
}
