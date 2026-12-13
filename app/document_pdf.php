<?php
declare(strict_types=1);
/** Render only application-generated branded documents; never uploaded HTML,
 * arbitrary CSS, remote assets, SVG or user-selected filesystem paths. */
function wn_pdf_escape(string $s):string{
 if(!mb_check_encoding($s,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$s))throw new InvalidArgumentException('Invalid document text.');
 return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function wn_pdf_text(string $s):string{return nl2br(wn_pdf_escape($s),false);}
function wn_pdf_image(string $png,int $maxBytes,int $maxPixels):string{
 if(strlen($png)>$maxBytes||$png==='')throw new RuntimeException('Approved raster artwork unavailable.');
 $size=@getimagesizefromstring($png);
 if(!$size||$size[2]!==IMAGETYPE_PNG||$size[0]<1||$size[1]<1||$size[0]*$size[1]>$maxPixels)throw new RuntimeException('Approved raster artwork unavailable.');
 return 'data:image/png;base64,'.base64_encode($png);
}
function wn_pdf_logo():string{
 $png=wn_document_logo();if($png==='')throw new RuntimeException('Approved brand artwork unavailable.');
 return '<img class="brand" alt="Waithaka Ndegwa" src="'.wn_pdf_image($png,512000,720*160).'">';
}
function wn_pdf_available():bool{
 return class_exists(\Dompdf\Dompdf::class)&&class_exists(\Dompdf\Options::class);
}
/** Local bounded renderer. The generated HTML below contains escaped text
 * and application-owned PNG data only; no arbitrary input document rendering. */
function wn_pdf_render(string $body,bool $delivery=false):string{
 if(!wn_pdf_available())throw new RuntimeException('Native PDF renderer unavailable.');
 if(strlen($body)>450000)throw new InvalidArgumentException('Document exceeds native PDF rendering capacity.');
 $root=realpath(dirname(__DIR__).'/vendor/dompdf/dompdf');
 if($root===false)throw new RuntimeException('PDF renderer package unavailable.');
 $tmp=sys_get_temp_dir().'/wn-pdf-'.bin2hex(random_bytes(16));
 if(!mkdir($tmp,0700))throw new RuntimeException('Private PDF workspace unavailable.');
 try{
  $opt=new \Dompdf\Options();
  $opt->setChroot([$root,$tmp]);
  $opt->setIsRemoteEnabled(false);$opt->setIsPhpEnabled(false);$opt->setIsJavascriptEnabled(false);
  $opt->setAllowedProtocols(['data://','file://']);$opt->setTempDir($tmp);$opt->setFontCache($tmp);
  $opt->setDefaultFont('DejaVu Sans');$opt->setIsFontSubsettingEnabled(true);
  $opt->setLogOutputFile(null);$opt->setDebugKeepTemp(false);$opt->setDefaultMediaType('print');
  $size=$delivery?'13':'10.5';$line=$delivery?'1.5':'1.45';
  $html='<!doctype html><html lang="en"><head><meta charset="UTF-8"><style>@page{size:A4;margin:18mm 20mm 20mm}body{font-family:"DejaVu Sans",sans-serif;font-size:'.$size.'pt;line-height:'.$line.';color:#172d32;margin:0}p{margin:0 0 8pt;word-wrap:break-word;orphans:2;widows:2}h1,h2{font-size:15pt;line-height:1.25;margin:12pt 0 8pt;color:#073b6a;page-break-after:avoid;word-wrap:break-word}h2{font-size:12pt}.brand{width:185pt;height:auto}.header{border-bottom:2pt solid #2f6f3e;padding-bottom:9pt;margin-bottom:15pt}.header table{width:100%;border-collapse:collapse;table-layout:fixed}.header td{vertical-align:top;padding:0}.contact{font-size:8pt;line-height:1.35;text-align:right;color:#073b6a;word-wrap:break-word}.meta{font-size:9pt;color:#52636a}.date{text-align:right}.reference{color:#073b6a;font-weight:bold}.subject{font-size:11.5pt;margin:12pt 0 10pt}.draft{border:1pt solid #8b3a20;color:#8b3a20;padding:5pt;font-size:9pt;font-weight:bold}.close{page-break-inside:avoid}.signature{max-width:135pt;max-height:43pt;display:block;margin:5pt 0}.signature-space{height:32pt}.extras{font-size:9pt}.label{font-size:9pt;color:#073b6a;margin:5pt 0 0}</style></head><body>'.$body.'</body></html>';
  $pdf=new \Dompdf\Dompdf($opt);
  $pdf->setPaper('A4','portrait');$pdf->loadHtml($html,'UTF-8');$pdf->render();
  $canvas=$pdf->getCanvas();$count=$canvas->get_page_count();
  if($count<1||$count>50)throw new RuntimeException('Native PDF exceeds the permitted page count.');
  $font=$pdf->getFontMetrics()->getFont('DejaVu Sans','normal');
  $canvas->page_text(57,808,'Waithaka Ndegwa | www.waithakandegwa.com', $font,8,[0.03,0.23,0.42]);
  $canvas->page_text(475,808,'{PAGE_NUM} / {PAGE_COUNT}', $font,8,[0.03,0.23,0.42]);
  $bytes=$pdf->output();
  if(!is_string($bytes)||!str_starts_with($bytes,'%PDF-')||strlen($bytes)>8*1024*1024||!str_ends_with(rtrim($bytes),'%%EOF'))throw new RuntimeException('Native PDF output could not be verified.');
  return $bytes;
 }finally{
  // A unique owner-process workspace, no shared output or persisted document.
  foreach(new FilesystemIterator($tmp,FilesystemIterator::SKIP_DOTS)as$file)if($file->isFile()||$file->isLink())@unlink($file->getPathname());
  @rmdir($tmp);
 }
}
function wn_pdf_document(array $lines,string $label,string $status,bool $delivery=false):array{
 $body='<div class="header">'.wn_pdf_logo().'<p class="label">'.wn_pdf_text($label.' | '.$status).'</p></div>';
 $total=0;$first=true;
 if(count($lines)>1000)throw new InvalidArgumentException('Document has too many sections.');
 foreach($lines as$row){
  if(!is_array($row)||count($row)!==2||!in_array($row[0],['heading','meta','body'],true)||!is_string($row[1]))throw new InvalidArgumentException('Invalid generated document section.');
  [$kind,$value]=$row;$total+=strlen($value);
  if($total>80000)throw new InvalidArgumentException('Document exceeds native PDF text capacity.');
  if($kind==='heading'){$tag=$first?'h1':'h2';$body.='<'.$tag.'>'.wn_pdf_text($value).'</'.$tag.'>';}
  elseif($kind==='meta')$body.='<p class="meta">'.wn_pdf_text($value).'</p>';
  else foreach(preg_split('/\n[ \t]*\n+/u',$value)?:[]as$para)$body.='<p>'.wn_pdf_text($para).'</p>';
  $first=false;
 }
 return ['bytes'=>wn_pdf_render($body,$delivery),'mime'=>'application/pdf','ext'=>'pdf','inline'=>false];
}
function wn_pdf_letter(array $l,string $signature,bool $approved):array{
 if($signature!==''&&!$approved)throw new InvalidArgumentException('Signed output requires a reviewed letter.');
 $body='<div class="header"><table><tr><td style="width:44%">'.wn_pdf_logo().'</td><td class="contact" style="width:56%">'.wn_pdf_text(implode("\n",letter_layout_contact($l))).'</td></tr></table></div>';
 if(!$approved)$body.='<p class="draft">DRAFT — REVIEW REQUIRED</p>';
 $body.='<p class="date">'.wn_pdf_text(letter_layout_date($l)).'</p><p class="reference">'.wn_pdf_text($l['reference']).'</p><p>'.wn_pdf_text(letter_layout_recipient($l)).'</p><p>'.wn_pdf_text($l['salutation']).'</p><h2 class="subject">'.wn_pdf_text(letter_layout_subject($l)).'</h2>';
 if(strlen($l['body'])>80000)throw new InvalidArgumentException('Letter exceeds native PDF text capacity.');
 foreach(preg_split('/\n[ \t]*\n+/u',$l['body'])?:[]as$p)$body.='<p>'.wn_pdf_text($p).'</p>';
 $body.='<div class="close"><p>'.wn_pdf_text($l['closing']).'</p>';
 if($signature!=='')$body.='<img class="signature" alt="Selected handwritten signature" src="'.wn_pdf_image($signature,220000,2000000).'">';
 else $body.='<div class="signature-space"></div>';
 $body.='<p><strong>'.wn_pdf_text($l['contact']['sender']).'</strong></p></div>';
 foreach(['cc'=>'Cc: ','enclosures'=>'Enclosures: ']as$k=>$label)if($l[$k]!=='')$body.='<p class="extras">'.wn_pdf_text($label.$l[$k]).'</p>';
 return ['bytes'=>wn_pdf_render($body),'mime'=>'application/pdf','ext'=>'pdf','inline'=>false];
}
