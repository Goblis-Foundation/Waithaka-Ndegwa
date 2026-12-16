<?php
declare(strict_types=1);

/**
 * Site-wide link policy:
 * - Absolute HTTP(S) links to other hosts open in a new tab.
 * - Same-site, relative and fragment links stay in the current tab.
 * - External new-tab links always carry noopener and noreferrer.
 * - Form targets and raw text, scripts, styles, comments and approved content
 *   are left intact.
 */
function wn_navigation_external_href(string $href): bool {
    $href=html_entity_decode(trim($href),ENT_QUOTES|ENT_HTML5,'UTF-8');
    if($href===''||preg_match('/[\x00-\x20\x7f\\\\]/',$href))return false;
    $candidate=str_starts_with($href,'//')?'https:'.$href:$href;
    $parts=parse_url($candidate);
    if(!is_array($parts)||!in_array(strtolower((string)($parts['scheme']??'')),['http','https'],true)||empty($parts['host']))return false;
    $base=parse_url(function_exists('base_url')?base_url():'https://www.waithakandegwa.com');
    $host=strtolower(rtrim((string)$parts['host'],'.'));
    $baseHost=strtolower(rtrim((string)($base['host']??'www.waithakandegwa.com'),'.'));
    $normalise=static fn(string $value):string=>preg_replace('/^www\./i','',strtolower(rtrim($value,'.')))??strtolower(rtrim($value,'.'));
    $allowed=function_exists('app_config')?app_config('allowed_hosts',[]):[];
    if(!is_array($allowed))$allowed=[];
    $internal=[$normalise($baseHost)];
    foreach($allowed as$candidate)if(is_string($candidate)&&trim($candidate)!=='')$internal[]=$normalise($candidate);
    return !in_array($normalise($host),array_unique($internal),true);
}

/** Exact institutional routes retired from the personal site. Empty string
 * means remove a legacy resource hyperlink without changing its historic words
 * or pretending an equivalent worksheet exists elsewhere. */
function wn_institutional_retired_href(string $href):?string {
    $decoded=html_entity_decode(trim($href),ENT_QUOTES|ENT_HTML5,'UTF-8');
    if($decoded===''||preg_match('/[\x00-\x20\x7f\\\\]/',$decoded))return null;
    $parts=parse_url(str_starts_with($decoded,'//')?'https:'.$decoded:$decoded);
    if(!is_array($parts)||isset($parts['user'])||isset($parts['pass']))return null;
    if(isset($parts['host'])){
        if(!in_array(strtolower((string)($parts['scheme']??'')),['http','https'],true)||wn_navigation_external_href($decoded))return null;
    }elseif(!str_starts_with($decoded,'/')||str_starts_with($decoded,'//'))return null;
    // Match the public router's trailing-slash normalization for retired institutional paths.
    $path=rtrim((string)($parts['path']??''),'/');
    if($path==='/resources'||str_starts_with($path,'/resources/'))return '';
    if($path==='/ubunifu'&&($parts['fragment']??'')==='jikimu-access')return 'https://www.goblisfoundation.org/join-jikimu/';
    if(in_array($path,['/ubunifu','/ubunifu/access'],true))return 'https://www.ubunifuinstitute.com/';
    if($path==='/events')return 'https://www.ubunifuinstitute.com/network/events';
    return null;
}

/** Resolve only an explicitly retired, already redirected public route.
 * Do not touch private paths, query strings, fragments or third-party URLs. */
function wn_navigation_current_href(string $href):?string {
    $institution=wn_institutional_retired_href($href);if($institution!==null)return $institution;
    $decoded=html_entity_decode(trim($href),ENT_QUOTES|ENT_HTML5,'UTF-8');
    if(str_starts_with($decoded,'/')&&!str_starts_with($decoded,'//'))return wn_retired_public_path($decoded);
    if(!preg_match('~^(?:https?://|//)~i',$decoded)||preg_match('/[\x00-\x20\x7f\\\\]/',$decoded))return null;
    $parts=parse_url(str_starts_with($decoded,'//')?'https:'.$decoded:$decoded);
    if(!is_array($parts)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['query'])||isset($parts['fragment'])||wn_navigation_external_href($decoded))return null;
    return wn_retired_public_path((string)($parts['path']??''));
}

/** Mirrors only established incoming 301 routes; no guessed redirects. */
function wn_retired_public_path(string $path):?string {
    if($path==='/media-centre')return '/contact';
    if($path==='/writing')return '/my-thoughts';
    if(preg_match('~^/writing/([a-z0-9-]+)$~D',$path,$m))return '/my-thoughts/'.$m[1];
    return null;
}

