<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/functions.php';
require dirname(__DIR__).'/app/studio.php';
function studio_check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
foreach(['',str_repeat('x',6001),[],null,"\xff"]as$bad){$rejected=false;try{studio_input($bad);}catch(InvalidArgumentException){$rejected=true;}studio_check($rejected,'Malformed or excessive input must reject.');}
$fields=studio_capture_fields('A thought',"<script>alert('x')</script>\nA new line");
studio_check($fields['id']===0&&!isset($fields['status'])&&!isset($fields['published_at']),'Capture never requests publication or edits an existing post.');
studio_check(str_contains($fields['content_html'],'&lt;script&gt;')&&!str_contains($fields['content_html'],'<script>'),'Capture escapes input markup.');
studio_check(!isset($fields['source_notes'])&&!isset($fields['api_key']),'Capture does not attach private research or credentials.');
foreach(array_keys(studio_modes())as$mode){$instruction=studio_instructions($mode);studio_check(str_contains($instruction,'[VERIFY]')&&str_contains($instruction,'untrusted source material')&&str_contains($instruction,'human review'),'All AI modes retain evidence, injection and review boundaries.');}
$rejected=false;try{studio_instructions('publish');}catch(InvalidArgumentException){$rejected=true;}studio_check($rejected,'No AI publication mode exists.');
echo "PASS: capture escaping, input bounds, evidence and AI task boundaries.\n";

studio_check(studio_ai_provider('gemini')==='gemini'&&studio_ai_provider('openai')==='openai','Explicit supported AI destinations');
foreach(['other','https://example.invalid',[],null]as$bad){$rejected=false;try{studio_ai_provider($bad);}catch(InvalidArgumentException){$rejected=true;}studio_check($rejected,'Unknown or malformed AI providers reject');}

$profiles=article_studio_profiles();studio_check(array_keys($profiles)===['brief','personal','analysis','case','reference'],'Five flexible editorial formats retained.');
foreach($profiles as$key=>$profile){$prompt=article_studio_instructions('draft',$key);studio_check(str_contains($prompt,$profile['range'])&&str_contains($prompt,'not a quota')&&str_contains($prompt,'[VERIFY]')&&str_contains($prompt,'No HTML'),'Draft instruction preserves flexible length, evidence checks and safe formatting.');}
studio_check(str_contains(article_studio_instructions('audit','analysis'),'Independently audit')&&str_contains(article_studio_instructions('research','analysis'),'not a draft or a claim of web research'),'Audit and research planning are distinct.');
studio_check(article_studio_provider('draft','openai')==='openai'&&article_studio_provider('audit','anthropic')==='anthropic','Lead drafting and independent Claude audit have distinct provider authority.');
foreach(['openai','gemini','foundry','bedrock','anthropic'] as $provider)studio_check(article_studio_provider('review',$provider)===$provider&&article_studio_provider('research',$provider)===$provider,'Supplementary review and research retain the selected provider.');
foreach([['audit','openai'],['audit','gemini'],['draft','anthropic'],['review','invalid'],['publish','openai']]as[$task,$provider]){$rejected=false;try{article_studio_provider($task,$provider);}catch(InvalidArgumentException){$rejected=true;}studio_check($rejected,'Incompatible task or provider must reject.');}
studio_check(str_contains(article_studio_instructions('review','analysis'),'supplementary editorial review'),'Supplementary review is distinct from Claude audit.');
studio_check(article_studio_source('  Selected text  ')==='Selected text','Normalised source is shared only within executive source limits.');
$rejected=false;try{article_studio_source(str_repeat('€',8001));}catch(ExecutiveAiException){$rejected=true;}studio_check($rejected,'Multibyte selected text beyond 24 KB rejects rather than truncates.');
$valid=['title'=>'An evidence-led article','standfirst'=>'An original observation','body'=>"Opening.\n\n# Evidence\n\nA supplied claim. [VERIFY]\n\n## Implications\n\nFinish thoughtfully.",'verification'=>'Verify the claim; place a relevant field photo after Evidence.'];
studio_check(article_studio_draft_parse(json_encode($valid,JSON_THROW_ON_ERROR))===$valid,'Complete structured article remains editable.');
foreach(['{}','["invalid"]','{"title":"Incomplete"}','not JSON',json_encode(array_replace($valid,['body'=>['untrusted']])),json_encode(array_replace($valid,['body'=>str_repeat('x',60001)]))]as$bad){$rejected=false;try{article_studio_draft_parse($bad);}catch(InvalidArgumentException){$rejected=true;}studio_check($rejected,'Malformed and oversized model drafts reject.');}
$html='<p>Opening</p><h2>Context</h2><p>Context evidence</p><figure><img src="/assets/uploads/existing.jpg" alt="Existing photograph"></figure><h2>Implications</h2><p>Final analysis</p>';
studio_check(article_photo_sections($html)===['intro'=>'After introduction (before first section)','s1'=>'After section: Context','s2'=>'After section: Implications','end'=>'End of article'],'Saved headings define stable placement choices.');
$photos=[['section'=>'intro','url'=>'/assets/uploads/first.jpg','alt'=>'Opening photograph','caption'=>'An original field photo','width'=>1200,'height'=>800],['section'=>'s1','url'=>'/assets/uploads/second.jpg','alt'=>'Context photograph','caption'=>'A verified example <script>not executable</script>','width'=>1600,'height'=>900],['section'=>'end','url'=>'/assets/uploads/third.jpg','alt'=>'Final photograph','caption'=>'','width'=>900,'height'=>1200]];
$out=article_photo_insert($html,$photos);
studio_check(substr_count($out,'<figure>')===4&&strpos($out,'first.jpg')<strpos($out,'<h2>Context')&&strpos($out,'second.jpg')>strpos($out,'Context evidence')&&strpos($out,'second.jpg')<strpos($out,'<h2>Implications')&&strpos($out,'third.jpg')>strpos($out,'Final analysis'),'Multiple photos distributed into chosen sections while preserving the earlier image.');
studio_check(str_contains($out,'width="1600"')&&str_contains($out,'height="900"')&&str_contains($out,'loading="lazy"')&&str_contains($out,'alt="Context photograph"')&&!str_contains($out,'<script>'),'Image dimensions, lazy loading, meaningful alt text and escaped captions retained.');
foreach([array_replace($photos[0],['section'=>'s99']),array_replace($photos[0],['alt'=>'']),array_replace($photos[0],['url'=>'javascript:alert(1)'])]as$bad){$rejected=false;try{article_photo_insert($html,[$bad]);}catch(InvalidArgumentException){$rejected=true;}studio_check($rejected,'Invalid section, missing photo description and unsafe URLs reject.');}
echo "PASS: editorial profiles, structured article drafts and multiple photo placement.\n";

if(function_exists('imagewebp')&&function_exists('imagecreatefromstring')){
 $temp=tempnam(sys_get_temp_dir(),'wk-photo-fixture-');$image=imagecreatetruecolor(1800,900);imagefill($image,0,0,imagecolorallocate($image,30,90,130));imagepng($image,$temp);imagedestroy($image);
 $prepared=null;try{$prepared=article_photo_prepare($temp,'image/png');$size=getimagesize($prepared['path']);studio_check($prepared['width']===1600&&$prepared['height']===800&&$size['mime']==='image/webp','New inline photo is optimised with preserved aspect ratio and real dimensions.');}
 finally{if($prepared&&is_file($prepared['path']))unlink($prepared['path']);unlink($temp);}
}
