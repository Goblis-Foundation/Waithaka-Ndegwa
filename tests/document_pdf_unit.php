<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/letter_layout.php';
function pdf_check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function pdf_valid(array $out):bool{return $out['mime']==='application/pdf'&&$out['ext']==='pdf'&&!$out['inline']&&str_starts_with($out['bytes'],'%PDF-')&&str_ends_with(rtrim($out['bytes']),'%%EOF');}
pdf_check(wn_pdf_available(),'Locked native renderer installed');
$letter=['date'=>'2026-12-12','ref_month'=>'2026-12','reference'=>'IWN/01/12/26','revision'=>1,'subject'=>'Fixture formal request','recipient'=>'Synthetic Organisation','attention'=>'Managing Director','recipient_address'=>"Fixture recipient address\nNairobi",'salutation'=>'Dear Sir/Madam,','body'=>"Please consider this fixture request.\n\nThank you for your review. <fixture> & café.",'closing'=>'Yours faithfully,','cc'=>'Fixture colleague','enclosures'=>'Fixture attachment','contact'=>['sender'=>'Fixture Sender','address'=>"Fixture postal address\nNairobi",'phone'=>'','email'=>'fixture@example.invalid'],'ideas'=>'PRIVATE FIXTURE IDEA MUST NOT APPEAR'];
$im=imagecreatetruecolor(120,40);imagefill($im,0,0,imagecolorallocate($im,255,255,255));imageline($im,5,28,115,12,imagecolorallocate($im,0,0,130));ob_start();imagepng($im);$signature=(string)ob_get_clean();imagedestroy($im);
$unsigned=letter_layout_output($letter,'pdf','',true);$signed=letter_layout_output($letter,'pdf',$signature,true);$draft=letter_layout_output($letter,'pdf','',false);
foreach([$unsigned,$signed,$draft]as$o)pdf_check(pdf_valid($o),'Native letter PDF envelope valid');
pdf_check($unsigned['bytes']!==$signed['bytes'],'Separate signature choices render distinct documents');
pdf_check(str_contains(letter_layout_filename($letter,'pdf',true,true),'IWN-01-12-26 - Synthetic Organisation - Fixture formal request - R1 - Reviewed - Signed.pdf'),'Readable signed PDF filename');
try{letter_layout_output($letter,'pdf',$signature,false);throw new RuntimeException('Unreviewed signed export accepted');}catch(InvalidArgumentException){}
try{wn_pdf_image('<svg/>',220000,100000);throw new RuntimeException('Non-raster image accepted');}catch(RuntimeException $e){pdf_check($e->getMessage()==='Approved raster artwork unavailable.','Non-raster image rejected');}
$body=[];for($i=1;$i<=85;$i++)$body[]=['body','Synthetic section '.$i.' — reviewed report text. This is a local fixture.'];
$report=wn_document_output(array_merge([['heading','Fixture multi-page report'],['meta','Reviewed local evidence']],$body),'Private report','Owner-reviewed report','pdf');
pdf_check(pdf_valid($report),'Native multi-page report PDF envelope valid');
try{wn_document_output([['body',str_repeat('a',80001)]],'Fixture','Draft','pdf');throw new RuntimeException('Oversized document accepted');}catch(InvalidArgumentException){}
$out=getenv('WN_PDF_FIXTURE_DIR');
if(is_string($out)&&$out!==''){
 if(!is_dir($out)||!is_writable($out))throw new RuntimeException('Fixture directory unavailable.');
 foreach(['unsigned'=>$unsigned,'signed'=>$signed,'draft'=>$draft,'report'=>$report]as$name=>$pdf)if(file_put_contents($out.'/'.$name.'.pdf',$pdf['bytes'],LOCK_EX)!==strlen($pdf['bytes']))throw new RuntimeException('Fixture output could not be retained.');
}
echo "Native PDF fixtures: signed/unsigned, approved/draft, bounds and multi-page output passed.\n";
