<?php
declare(strict_types=1);
require_once __DIR__.'/../app/field_operations.php';
require_once __DIR__.'/../app/document_library.php';
require_once __DIR__.'/../app/portal_routes.php';

// Synthetic images and private storage doubles only.
function photo_check(bool $ok,string $label):void{if(!$ok)throw new LogicException($label);}
function photo_denied(callable $operation):void{
 try{$operation();}catch(InvalidArgumentException|RuntimeException){return;}
 throw new LogicException('An invalid photo review was allowed.');
}
function comm_config():array{return ['owner'=>14];}
function docbox_owned(int $uid,string $id):array{
 $r=$GLOBALS['records'][$id]??null;
 if(!$r||$r['owner']!==$uid)throw new InvalidArgumentException('Unavailable.');
 return $r;
}
function docbox_bytes(array $r):string{
 $GLOBALS['readCount']++;
 $bytes=$GLOBALS['files'][$r['id']];
 if(!hash_equals($r['sha256'],hash('sha256',$bytes)))throw new RuntimeException('Invalid original.');
 if($GLOBALS['archiveDuringRead'])$GLOBALS['records'][$r['id']]['archived']=true;
 return $bytes;
}
function photo_fixture(string $char,string $format,int $width):array{
 $id=str_repeat($char,32);
 $test=imagecreatetruecolor($width,32);
 imagefill($test,0,0,imagecolorallocate($test,26,94,86));
 ob_start();
 try{
  if($format==='jpg')imagejpeg($test);else imagepng($test);
  $bytes=ob_get_contents().'PRIVATE_TRAILER';
 }finally{ob_end_clean();}
 $GLOBALS['files'][$id]=$bytes;
 return ['owner'=>14,'id'=>$id,'entity'=>'personal','format'=>$format,'version'=>2,'archived'=>false,
  'title'=>'Draft <script>X</script>','mime'=>$format==='jpg'?'image/jpeg':'image/png',
  'sha256'=>hash('sha256',$bytes),'report'=>'PRIVATE_REPORT','storage_key'=>'PRIVATE_STORAGE'];
}
function e(string $text):string{return htmlspecialchars($text,ENT_QUOTES,'UTF-8');}
function url(string $path):string{return $path;}
function asset(string $path):string{return '/assets/'.$path;}
function csrf_field():string{return '<input type="hidden" name="csrf" value="fixture">';}
function flashes():array{return [];}
function photo_view(array $libraryDocuments,?array $libraryPhotos):string{
 $librarySource=$libraryMeta=$libraryDiff=null;
 $libraryChain=$libraryRows=[];$libraryEntity=$libraryCategory='all';$libraryError='';
 ob_start();
 try{require __DIR__.'/../views/write/document_library.php';return wn_portal_html((string)ob_get_contents());}
 finally{ob_end_clean();}
}
$files=[];$readCount=0;$archiveDuringRead=false;
$a=photo_fixture('a','jpg',48);$b=photo_fixture('b','png',2048);
$records=[$a['id']=>$a,$b['id']=>$b];
$in=['before_token'=>doclib_token($a),'after_token'=>doclib_token($b),'confirm'=>'1'];
photo_denied(fn()=>doclib_photo_pair(13,$in));
foreach([['confirm'=>'0'],['before_token'=>[]],['before_token'=>$in['after_token']],['after_token'=>doclib_token(array_replace($b,['version'=>1]))]]as$alter){
 photo_denied(fn()=>doclib_photo_pair(14,array_replace($in,$alter)));
}
foreach([['owner'=>12],['archived'=>true],['entity'=>'unassigned'],['entity'=>'goblis-group'],['format'=>'pdf'],['sha256'=>str_repeat('c',64)]]as$alter){
 $records[$b['id']]=array_replace($b,$alter);
 photo_denied(fn()=>doclib_photo_pair(14,$in));
}
$records[$b['id']]=$b;
photo_check($readCount===0,'Both exact selections must pass before reading originals.');
$initial=photo_view($records,null);
photo_check(str_contains($initial,'compare-images')&&!str_contains($initial,'data:image/'),'Opening the library must never load images.');
$pair=doclib_photo_pair(14,$in);
photo_check($readCount===2&&!$pair['same_bytes']&&$pair['after']['preview_width']===1024&&$pair['after']['preview_height']===16,'Verified pair or preview bounds changed.');
foreach(['before','after']as$side){
 $preview=base64_decode($pair[$side]['jpeg'],true);
 photo_check($preview!==false&&getimagesizefromstring($preview)[2]===IMAGETYPE_JPEG&&!str_contains($preview,'PRIVATE_TRAILER'),'Previews must re-encode only pixels.');
}
$page=photo_view($records,$pair);
photo_check(substr_count($page,'data:image/jpeg;base64,')===2&&str_contains($page,'/portal/documents?id='.$a['id'])&&str_contains($page,$b['sha256']),'Preview provenance or routing is missing.');
photo_check(!str_contains($page,'<script>X')&&!str_contains($page,'PRIVATE_REPORT')&&!str_contains($page,'PRIVATE_STORAGE'),'Private metadata or active titles leaked.');
$records[$b['id']]['mime']='image/jpeg';
photo_denied(fn()=>doclib_photo_pair(14,$in));
$records[$b['id']]=$b;
$large=photo_fixture('c','png',8193);
photo_denied(fn()=>doclib_photo_preview($large));
$archiveDuringRead=true;
photo_denied(fn()=>doclib_photo_pair(14,$in));
$archiveDuringRead=false;$records=[$a['id']=>$a,$b['id']=>$b];
$files[$b['id']].='changed';
photo_denied(fn()=>doclib_photo_pair(14,$in));
echo "PASS: private image comparison, owner isolation, exact revisions, file integrity and safe rendering.\n";
