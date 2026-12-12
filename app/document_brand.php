<?php
declare(strict_types=1);
require_once __DIR__.'/document_pdf.php';
/** Local brand system. Do not change or relabel original uploaded documents. */
function wn_document_name():string{return 'Waithaka Ndegwa';}
function wn_document_site():string{return 'www.waithakandegwa.com';}
function wn_document_blue():string{return '073B6A';}
function wn_document_green():string{return '2F6F3E';}
/** Read only the approved local artwork, never a user URL or an external logo. */
function wn_document_logo():string {
 $path=dirname(__DIR__).'/assets/images/brand-lockup.webp';
 if(!is_file($path)||hash_file('sha256',$path)!=='f674df8d4a9f30df3ce663b7f001af8fd1b18984d251ff5924c9ff01bac77c0b'||!function_exists('imagecreatefromwebp'))return '';
 $im=imagecreatefromwebp($path);if(!$im)return '';
 try{if(imagesx($im)!==720||imagesy($im)!==160)return '';imagealphablending($im,false);imagesavealpha($im,true);ob_start();try{$ok=imagepng($im);$bytes=(string)ob_get_contents();}finally{ob_end_clean();}return $ok&&strlen($bytes)<512000?$bytes:'';}finally{imagedestroy($im);}
}
function wn_document_xml(string $s):string{return meeting_office_text($s);}
function wn_document_paragraph(string $line,string $kind='body',bool $delivery=false):string {
 $heading=$kind==='heading';$meta=$kind==='meta';$size=$heading?32:($meta?20:($delivery?28:24));
 return '<w:p><w:pPr>'.($heading?'<w:keepNext/>':'').'<w:spacing w:before="'.($heading?'180':'0').'" w:after="'.($delivery?'200':'110').'" w:line="'.($delivery?'340':'288').'" w:lineRule="auto"/></w:pPr><w:r><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/>'.($heading?'<w:b/>':'').'<w:color w:val="'.($heading?wn_document_blue():($meta?'52636A':'172D32')).'"/><w:sz w:val="'.$size.'"/><w:szCs w:val="'.$size.'"/></w:rPr><w:t xml:space="preserve">'.wn_document_xml($line).'</w:t></w:r></w:p>';
}
function wn_document_docx(array $lines,string $label,string $status,bool $delivery=false):string {
 $ns='http://schemas.openxmlformats.org/wordprocessingml/2006/main';$rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';$decl=meeting_office_decl();$paragraphs='';
 foreach($lines as[$kind,$text])foreach(explode("\n",$text)as$line)$paragraphs.=wn_document_paragraph($line,$kind,$delivery);
 $logo=wn_document_logo();
 $image=$logo!==''?'<w:p><w:pPr><w:spacing w:after="40"/></w:pPr><w:r><w:drawing><wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0"><wp:extent cx="2286000" cy="508000"/><wp:docPr id="1" name="Approved Waithaka Ndegwa logo" descr="Waithaka Ndegwa"/><a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="0" name="brand-lockup.png"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="2286000" cy="508000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>':wn_document_paragraph(wn_document_name(),'heading');
 $header=$decl.'<w:hdr xmlns:w="'.$ns.'" xmlns:r="'.$rel.'">'.$image.'<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="10" w:space="5" w:color="'.wn_document_green().'"/></w:pBdr><w:spacing w:after="100"/></w:pPr><w:r><w:rPr><w:color w:val="'.wn_document_blue().'"/><w:sz w:val="18"/></w:rPr><w:t>'.wn_document_xml($label.' | '.$status).'</w:t></w:r></w:p></w:hdr>';
 $footer=$decl.'<w:ftr xmlns:w="'.$ns.'"><w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="6" w:color="'.wn_document_green().'"/></w:pBdr><w:jc w:val="right"/></w:pPr><w:r><w:rPr><w:sz w:val="18"/><w:color w:val="'.wn_document_blue().'"/></w:rPr><w:t xml:space="preserve">'.wn_document_xml(wn_document_name().' | '.wn_document_site().' | Page ').'</w:t></w:r><w:fldSimple w:instr="PAGE"><w:r><w:t>1</w:t></w:r></w:fldSimple></w:p></w:ftr>';
 $types=meeting_office_types(['word/document.xml'=>'wordprocessingml.document.main','word/header1.xml'=>'wordprocessingml.header','word/footer1.xml'=>'wordprocessingml.footer']);
 if($logo!=='')$types=str_replace('</Types>','<Default Extension="png" ContentType="image/png"/></Types>',$types);
 $parts=['[Content_Types].xml'=>$types,'_rels/.rels'=>meeting_office_relationships([['rId1','officeDocument','word/document.xml']]),'word/_rels/document.xml.rels'=>meeting_office_relationships([['rId1','header','header1.xml'],['rId2','footer','footer1.xml']]),'word/header1.xml'=>$header,'word/footer1.xml'=>$footer,'word/document.xml'=>$decl.'<w:document xmlns:w="'.$ns.'" xmlns:r="'.$rel.'"><w:body>'.$paragraphs.'<w:sectPr><w:headerReference w:type="default" r:id="rId1"/><w:footerReference w:type="default" r:id="rId2"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1700" w:right="1134" w:bottom="1300" w:left="1134" w:header="440" w:footer="480" w:gutter="0"/></w:sectPr></w:body></w:document>'];
 if($logo!==''){$parts['word/_rels/header1.xml.rels']=meeting_office_relationships([['rId1','image','media/brand-lockup.png']]);$parts['word/media/brand-lockup.png']=$logo;}
 return meeting_package($parts);
}
function wn_document_text(array $lines,string $label,string $status):string{return wn_document_name()."\n".wn_document_site()."\n".$label.' | '.$status."\n\n".implode("\n\n",array_column($lines,1))."\n";}
function wn_document_html(array $lines,string $label,string $status,bool $delivery=false):string{
 $esc='meeting_html_escape';$logo=wn_document_logo();
 $brand=$logo!==''?'<img width="252" height="56" alt="Waithaka Ndegwa" src="data:image/png;base64,'.base64_encode($logo).'">':'<strong>'.wn_document_name().'</strong>';
 $html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><meta name="robots" content="noindex,nofollow"><title>'.$esc($label).' · Waithaka Ndegwa</title><style>*{box-sizing:border-box}body{font:'.($delivery?'20':'16').'px/1.6 system-ui,sans-serif;color:#172d32;margin:28px auto;padding:0 22px;max-width:800px}header{border-bottom:3px solid #2f6f3e;padding:0 0 12px;margin:0 0 24px;color:#073b6a}header img{max-width:100%;height:auto}header small{display:block}h1,h2{line-height:1.25;color:#073b6a;break-after:avoid}p{white-space:pre-wrap;overflow-wrap:anywhere;orphans:3;widows:3}small{color:#52636a}footer{border-top:1px solid #2f6f3e;margin-top:28px;padding:10px 0;color:#073b6a;font-size:.8em}@media print{@page{size:A4;margin:18mm}body{font-size:'.($delivery?'14':'11').'pt;margin:0;padding:0;max-width:none}header{break-after:avoid}h2{break-after:avoid}}</style></head><body><header>'.$brand.'<small>'.$esc($label.' | '.$status).'</small></header>';
 $first=true;foreach($lines as[$kind,$text]){$tag=$kind==='heading'?($first?'h1':'h2'):($kind==='meta'?'small':'p');$html.='<'.$tag.'>'.$esc($text).'</'.$tag.'>';$first=false;}
 return $html.'<footer>'.wn_document_name().' · '.wn_document_site().'</footer></body></html>';
}

/** Shared export contract for generated private documents only. No caller can
 * inject headers, filenames, external images or active document relationships. */
function wn_document_output(array $lines,string $label,string $status,string $format,bool $delivery=false):array{
 return match($format){
  'pdf'=>wn_pdf_document($lines,$label,$status,$delivery),
  'docx'=>['bytes'=>wn_document_docx($lines,$label,$status,$delivery),'mime'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','ext'=>'docx','inline'=>false],
  'txt'=>['bytes'=>wn_document_text($lines,$label,$status),'mime'=>'text/plain; charset=UTF-8','ext'=>'txt','inline'=>false],
  'print'=>['bytes'=>wn_document_html($lines,$label,$status,$delivery),'mime'=>'text/html; charset=UTF-8','ext'=>'html','inline'=>true],
  default=>throw new InvalidArgumentException('Choose a supported document format.')};
}
function wn_document_serve(array $out,string $slug):void{
 if(!preg_match('/^[a-z0-9-]{1,80}$/D',$slug))throw new InvalidArgumentException('Invalid generated document name.');
 private_response_headers();
 if($out['inline'])header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
 header('Content-Type: '.$out['mime']);header('Content-Disposition: '.($out['inline']?'inline':'attachment').'; filename="waithaka-ndegwa-'.$slug.'.'.$out['ext'].'"');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($out['bytes']));if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')echo $out['bytes'];
}
