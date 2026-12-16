<?php
declare(strict_types=1);
/** Private classification overlay for immutable Document Inbox originals.
 * No automatic deletion, provider calls, file copying or external sharing. */
function doclib_owner(int $uid):void{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))throw new InvalidArgumentException('Private document library unavailable.');
}
function doclib_categories():array{return ['unclassified'=>'Unclassified','agreement'=>'Agreements and contracts','correspondence'=>'Correspondence','finance'=>'Financial records','project'=>'Project evidence','travel'=>'Travel records','research'=>'Research and publications','administration'=>'Administration','other'=>'Other'];}
function doclib_key(int $uid,string $id):string{return 'document.library.'.$uid.'.'.docbox_id($id);}
function doclib_token(array $d):string{return $d['id'].':'.$d['version'].':'.$d['sha256'];}
function doclib_source(int $uid,mixed $token,bool $active=false):array{
 doclib_owner($uid);
 if(!is_string($token)||!preg_match('/^([a-f0-9]{32}):([1-9][0-9]{0,9}):([a-f0-9]{64})$/D',$token,$m))throw new InvalidArgumentException('Choose an exact retained original.');
 $d=docbox_owned($uid,$m[1]);
 if(($d['id']??null)!==$m[1]||(string)$d['version']!==$m[2]||!hash_equals($d['sha256'],$m[3])||($active&&!empty($d['archived'])))throw new InvalidArgumentException('The document changed or was archived. Reload the original.');
 return $d;
}
function doclib_catalogue(int $uid):array{
 doclib_owner($uid);$out=[];foreach(comm_records('document.library.'.$uid,200)as$r){
  if(($r['owner']??null)!==$uid)throw new RuntimeException('Document classification ownership mismatch.');
  $id=docbox_id($r['id']??null);if(isset($out[$id]))throw new RuntimeException('Duplicate document classification.');$out[$id]=$r;
 }return $out;
}
function doclib_meta(int $uid,array $d,?array $catalogue=null):array{
 doclib_owner($uid);if(($d['owner']??null)!==$uid)throw new InvalidArgumentException('Private original unavailable.');
 $r=$catalogue===null?comm_get(doclib_key($uid,$d['id'])):($catalogue[$d['id']]??[]);
 if(!$r)return ['id'=>$d['id'],'owner'=>$uid,'entity'=>$d['entity'],'sha256'=>$d['sha256'],'category'=>'unclassified','folder'=>'','tags'=>[],'previous'=>null,'review_due'=>'','retention_note'=>'','version'=>0,'history'=>[],'updated'=>0];
 if(($r['owner']??null)!==$uid||($r['id']??null)!==$d['id']||($r['entity']??null)!==$d['entity']||!hash_equals($r['sha256']??'',$d['sha256']))throw new RuntimeException('Classification does not match the retained original.');
 return $r;
}
function doclib_tags(mixed $v):array{
 if(!is_string($v)||mb_strlen($v)>400)throw new InvalidArgumentException('Use up to eight comma-separated tags.');
 $tags=[];foreach(explode(',',$v)as$part){
  $t=reader_text(trim($part),'Tag',40);if($t==='')continue;
  if(preg_match('/[\r\n\t]/u',$t))throw new InvalidArgumentException('Tags must be on one line.');
  $k=mb_strtolower($t,'UTF-8');if(!isset($tags[$k]))$tags[$k]=$t;
 }
 if(count($tags)>8)throw new InvalidArgumentException('Use up to eight tags.');return array_values($tags);
}
function doclib_fields(array $r):array{return array_intersect_key($r,array_flip(['category','folder','tags','previous','review_due','retention_note']));}
function doclib_previous(int $uid,array $d,mixed $token,bool $confirmed):?array{
 if($token===''||$token===null)return null;
 if(!$confirmed)throw new InvalidArgumentException('Confirm the earlier original belongs to this document version chain.');
 $p=doclib_source($uid,$token);if($p['id']===$d['id']||$p['entity']!==$d['entity']||$d['entity']==='unassigned')throw new InvalidArgumentException('Choose a distinct earlier original in the exact same classified context.');
 docbox_bytes($p);
 $seen=[$d['id']=>true];$cursor=$p;
 for($n=0;$n<201;$n++){
  if(isset($seen[$cursor['id']]))throw new InvalidArgumentException('That version link would create a cycle.');
  $seen[$cursor['id']]=true;$m=doclib_meta($uid,$cursor);$next=$m['previous'];
  if($next===null)return ['id'=>$p['id'],'sha256'=>$p['sha256'],'entity'=>$p['entity']];
  $cursor=docbox_owned($uid,docbox_id($next['id']??null));
  if($cursor['entity']!==$d['entity']||!hash_equals($next['sha256']??'',$cursor['sha256']))throw new InvalidArgumentException('An earlier version association needs review.');
 }
 throw new RuntimeException('Version chain exceeds the bounded review capacity.');
}
function doclib_save(int $uid,array $in):array{
 doclib_owner($uid);field_confirm($in);
 return comm_lock('document.inbox.'.$uid,function()use($uid,$in){
  $d=doclib_source($uid,$in['source_token']??null,true);
  if($d['entity']==='unassigned')throw new InvalidArgumentException('Classify the original organisation context in the source workflow before linking library metadata.');
  return comm_lock('document.library.'.$uid,function()use($uid,$d,$in){
   $r=doclib_meta($uid,$d);field_revision($r,$in);
   $folder=reader_text($in['folder']??'','Folder label',120);if(preg_match('/[\r\n\t]/u',$folder))throw new InvalidArgumentException('Use one readable folder label.');
   $due=$in['review_due']??'';if($due!=='')$due=comm_date($due);
   $fields=['category'=>field_choice($in['category']??null,doclib_categories(),'document category'),'folder'=>$folder,
    'tags'=>doclib_tags($in['tags']??''),'previous'=>doclib_previous($uid,$d,$in['previous_token']??'',($in['version_confirm']??null)==='1'),
    'review_due'=>$due,'retention_note'=>reader_text($in['retention_note']??'','Retention review note',1000)];
   if($fields['review_due']!==''&&$fields['retention_note']==='')throw new InvalidArgumentException('Record the reason for the retention review date.');
   if(doclib_fields($r)===$fields)return $r;
   if(count($r['history'])>=40)throw new RuntimeException('Classification history is full; preserve this record.');
   if($r['version']>0)$r['history'][]=['prior'=>doclib_fields($r),'at'=>time()];
   $r=array_replace($r,$fields);$r['version']++;$r['updated']=time();comm_put(doclib_key($uid,$d['id']),$r);return $r;
  });
 });
}
function doclib_chain(int $uid,array $d):array{
 $out=[];$seen=[$d['id']=>true];$cursor=$d;
 for($n=0;$n<200;$n++){
  $prev=doclib_meta($uid,$cursor)['previous'];if($prev===null)return $out;
  try{
   $p=docbox_owned($uid,docbox_id($prev['id']??null));
   if(isset($seen[$p['id']])||$p['entity']!==$d['entity']||!hash_equals($prev['sha256']??'',$p['sha256']))throw new RuntimeException('Version link needs review.');
   $seen[$p['id']]=true;$out[]=['id'=>$p['id'],'title'=>$p['title'],'archived'=>!empty($p['archived']),'status'=>'retained original'];$cursor=$p;
  }catch(Throwable){$out[]=['id'=>null,'title'=>'Earlier original unavailable','archived'=>false,'status'=>'review required'];return $out;}
 }
 $out[]=['id'=>null,'title'=>'Version chain limit reached','archived'=>false,'status'=>'review required'];return $out;
}
function doclib_units(string $bytes,array $d):array{
 $s=docbox_source($bytes,$d);
 if($s['visual'])throw new InvalidArgumentException('Use image review for JPEG and PNG originals. Local text comparison does not support PDFs or photos.');
 $units=[];$size=0;
 foreach($s['sources']as$ref=>$text){
  if(!is_string($text))throw new InvalidArgumentException('Unsupported extracted source representation.');
  $size+=strlen($text);
  if(count($units)>=250||$size>64000)throw new InvalidArgumentException('Compare documents with at most 250 extracted units and 64 KB of extracted text per original. No partial comparison was produced.');
  $units[]=['ref'=>(string)$ref,'text'=>$text];
 }
 return ['units'=>$units,'warnings'=>$s['warnings']??[]];
}
/** Exact longest-common-subsequence diff, bounded to 250 source units each.
 * Matches compare extracted text, not position; line references stay with each original. */
