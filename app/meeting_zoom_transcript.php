<?php
declare(strict_types=1);

/** A UUID identifies an immutable Zoom meeting occurrence; a recurring
 * numeric meeting number would silently select the latest occurrence. */
function mart_zoom_uuid(mixed $id):string {
 if(!is_string($id)||!preg_match('~^[A-Za-z0-9+/]{22}==$~D',$id))throw new InvalidArgumentException('Use the exact Zoom meeting instance UUID, not its numeric meeting number.');
 $bytes=base64_decode($id,true);
 if(!is_string($bytes)||strlen($bytes)!==16||base64_encode($bytes)!==$id)throw new InvalidArgumentException('Use the canonical Zoom meeting instance UUID.');
 return $id;
}
function mart_zoom_transcript_endpoint(string $id):string{
 $id=mart_zoom_uuid($id);$encoded=rawurlencode($id);
 if(str_contains($id,'/'))$encoded=rawurlencode($encoded);
 return 'https://api.zoom.us/v2/meetings/'.$encoded.'/transcript';
}
/** No user-pasted URLs, arbitrary hosts, queries, redirects, or credentials
 * embedded in a URL. A provider response outside this pilot allowlist is
 * left for manual download rather than sending a bearer to another origin. */
function mart_zoom_download_url(mixed $value):string{
 if(!is_string($value)||strlen($value)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$value))throw new RuntimeException('The Zoom transcript download address is not supported. Use Zoom’s native download.');
 $p=parse_url($value);$host=strtolower($p['host']??'');$path=$p['path']??'';
 if(($p['scheme']??null)!=='https'||!preg_match('~^(?:[a-z0-9](?:[a-z0-9-]{0,62})\.)?zoom\.(?:us|com)$~D',$host)||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['query'])||isset($p['fragment'])||!preg_match('~^/rec/meeting/transcript/download/[A-Za-z0-9._=-]{1,1000}$~D',$path)||str_contains($path,'..'))throw new RuntimeException('The Zoom transcript download address is outside the supported direct HTTPS route. Use Zoom’s native download.');
 return 'https://'.$host.$path;
}
function mart_zoom_metadata(string $uuid,array $c,array $headers,callable $http):array{
 $uuid=mart_zoom_uuid($uuid);$data=mart_json($http,mart_zoom_transcript_endpoint($uuid),$headers)['data'];
 if(($data['meeting_id']??null)!==$uuid||($data['host_id']??null)!==$c['external_id'])throw new RuntimeException('The returned Zoom transcript is not the exact instance hosted by the confirmed account.');
 if(($data['can_download']??null)!==true)throw new RuntimeException('Zoom has not made this transcript available for download.');
 $url=mart_zoom_download_url($data['download_url']??null);
 return ['id'=>$uuid,'title'=>mart_label($data['meeting_topic']??null,'Zoom meeting transcript'),'created'=>mart_timestamp($data['transcript_created_time']??null),'url'=>$url];
}
