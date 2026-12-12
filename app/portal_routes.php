<?php
declare(strict_types=1);

/** The Portal is a presentation namespace, not a second account or router. */
function wn_portal_internal_uri(string $value):string {
    return preg_replace('~^/portal(?=/|[?#]|$)~D','/write',$value,1)??$value;
}
function wn_portal_namespace(string $value):bool {
    return preg_match('~^/(?:portal|write)(?:/|[?#]|$)~D',$value)===1;
}
/** Provider redirect URIs are registered externally. Never rewrite these. */
function wn_portal_callback(string $value):bool {
    $path=parse_url($value,PHP_URL_PATH);
    return is_string($path)&&preg_match('~^/write/(?:[a-z0-9_-]+/)*callback(?:/[a-z0-9_-]+)*/?$~D',$path)===1;
}
function wn_portal_href(string $value):string {
    if($value===''||preg_match('/[\x00-\x20\x7f\\\\]/',$value))return $value;
    $base=function_exists('base_url')?base_url():'https://www.waithakandegwa.com';
    $absolute=str_starts_with($value,$base.'/');
    $local=$absolute?substr($value,strlen($base)):$value;
    if(wn_portal_callback($local))return $value;
    if(!preg_match('~^/write(?=/|[?#]|$)~D',$local))return $value;
    // The historical opportunity inbox already redirects to the current desk.
    if(preg_match('~^/write/opportunities(?:/|[?#]|$)~D',$local))$local='/write/desk/reviews';
    $local='/portal'.substr($local,6);
    return ($absolute?$base:'').$local;
}
function wn_portal_context():bool {
    $uri=(string)($_SERVER['REQUEST_URI']??'');
    return preg_match('~^/portal(?:/|[?#]|$)~D',$uri)===1
        || (wn_portal_namespace($uri)&&!empty($_SESSION['wn_portal_preferred']));
}
function wn_portal_preferred_href(string $value):string {
    return wn_portal_context()?wn_portal_href($value):$value;
}
/** Old browser document bookmarks move to the canonical namespace. API clients,
 * non-read methods and registered callbacks retain the original exact route. */
function wn_portal_legacy_location(string $uri,string $method,string $mode,string $destination):?string {
    if(!in_array(strtoupper($method),['GET','HEAD'],true)||($mode!=='navigate'&&$destination!=='document'))return null;
    if(!preg_match('~^/write(?:/|\?|$)~D',$uri)||preg_match('/[\x00-\x20\x7f\\\\]/',$uri)||wn_portal_callback($uri))return null;
    $path=parse_url($uri,PHP_URL_PATH);
    if(!is_string($path)||!preg_match('~^/write(?:/[A-Za-z0-9_-]+)*/?$~D',$path))return null;
    return wn_portal_href($uri);
}
/** Rewrite actual URL attributes only, not prose, script source, stored records
 * or external URLs. Reuse the exact local-route contract in new Portal pages. */
function wn_portal_html(string $html):string {
    $tokens=<<<'REGEX'
~<!--.*?-->|<(?<raw>script|style|textarea|title)(?=[\s/>])(?:[^>"']|"[^"]*"|'[^']*')*>.*?</\k<raw>\s*>|<(?<tag>[a-z][a-z0-9:-]*)(?=[\s/>])(?:[^>"']|"[^"]*"|'[^']*')*>~is
REGEX;
    $attributes=<<<'REGEX'
~\s+(?<name>[^\s=/"'<>]+)(?:\s*=\s*(?:"(?<double>[^"]*)"|'(?<single>[^']*)'|(?<bare>[^\s>]+)))?~s
REGEX;
    $result=preg_replace_callback($tokens,static function(array $tag)use($attributes):string{
        if(empty($tag['tag']))return $tag[0];
        return preg_replace_callback($attributes,static function(array $a):string{
            $name=strtolower($a['name']);
            if(!in_array($name,['href','action','formaction','src','poster'],true)&&!str_starts_with($name,'data-'))return $a[0];
            $raw=$a['double']??$a['single']??$a['bare']??null;
            if(!is_string($raw)||$raw==='')return $a[0];
            $value=html_entity_decode($raw,ENT_QUOTES|ENT_HTML5,'UTF-8');$next=wn_portal_href($value);
            return $next===$value?$a[0]:' '.$a['name'].'="'.htmlspecialchars($next,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"';
        },$tag[0],-1,$count,PREG_UNMATCHED_AS_NULL)??$tag[0];
    },$html);
    if($result===null)throw new RuntimeException('Portal navigation policy failed.');
    return $result;
}