function doclib_diff(array $a,array $b):array{
 $n=count($a);$m=count($b);if($n>250||$m>250)throw new InvalidArgumentException('Comparison exceeds the bounded source size.');
 $dp=array_fill(0,$n+1,array_fill(0,$m+1,0));
 for($i=$n-1;$i>=0;$i--)for($j=$m-1;$j>=0;$j--)$dp[$i][$j]=$a[$i]['text']===$b[$j]['text']?1+$dp[$i+1][$j+1]:max($dp[$i+1][$j],$dp[$i][$j+1]);
 $i=0;$j=0;$rows=[];$counts=['same'=>0,'removed'=>0,'added'=>0];
 while($i<$n||$j<$m){
  if($i<$n&&$j<$m&&$a[$i]['text']===$b[$j]['text']){$rows[]=['type'=>'same','before'=>$a[$i++],'after'=>$b[$j++]];$counts['same']++;}
  elseif($i<$n&&($j===$m||$dp[$i+1][$j]>=$dp[$i][$j+1])){$rows[]=['type'=>'removed','before'=>$a[$i++],'after'=>null];$counts['removed']++;}
  else{$rows[]=['type'=>'added','before'=>null,'after'=>$b[$j++]];$counts['added']++;}
 }
 return ['rows'=>$rows,'counts'=>$counts];
}
function doclib_compare(int $uid,array $in):array{
 doclib_owner($uid);field_confirm($in);
 // Read exact source snapshots and verify immutable content. No model or external
 // comparison provider; existing configured private storage may be read.
 $a=doclib_source($uid,$in['before_token']??null);$b=doclib_source($uid,$in['after_token']??null);
 if($a['id']===$b['id']||$a['entity']!==$b['entity']||$a['entity']==='unassigned')throw new InvalidArgumentException('Compare two distinct originals from the same classified context.');
 if($a['format']!==$b['format']||!in_array($a['format'],['txt','csv','ics','docx','xlsx','pptx'],true))throw new InvalidArgumentException('Compare matching supported text or Office formats. Use image review for JPEG and PNG originals.');
 $u=doclib_units(docbox_bytes($a),$a);$v=doclib_units(docbox_bytes($b),$b);
 $diff=doclib_diff($u['units'],$v['units']);
 return $diff+['before'=>['id'=>$a['id'],'title'=>$a['title'],'sha256'=>$a['sha256'],'version'=>$a['version']],
  'after'=>['id'=>$b['id'],'title'=>$b['title'],'sha256'=>$b['sha256'],'version'=>$b['version']],
  'warnings'=>array_values(array_unique(array_merge($u['warnings'],$v['warnings']))),'format'=>$a['format'],'entity'=>$a['entity']];
}
/** Decode one verified raster at a time. Re-encode its pixels in memory so
 * file metadata, embedded payloads and storage locations stay out of the page. */
