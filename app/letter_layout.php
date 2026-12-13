<?php
declare(strict_types=1);
require_once __DIR__.'/meeting_office_exports.php';
require_once __DIR__.'/document_brand.php';

/** A restrained A4 modified-block letter, with a real logo and an optional
 * raster signature only in explicitly approved exports. No private case notes. */
function letter_layout_date(array $l):string{return (new DateTimeImmutable($l['date']))->format('j F Y');}
function letter_layout_subject(array $l):string{return 'RE: '.preg_replace('/^RE:\s*/iu','',$l['subject']);}
function letter_layout_recipient(array $l):string{return implode("\n",array_values(array_filter([$l['attention']??'',$l['recipient'],$l['recipient_address']],static fn($v)=>$v!=='')));}
function letter_layout_contact(array $l):array{
 $p=$l['contact'];return array_values(array_filter([$p['sender'],$p['address'],$p['phone']!==''?'Tel: '.$p['phone']:'',$p['email']!==''?'Email: '.$p['email']:'',wn_document_site()],static fn($v)=>$v!==''));
}
function letter_layout_text(array $l,bool $approved):string{
 return implode("\n",array_merge(letter_layout_contact($l),['',letter_layout_date($l),$l['reference'],'',letter_layout_recipient($l),'',$l['salutation'],'',letter_layout_subject($l),'',$l['body'],'',$l['closing'],'','',$l['contact']['sender']],$l['cc']!==''?['','Cc: '.$l['cc']]:[],$l['enclosures']!==''?['','Enclosures: '.$l['enclosures']]:[])).($approved?"\n":"\n\nDRAFT — REVIEW REQUIRED\n");
}
function letter_layout_html(array $l,string $signature,bool $approved):string{
 $e=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$logo=wn_document_logo();
 $img=$logo!==''?'<img class="logo" alt="Waithaka Ndegwa" src="data:image/png;base64,'.base64_encode($logo).'">':'<strong>Waithaka Ndegwa</strong>';
 $sig=$signature!==''?'<img class="signature" alt="Selected handwritten signature" src="data:image/png;base64,'.base64_encode($signature).'">':'<div class="signature-space"></div>';
 $html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>Private letter · Waithaka Ndegwa</title><style>*{box-sizing:border-box}body{margin:32px auto;max-width:794px;padding:38px 54px;font:11pt/1.45 Arial,sans-serif;color:#1b2630;background:white}header{display:flex;align-items:flex-start;justify-content:space-between;gap:20px;border-bottom:2px solid #2f6f3e;padding-bottom:16px;margin-bottom:22px;break-inside:avoid}.logo{width:235px;max-width:100%;height:auto}.contact{text-align:right;font-size:9pt;line-height:1.35;color:#073b6a;white-space:pre-wrap;overflow-wrap:anywhere}.date{text-align:right;margin:0 0 10px}.ref{font-weight:bold;color:#073b6a}.address,.body,.closing,.extras{white-space:pre-wrap;overflow-wrap:anywhere}.address{margin:16px 0}.subject{font-size:12pt;font-weight:bold;color:#073b6a;break-after:avoid;margin:14px 0}.body{margin:12px 0 18px;orphans:3;widows:3}.closing{break-inside:avoid}.signature{display:block;max-width:180px;max-height:60px;object-fit:contain;object-position:left;margin:8px 0}.signature-space{height:45px}.extras{font-size:10pt;margin-top:16px}.draft{font-weight:bold;color:#8b3a20;border:1px solid #8b3a20;padding:6px;margin:10px 0}footer{border-top:1px solid #2f6f3e;padding-top:8px;margin-top:24px;color:#073b6a;font-size:8pt}@media(max-width:520px){body{padding:20px}header{flex-direction:column}.contact{text-align:left}}@media print{@page{size:A4;margin:19mm 20mm}body{margin:0;padding:0;max-width:none}header{flex-direction:row}.contact{text-align:right}}</style></head><body><header>'.$img.'<div class="contact">'.$e(implode("\n",letter_layout_contact($l))).'</div></header>';
 if(!$approved)$html.='<p class="draft">DRAFT — REVIEW REQUIRED</p>';
 $html.='<p class="date">'.$e(letter_layout_date($l)).'</p><div class="ref">'.$e($l['reference']).'</div><div class="address">'.$e(letter_layout_recipient($l)).'</div><div>'.$e($l['salutation']).'</div><h1 class="subject">'.$e(letter_layout_subject($l)).'</h1><div class="body">'.$e($l['body']).'</div><div class="closing">'.$e($l['closing']).$sig.$e($l['contact']['sender']).'</div>';
 foreach(['cc'=>'Cc: ','enclosures'=>'Enclosures: ']as$k=>$label)if($l[$k]!=='')$html.='<div class="extras">'.$e($label.$l[$k]).'</div>';
 return $html.'<footer>Waithaka Ndegwa · '.wn_document_site().'</footer></body></html>';
}
function letter_layout_p(string $text,int $size=22,bool $bold=false,string $align='left',int $after=100,string $color='172D32',bool $keep=false):string{
 $runs='';foreach(explode("\n",$text)as$i=>$line){if($i)$runs.='<w:r><w:br/></w:r>';$runs.='<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/>'.($bold?'<w:b/>':'').'<w:color w:val="'.$color.'"/><w:sz w:val="'.$size.'"/><w:szCs w:val="'.$size.'"/></w:rPr><w:t xml:space="preserve">'.meeting_office_text($line).'</w:t></w:r>';}
 return '<w:p><w:pPr>'.($keep?'<w:keepNext/>':'').'<w:spacing w:after="'.$after.'" w:line="276" w:lineRule="auto"/><w:jc w:val="'.$align.'"/></w:pPr>'.$runs.'</w:p>';
}
function letter_layout_drawing(string $bytes,string $rid,int $docId,string $label,int $maxW,int $maxH):string{
 $dims=getimagesizefromstring($bytes);if(!$dims||$dims[2]!==IMAGETYPE_PNG)throw new RuntimeException('Approved artwork unavailable.');
 $factor=min($maxW/$dims[0],$maxH/$dims[1]);$w=max(1,(int)round($dims[0]*$factor));$h=max(1,(int)round($dims[1]*$factor));
 return '<w:p><w:pPr><w:keepNext/><w:spacing w:after="80"/></w:pPr><w:r><w:drawing><wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$w.'" cy="'.$h.'"/><wp:docPr id="'.$docId.'" name="'.$label.'" descr="'.$label.'"/><a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="0" name="'.$label.'"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="'.$rid.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$w.'" cy="'.$h.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
}
function letter_layout_docx(array $l,string $signature,bool $approved):string{
 $ns='http://schemas.openxmlformats.org/wordprocessingml/2006/main';$rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';$decl=meeting_office_decl();
 $logo=wn_document_logo();$media=[];$relationships=[['rId1','footer','footer1.xml']];
 if($logo!==''){$art=letter_layout_drawing($logo,'rId2',1,'Waithaka Ndegwa approved logo',2300000,600000);$relationships[]=['rId2','image','media/brand.png'];$media['word/media/brand.png']=$logo;}
 else $art=letter_layout_p('Waithaka Ndegwa',30,true,'left',80,'073B6A',true);
 $right=letter_layout_p(implode("\n",letter_layout_contact($l)),18,false,'right',80,'073B6A');
 $table='<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblBorders><w:bottom w:val="single" w:sz="12" w:color="2F6F3E"/></w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr><w:tblGrid><w:gridCol w:w="4400"/><w:gridCol w:w="5238"/></w:tblGrid><w:tr><w:trPr><w:cantSplit/></w:trPr><w:tc><w:tcPr><w:tcW w:w="4400" w:type="dxa"/></w:tcPr>'.$art.'</w:tc><w:tc><w:tcPr><w:tcW w:w="5238" w:type="dxa"/></w:tcPr>'.$right.'</w:tc></w:tr></w:tbl>';
 $p=$table.letter_layout_p('',10,false,'left',100);
 if(!$approved)$p.=letter_layout_p('DRAFT — REVIEW REQUIRED',20,true,'left',120,'8B3A20');
 $p.=letter_layout_p(letter_layout_date($l),22,false,'right',100).letter_layout_p($l['reference'],22,true,'left',150,'073B6A',true);
 $p.=letter_layout_p(letter_layout_recipient($l),22,false,'left',180,'172D32',true);
 $p.=letter_layout_p($l['salutation'],22,false,'left',130,'172D32',true).letter_layout_p(letter_layout_subject($l),24,true,'left',150,'073B6A',true);
 foreach(preg_split('/\n[ \t]*\n+/u',$l['body'])?:[]as$para)$p.=letter_layout_p($para,22,false,'left',140);
 $p.=letter_layout_p($l['closing'],22,false,'left',80,'172D32',true);
 if($signature!==''){$p.=letter_layout_drawing($signature,'rId3',2,'Selected handwritten signature',1750000,580000);$relationships[]=['rId3','image','media/signature.png'];$media['word/media/signature.png']=$signature;}
 else $p.=letter_layout_p("\n\n",22,false,'left',80,'172D32',true);
 $p.=letter_layout_p($l['contact']['sender'],22,true);
 foreach(['cc'=>'Cc: ','enclosures'=>'Enclosures: ']as$k=>$label)if($l[$k]!=='')$p.=letter_layout_p($label.$l[$k],20,false,'left',100);
 $footer=$decl.'<w:ftr xmlns:w="'.$ns.'"><w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="6" w:color="2F6F3E"/></w:pBdr><w:jc w:val="right"/></w:pPr><w:r><w:rPr><w:sz w:val="16"/><w:color w:val="073B6A"/></w:rPr><w:t xml:space="preserve">Waithaka Ndegwa · www.waithakandegwa.com · </w:t></w:r><w:fldSimple w:instr="PAGE"><w:r><w:t>1</w:t></w:r></w:fldSimple></w:p></w:ftr>';
 $types=meeting_office_types(['word/document.xml'=>'wordprocessingml.document.main','word/footer1.xml'=>'wordprocessingml.footer']);
 if($media)$types=str_replace('</Types>','<Default Extension="png" ContentType="image/png"/></Types>',$types);
 $parts=['[Content_Types].xml'=>$types,'_rels/.rels'=>meeting_office_relationships([['rId1','officeDocument','word/document.xml']]),'word/_rels/document.xml.rels'=>meeting_office_relationships($relationships),'word/footer1.xml'=>$footer,
 'word/document.xml'=>$decl.'<w:document xmlns:w="'.$ns.'" xmlns:r="'.$rel.'"><w:body>'.$p.'<w:sectPr><w:footerReference w:type="default" r:id="rId1"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1077" w:right="1134" w:bottom="1134" w:left="1134" w:header="400" w:footer="450" w:gutter="0"/></w:sectPr></w:body></w:document>']+$media;
 return meeting_package($parts);
}
function letter_layout_output(array $l,string $format,string $signature,bool $approved):array{
 if($signature!==''&&(!$approved||$format==='txt'))throw new InvalidArgumentException('Signed output requires an approved letter and a supported format.');
 return match($format){
  'pdf'=>wn_pdf_letter($l,$signature,$approved),
  'docx'=>['bytes'=>letter_layout_docx($l,$signature,$approved),'mime'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','ext'=>'docx','inline'=>false],
  'print'=>['bytes'=>letter_layout_html($l,$signature,$approved),'mime'=>'text/html; charset=UTF-8','ext'=>'html','inline'=>true],
  'txt'=>['bytes'=>letter_layout_text($l,$approved),'mime'=>'text/plain; charset=UTF-8','ext'=>'txt','inline'=>false],
  default=>throw new InvalidArgumentException('Choose a letter output.')};
}

/** Human-readable names; references retain their original allocation month.
 * Sanitize all user text before using it in a response header. */
function letter_layout_filename(array $l,string $ext,bool $signed,bool $approved):string{
 if(!in_array($ext,['docx','html','txt','pdf'],true)||!preg_match('~^IWN/[0-9]{2,5}/(?:0[1-9]|1[0-2])/[0-9]{2}$~D',$l['reference']))throw new InvalidArgumentException('Invalid letter reference or format.');
 $subject=trim((string)preg_replace('/[^A-Za-z0-9 -]+/',' ',preg_replace('/^RE:\s*/iu','',$l['subject'])));$subject=trim((string)preg_replace('/\s+/',' ',$subject));
 $subject=trim(substr($subject,0,96),' -');if($subject==='')$subject='Personal letter';
 $recipient=trim((string)preg_replace('/\s+/',' ',preg_replace('/[^A-Za-z0-9 -]+/',' ',$l['recipient'])));$recipient=trim(substr($recipient,0,64),' -');if($recipient==='')$recipient='Recipient';
 return $l['ref_month'].' - '.str_replace('/','-',$l['reference']).' - '.$recipient.' - '.$subject.' - R'.$l['revision'].' - '.($approved?'Reviewed':'Draft').' - '.($signed?'Signed':'Unsigned').'.'.$ext;
}
function letter_layout_serve(array $out,array $l,bool $signed,bool $approved):void{
 $name=letter_layout_filename($l,$out['ext'],$signed,$approved);private_response_headers();
 if($out['inline'])header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
 header('Content-Type: '.$out['mime']);header('Content-Disposition: '.($out['inline']?'inline':'attachment').'; filename="'.$name.'"');
 header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($out['bytes']));if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $out['bytes'];
}
