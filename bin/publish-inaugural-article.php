<?php
declare(strict_types=1);
/** Preserve the canonical article and publication state. Replace the
 * superseded personal introduction, never unrelated editorial records. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/professional_profile.php';
$slug='impact-driven-inspiration';$lock='waithaka-inaugural-impact-driven-inspiration';$pdo=db();
$q=$pdo->prepare('SELECT GET_LOCK(?,10)');$q->execute([$lock]);
if((int)$q->fetchColumn()!==1)throw new RuntimeException('Professional introduction publishing is busy.');
try{
 $html=file_get_contents(dirname(__DIR__).'/app/content/impact-driven-inspiration.html');
 if(!is_string($html))throw new RuntimeException('Professional introduction source missing.');
 $body=sanitize_html($html);$fields=professional_intro_fields($body);
 if(mb_strlen(plain_text($body))<2500||professional_retired_story_material($fields))throw new RuntimeException('Professional introduction source requires review.');
 $pdo->beginTransaction();
 $q=$pdo->prepare('SELECT * FROM posts WHERE slug=? FOR UPDATE');$q->execute([$slug]);$prior=$q->fetch(PDO::FETCH_ASSOC);
 $tags=['Waithaka Ndegwa','Social Entrepreneurship','Agribusiness','Infrastructure','Innovation','Technology','Renewable Energy','Sustainability','Travel','Culture'];
 $category=$pdo->prepare('SELECT id FROM categories WHERE slug=?');$category->execute(['social-entrepreneurship']);$categoryId=$category->fetchColumn();
 if(!$categoryId)throw new RuntimeException('The Social Entrepreneurship topic is missing.');
 if($prior){
  $selected=array_intersect_key($prior,$fields);
  if(!professional_retired_story_material($selected)){
   $pdo->commit();fwrite(STDOUT,"Professional introduction already current or independently edited.\n");return;
  }
  $id=(int)$prior['id'];
  $q=$pdo->prepare('SELECT version FROM post_drafts WHERE post_id=? FOR UPDATE');$q->execute([$id]);$draftVersion=$q->fetchColumn();
  $set=implode(',',array_map(static fn($key)=>$key.'=?',array_keys($fields)));
  $pdo->prepare('UPDATE posts SET '.$set.',category_id=?,updated_at=NOW() WHERE id=?')->execute([...array_values($fields),(int)$categoryId,$id]);
  // Private work is not public content; keep it private and reject stale editors.
  if($draftVersion!==false)$pdo->prepare('UPDATE post_drafts SET version=version+1,updated_at=NOW() WHERE post_id=?')->execute([$id]);
  assign_tags($id,$tags);
  $pdo->commit();if(function_exists('editorial_sync_discovery'))editorial_sync_discovery();
  fwrite(STDOUT,"Replaced superseded public introduction; publication state and canonical URL retained.\n");
 }else{
  $owner=(int)(comm_config()['owner']??0);$writer=null;
  if($owner>0){$q=$pdo->prepare('SELECT id FROM users WHERE id=? AND is_active=1');$q->execute([$owner]);$writer=$q->fetchColumn();}
  else{$users=$pdo->query('SELECT id FROM users WHERE is_active=1 ORDER BY id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);if(count($users)===1)$writer=$users[0];}
  if(!$writer)throw new RuntimeException('A unique active website owner must be configured.');
  $groups=json_encode(['personal-experiences','ideas-perspectives'],JSON_THROW_ON_ERROR);
  $cols=implode(',',array_keys($fields));$marks=implode(',',array_fill(0,count($fields),'?'));
  $pdo->prepare("INSERT INTO posts (user_id,category_id,slug,$cols,series_name,status,is_selected,published_at,article_groups_json) VALUES (?,?,?,$marks,?,'published',1,NOW(),?)")->execute([(int)$writer,(int)$categoryId,$slug,...array_values($fields),'Purpose in Practice',$groups]);
  $id=(int)$pdo->lastInsertId();assign_tags($id,$tags);$pdo->commit();if(function_exists('editorial_sync_discovery'))editorial_sync_discovery();
  fwrite(STDOUT,"Published professional introduction at the canonical URL.\n");
 }
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
finally{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