function doclib_photo_preview(array $d):array{
 $bytes=docbox_bytes($d);
 $info=@getimagesizefromstring($bytes);
 $format=['jpg'=>IMAGETYPE_JPEG,'png'=>IMAGETYPE_PNG][$d['format']]??null;
 if(!$format||!$info||$info[2]!==$format||$info['mime']!==$d['mime'])throw new InvalidArgumentException('A selected image could not be verified.');
 [$w,$h]=$info;
 if(min($w,$h)<1||max($w,$h)>8192||$w*$h>12500000)throw new InvalidArgumentException('Each preview supports up to 12.5 megapixels with a maximum of 8,192 pixels on either side. Review larger originals separately.');
 $scale=min(1,1024/max($w,$h));
 $width=max(1,(int)round($w*$scale));
 $height=max(1,(int)round($h*$scale));
 $source=@imagecreatefromstring($bytes);
 if(!$source||imagesx($source)!==$w||imagesy($source)!==$h)throw new InvalidArgumentException('A selected image could not be decoded.');
 unset($bytes);
 $preview=imagecreatetruecolor($width,$height);
 if(!$preview||!imagefill($preview,0,0,imagecolorallocate($preview,255,255,255))||
    !imagecopyresampled($preview,$source,0,0,0,0,$width,$height,$w,$h))throw new RuntimeException('The preview could not be prepared.');
 unset($source);
 if(!ob_start())throw new RuntimeException('The preview could not be prepared.');
 try{
  if(!@imagejpeg($preview,null,88))throw new RuntimeException('The preview could not be encoded.');
  $jpeg=ob_get_contents();
 }finally{ob_end_clean();}
 if(!is_string($jpeg)||!str_starts_with($jpeg,"\xff\xd8")||!str_ends_with($jpeg,"\xff\xd9"))throw new RuntimeException('The preview is incomplete.');
 return ['id'=>$d['id'],'title'=>$d['title'],'format'=>$d['format'],'version'=>$d['version'],'sha256'=>$d['sha256'],
  'width'=>$w,'height'=>$h,'preview_width'=>$width,'preview_height'=>$height,'jpeg'=>base64_encode($jpeg)];
}
function doclib_photo_pair(int $uid,array $in):array{
 doclib_owner($uid);field_confirm($in);
 $a=doclib_source($uid,$in['before_token']??null,true);
 $b=doclib_source($uid,$in['after_token']??null,true);
 $entity=portfolio_record_context($a);
 if($a['id']===$b['id']||$entity==='unassigned'||$entity!==portfolio_record_context($b))throw new InvalidArgumentException('Choose two different images from the same organisation.');
 foreach([$a,$b]as$d)if(!in_array($d['format'],['jpg','png'],true))throw new InvalidArgumentException('Choose JPEG or PNG originals for visual review.');
 $before=doclib_photo_preview($a);
 $after=doclib_photo_preview($b);
 // Re-check the selected revisions after both private reads.
 doclib_source($uid,$in['before_token'],true);
 doclib_source($uid,$in['after_token'],true);
 return ['entity'=>$entity,'before'=>$before,'after'=>$after,'same_bytes'=>hash_equals($a['sha256'],$b['sha256'])];
}
function doclib_exceptions(int $uid,int $now,string $selected):array{
 if($uid<1||$uid!==(int)(comm_config()['owner']??0))return [];
 $out=[];$today=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Africa/Nairobi'));$day=$today->format('Y-m-d');$soon=$today->modify('+30 days')->format('Y-m-d');$urgent=$today->modify('+3 days')->format('Y-m-d');
 $catalogue=doclib_catalogue($uid);
 foreach(docbox_records($uid)as$d){
  if(!portfolio_match($d,$selected))continue;
  $m=doclib_meta($uid,$d,$catalogue);$date=$m['review_due'];if($date===''||$date>$soon)continue;
  $out[]=['kind'=>'document retention review','title'=>$d['title'],'entity'=>$d['entity'],'reason'=>($date<$day?'Review date passed. ':'Review date approaching. ').$date.' (Nairobi). Retained original is not automatically deleted.',
   'url'=>'/write/document-library?id='.$d['id'],'critical'=>$date<=$urgent,'due_sort'=>(new DateTimeImmutable($date.' 00:00:00',new DateTimeZone('Africa/Nairobi')))->getTimestamp()];
 }
 return $out;
}
function doclib_dispatch(string $path):bool{
 if($path!=='/write/document-library')return false;
 require_auth();private_response_headers();journeys_method(['GET','HEAD','POST']);$uid=(int)current_user()['id'];
 if($uid<1||$uid!==(int)(comm_config()['owner']??0)){http_response_code(403);echo 'This document library is private.';return true;}
 $d=null;$meta=null;$chain=[];$docs=[];$rows=[];$diff=null;$photos=null;$error='';$entity='all';$category='all';
 try{
  if(isset($_GET['id']))$d=docbox_owned($uid,docbox_id($_GET['id']));
  $entity=portfolio_select($_GET['entity']??'all');$category=field_choice($_GET['category']??'all',['all'=>'All categories']+doclib_categories(),'category');
 }catch(Throwable){not_found();return true;}
 if(is_post()){verify_csrf();try{
  $action=$_POST['action']??'';
  if($action==='save'&&$d){
   $source=doclib_source($uid,$_POST['source_token']??null,true);if($source['id']!==$d['id'])throw new InvalidArgumentException('Reload this exact original.');
   $meta=doclib_save($uid,$_POST);flash('success','Private filing metadata retained. Original unchanged.');redirect(url('/write/document-library?id='.$meta['id']));
  }elseif(in_array($action,['compare','compare-images'],true)){
   if(!journeys_rate_limit('document-local-comparison',(string)$uid,20,3600))throw new RuntimeException('Comparison limit reached.');
   if($action==='compare-images')$photos=doclib_photo_pair($uid,$_POST);
   else $diff=doclib_compare($uid,$_POST);
  }else throw new InvalidArgumentException('Choose a supported document action.');
 }catch(Throwable $e){$error=$e instanceof InvalidArgumentException||get_class($e)===RuntimeException::class?$e->getMessage():'The private document action could not be confirmed.';}}
 try{
  $docs=docbox_records($uid);$catalogue=doclib_catalogue($uid);
  foreach($docs as$original)if(portfolio_match($original,$entity)){
   $m=doclib_meta($uid,$original,$catalogue);if($category==='all'||$category===$m['category'])$rows[]=['source'=>$original,'meta'=>$m];
  }
  if($d){$d=docbox_owned($uid,$d['id']);$meta=doclib_meta($uid,$d);$chain=doclib_chain($uid,$d);}
 }catch(Throwable){if($error==='')$error='Some original or classification records could not be read. Review the Document Inbox; the list may be incomplete.';}
 render_write('document_library',['writeTitle'=>'Document library','librarySource'=>$d,'libraryMeta'=>$meta,'libraryChain'=>$chain,'libraryDocuments'=>$docs,'libraryRows'=>$rows,'libraryDiff'=>$diff,'libraryPhotos'=>$photos,'libraryError'=>$error,'libraryEntity'=>$entity,'libraryCategory'=>$category]);return true;
}