/** Apply the external-link policy and exact retired-route replacements to rendered HTML only. */
function wn_external_links_new_tab(string $html): string {
    $tokens=<<<'REGEX'
~<!--.*?-->|<(?<raw>script|style|textarea|title)(?=[\s/>])(?:[^>"']|"[^"]*"|'[^']*')*>.*?</\k<raw>\s*>|(?<closeanchor></a\s*>)|<(?<tag>[a-z][a-z0-9:-]*)(?=[\s/>])(?:[^>"']|"[^"]*"|'[^']*')*>~is
REGEX;
    $attributes=<<<'REGEX'
~\s+(?<name>[^\s=/"'<>]+)(?:\s*=\s*(?:"(?<double>[^"]*)"|'(?<single>[^']*)'|(?<bare>[^\s>]+)))?~s
REGEX;
    // Match the closing tag of a retired anchor as well as its opening tag.
    // Keep nested inline content intact, without leaving an empty actionable anchor.
    $anchorStack=[];
    $result=preg_replace_callback($tokens,static function(array $match)use($attributes,&$anchorStack):string{
        if(!empty($match['closeanchor']))return array_pop($anchorStack)===true?'':$match[0];
        $tag=strtolower($match['tag']??'');
        if(!in_array($tag,['a','area','base'],true))return $match[0];
        $href=null;$rels=[];
        if(preg_match_all($attributes,$match[0],$found,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL)){
            foreach($found as $attribute){
                $name=strtolower($attribute['name']??'');
                $value=null;
                foreach(['double','single','bare']as$key)if(array_key_exists($key,$attribute)&&$attribute[$key]!==null){$value=$attribute[$key];break;}
                if($name==='href'&&$href===null)$href=(string)($value??'');
                if($name==='rel'&&$value!==null)$rels[]=(string)$value;
            }
        }
        // HTML includes the final slash in an unquoted value such as href=/resources/.
        // Detect real closing markers before replacing or removing any attributes.
        $tail=$found?end($found):null;
        $selfClosing=preg_match('~/\s*>$~D',$match[0])===1
            && !(isset($tail['bare'])&&str_ends_with(rtrim(substr($match[0],0,-1)),$tail[0]));
        $currentHref=in_array($tag,['a','area'],true)&&$href!==null?wn_navigation_current_href($href):null;
        if($tag==='a'&&!$selfClosing)$anchorStack[]=$currentHref==='';
        if(in_array($tag,['a','area'],true)&&$currentHref==='')return '';
        $external=in_array($tag,['a','area'],true)&&$href!==null&&wn_navigation_external_href($currentHref??$href);
        $rebuilt=preg_replace_callback($attributes,static function(array $attribute)use($external,$currentHref):string{
            $name=strtolower($attribute['name']??'');
            if($name==='target'||($external&&$name==='rel'))return '';
            if($name==='href'&&$currentHref!==null)return $currentHref===''?'':' href="'.htmlspecialchars($currentHref,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'"';
            return $attribute[0];
        },$match[0]);
        if($rebuilt===null)return $match[0];
        if(!$external)return $rebuilt;
        $tokens=[];
        foreach(preg_split('/\s+/',trim(implode(' ',$rels)))?:[]as$token){
            $token=strtolower(trim($token));
            if($token!==''&&$token!=='opener')$tokens[]=$token;
        }
        foreach(['noopener','noreferrer']as$required)if(!in_array($required,$tokens,true))$tokens[]=$required;
        $tokens=array_values(array_unique($tokens));
        $position=strrpos($rebuilt,'>');
        if($position===false)return $rebuilt;
        $before=substr($rebuilt,0,$position);$after=substr($rebuilt,$position);
        if($selfClosing)$before=rtrim(preg_replace('/\/\s*$/','',$before)??$before);
        $rel=htmlspecialchars(implode(' ',$tokens),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return $before.' target="_blank" rel="'.$rel.'"'.($selfClosing?' /':'').$after;
    },$html);
    if($result===null)throw new RuntimeException('External-link navigation policy failed.');
    return $result;
}

/** Public input pages intentionally suppress indexing and analytics, but still
 * use the public shell. This routing decision does not alter link behavior. */
function wn_public_navigation_required(bool $privatePage,string $path): bool {
    return !$privatePage||in_array($path,[
        '/founders/submit','/founders/follow-up/request',
        '/newsletter','/newsletter/preferences/request',
        '/opportunities/submit','/opportunities/suggest','/promote',
    ],true);
}
