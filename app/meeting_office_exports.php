<?php
declare(strict_types=1);

/** Bounded editable OOXML exports. Reviewed content is literal text, never a
 * formula, hyperlink, external relationship, macro or embedded executable.
 * The authenticated meeting output route independently enforces review. */
function meeting_office_decl():string {return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';}
function meeting_office_relationships(array $rows):string {
 $xml=meeting_office_decl().'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
 foreach($rows as[$id,$type,$target])$xml.='<Relationship Id="'.meeting_xml($id).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/'.meeting_xml($type).'" Target="'.meeting_xml($target).'"/>';
 return $xml.'</Relationships>';
}
function meeting_office_types(array $parts):string {
 $xml=meeting_office_decl().'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>';
 foreach($parts as$part=>$type)$xml.='<Override PartName="/'.meeting_xml($part).'" ContentType="application/vnd.openxmlformats-officedocument.'.meeting_xml($type).'+xml"/>';
 return $xml.'</Types>';
}
function meeting_office_text(string $text,bool $spreadsheet=false):string {
 if(!mb_check_encoding($text,'UTF-8')||preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',$text))throw new InvalidArgumentException('The reviewed text contains unsupported Office characters. Edit the text and review again.');
 // Escape the literal OOXML escape pattern itself before XML escaping.
 if($spreadsheet)$text=preg_replace('/_x([0-9a-fA-F]{4})_/','_x005F_x$1_',$text);
 return meeting_xml($text);
}
function meeting_xlsx_styles():string {
 return meeting_office_decl().'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
 .'<fonts count="2"><font><sz val="11"/><color rgb="FF073B6A"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font></fonts>'
 .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF073B6A"/><bgColor indexed="64"/></patternFill></fill></fills>'
 .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
 .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
 .'<cellXfs count="2"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf></cellXfs>'
 .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
}
function meeting_xlsx_sheet(array $rows,array $widths,bool $filter=false):string {
 $cols=count($widths);if($cols<1||$cols>26||count($rows)>1000)throw new InvalidArgumentException('The reviewed worksheet is too large.');
 $last=chr(64+$cols).count($rows);$xml=meeting_office_decl().'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:'.$last.'"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="20"/><cols>';
 foreach($widths as$i=>$w)$xml.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.$w.'" customWidth="1"/>';
 $xml.='</cols><sheetData>';
 foreach($rows as$i=>$row){
  if(count($row)!==$cols)throw new InvalidArgumentException('Worksheet columns are inconsistent.');
  $number=$i+1;$lines=1;
  foreach($row as$j=>$value){$text=(string)$value;if(mb_strlen($text)>32767)throw new InvalidArgumentException('A reviewed worksheet cell exceeds Excel text limits.');$n=0;foreach(explode("\n",$text)as$l)$n+=max(1,(int)ceil(mb_strlen($l)/max(1,$widths[$j]-4)));$lines=max($lines,$n);}
  // Excel row height is bounded. Long meeting sections are split into rows by the caller.
  $height=$i===0?28:min(409, max(24,15*$lines+8));
  $xml.='<row r="'.$number.'" ht="'.$height.'" customHeight="1">';
  foreach($row as$j=>$value){$address=chr(65+$j).$number;$xml.='<c r="'.$address.'" s="'.($i===0?1:0).'" t="inlineStr"><is><t xml:space="preserve">'.meeting_office_text((string)$value,true).'</t></is></c>';}
  $xml.='</row>';
 }
 $xml.='</sheetData>';if($filter&&count($rows)>1)$xml.='<autoFilter ref="A1:'.$last.'"/>';
 return $xml.'<headerFooter><oddHeader>&amp;LWaithaka Ndegwa&amp;RReviewed meeting records</oddHeader><oddFooter>&amp;Lwww.waithakandegwa.com&amp;RPage &amp;P</oddFooter></headerFooter></worksheet>';
}
function meeting_xlsx(array $note,array $r):string {
 $actions=[['No.','Action','Classification','Owner','Due date (ISO)','Reviewed source excerpt']];
 foreach($r['actions']as$i=>$a)$actions[]=[(string)($i+1),$a['title'],ucfirst($a['classification']),$a['owner'],$a['due'],$a['evidence']];
 $overview=[['Field','Reviewed meeting information'],['Brand','Waithaka Ndegwa | www.waithakandegwa.com'],['Title',$note['title']],['Date',$note['date']],['Organisation',portfolio_label($note)],['Reviewed revision',(string)$r['revision']]];
 // Split long passages into bounded, individually readable rows rather than
 // truncating an exported section. Preserve newlines and original order.
 foreach(['summary'=>'Executive summary','discussion'=>'Discussion','decisions'=>'Decisions','questions'=>'Open questions']as$key=>$label){
  $value=$r[$key]!==''?$r[$key]:'Not recorded.';$first=true;
  while($value!==''){$part=mb_substr($value,0,1200);$lines=explode("\n",$part);if(count($lines)>16)$part=implode("\n",array_slice($lines,0,16))."\n";$value=mb_substr($value,mb_strlen($part));$overview[]=[$first?$label:$label.' (continued)',$part];$first=false;}
 }
 $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
 $parts=[
  '[Content_Types].xml'=>meeting_office_types(['xl/workbook.xml'=>'spreadsheetml.sheet.main','xl/styles.xml'=>'spreadsheetml.styles','xl/worksheets/sheet1.xml'=>'spreadsheetml.worksheet','xl/worksheets/sheet2.xml'=>'spreadsheetml.worksheet']),
  '_rels/.rels'=>meeting_office_relationships([['rId1','officeDocument','xl/workbook.xml']]),
  'xl/workbook.xml'=>meeting_office_decl().'<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><bookViews><workbookView activeTab="0"/></bookViews><sheets><sheet name="Actions" sheetId="1" r:id="rId1"/><sheet name="Meeting" sheetId="2" r:id="rId2"/></sheets></workbook>',
  'xl/_rels/workbook.xml.rels'=>meeting_office_relationships([['rId1','worksheet','worksheets/sheet1.xml'],['rId2','worksheet','worksheets/sheet2.xml'],['rId3','styles','styles.xml']]),
  'xl/styles.xml'=>meeting_xlsx_styles(),
  'xl/worksheets/sheet1.xml'=>meeting_xlsx_sheet($actions,[7,46,19,27,18,68],true),
  'xl/worksheets/sheet2.xml'=>meeting_xlsx_sheet($overview,[29,105])
 ];
 return meeting_package($parts);
}

function meeting_pptx_ns():string {
 return ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
}
function meeting_pptx_tree_start():string {
 return '<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>';
}
function meeting_pptx_text(int $id,string $name,int $x,int $y,int $w,int $h,array $lines,int $font,string $color,bool $bold=false,bool $bullets=false):string {
 $xml='<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.meeting_xml($name).'"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr><a:xfrm><a:off x="'.$x.'" y="'.$y.'"/><a:ext cx="'.$w.'" cy="'.$h.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/><a:ln><a:noFill/></a:ln></p:spPr><p:txBody><a:bodyPr wrap="square" lIns="0" rIns="0" tIns="0" bIns="0" anchor="t"><a:normAutofit/></a:bodyPr><a:lstStyle/>';
 foreach($lines as$line){
  // Explicit drawing line breaks retain multi-line reviewed text inside each bullet.
  $pPr=$bullets?'<a:pPr marL="340000" indent="-280000"><a:spcAft><a:spcPts val="1000"/></a:spcAft><a:buChar char="&#8226;"/></a:pPr>':'<a:pPr><a:buNone/></a:pPr>';
  $rPr='<a:rPr lang="en-US" sz="'.$font.'"'.($bold?' b="1"':'').'><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill><a:latin typeface="Calibri"/></a:rPr>';
  $xml.='<a:p>'.$pPr;$first=true;foreach(explode("\n",(string)$line)as$segment){if(!$first)$xml.='<a:br/>';$first=false;$xml.='<a:r>'.$rPr.'<a:t>'.meeting_office_text($segment).'</a:t></a:r>';}$xml.='<a:endParaRPr lang="en-US" sz="'.$font.'"/></a:p>';
 }
 return $xml.'</p:txBody></p:sp>';
}
function meeting_pptx_theme():string {
 $colors=['dk1'=>'073B6A','lt1'=>'FFFFFF','dk2'=>'243E43','lt2'=>'F4F6F4','accent1'=>'2F6F3E','accent2'=>'657E75','accent3'=>'B07B36','accent4'=>'4A6C8C','accent5'=>'83748F','accent6'=>'8B5745','hlink'=>'174E57','folHlink'=>'526962'];
 $scheme='<a:clrScheme name="Waithaka executive">';foreach($colors as$key=>$color)$scheme.='<a:'.$key.'><a:srgbClr val="'.$color.'"/></a:'.$key.'>';$scheme.='</a:clrScheme>';
 $font='<a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/>';
 $solid='<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
 $line='<a:ln w="9525" cap="flat" cmpd="sng" algn="ctr">'.$solid.'<a:prstDash val="solid"/><a:miter lim="800000"/></a:ln>';
 return meeting_office_decl().'<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Executive"><a:themeElements>'.$scheme.'<a:fontScheme name="Executive"><a:majorFont>'.$font.'</a:majorFont><a:minorFont>'.$font.'</a:minorFont></a:fontScheme><a:fmtScheme name="Executive"><a:fillStyleLst>'.str_repeat($solid,3).'</a:fillStyleLst><a:lnStyleLst>'.str_repeat($line,3).'</a:lnStyleLst><a:effectStyleLst>'.str_repeat('<a:effectStyle><a:effectLst/></a:effectStyle>',3).'</a:effectStyleLst><a:bgFillStyleLst>'.str_repeat($solid,3).'</a:bgFillStyleLst></a:fmtScheme></a:themeElements><a:objectDefaults/><a:extraClrSchemeLst/></a:theme>';
}
function meeting_pptx(array $note,array $r):string {
 if(!$r['slides']||count($r['slides'])>10)throw new InvalidArgumentException('Prepare and review one to ten presentation slides first.');
 $ns=meeting_pptx_ns();$decl=meeting_office_decl();$override='<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr>';
 $map='<p:clrMap accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" bg1="lt1" bg2="lt2" folHlink="folHlink" hlink="hlink" tx1="dk1" tx2="dk2"/>';
 $master='ppt/slideMasters/slideMaster1.xml';$layout='ppt/slideLayouts/slideLayout1.xml';
 $types=['ppt/presentation.xml'=>'presentationml.presentation.main',$master=>'presentationml.slideMaster',$layout=>'presentationml.slideLayout','ppt/theme/theme1.xml'=>'theme'];
 $parts=[
  '_rels/.rels'=>meeting_office_relationships([['rId1','officeDocument','ppt/presentation.xml']]),
  $master=>$decl.'<p:sldMaster'.$ns.'><p:cSld>'.meeting_pptx_tree_start().'</p:spTree></p:cSld>'.$map.'<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst><p:txStyles><p:titleStyle/><p:bodyStyle/><p:otherStyle/></p:txStyles></p:sldMaster>',
  'ppt/slideMasters/_rels/slideMaster1.xml.rels'=>meeting_office_relationships([['rId1','slideLayout','../slideLayouts/slideLayout1.xml'],['rId2','theme','../theme/theme1.xml']]),
  $layout=>$decl.'<p:sldLayout'.$ns.' type="blank" preserve="1"><p:cSld name="Blank">'.meeting_pptx_tree_start().'</p:spTree></p:cSld>'.$override.'</p:sldLayout>',
  'ppt/slideLayouts/_rels/slideLayout1.xml.rels'=>meeting_office_relationships([['rId1','slideMaster','../slideMasters/slideMaster1.xml']]),
  'ppt/theme/theme1.xml'=>meeting_pptx_theme()
 ];
 $slides='';$rels=[['rId1','slideMaster','slideMasters/slideMaster1.xml']];$total=count($r['slides']);
 foreach($r['slides']as$i=>$s){
  $n=$i+1;$part='ppt/slides/slide'.$n.'.xml';$types[$part]='presentationml.slide';$rid='rId'.($n+1);
  $slides.='<p:sldId id="'.(255+$n).'" r:id="'.$rid.'"/>';$rels[]=[$rid,'slide','slides/slide'.$n.'.xml'];
  $titleFont=mb_strlen($s['title'])>95?2900:3900;$length=array_sum(array_map('mb_strlen',$s['points']));$bodyFont=$length>800?1800:($length>450?2200:2700);
  $tree=meeting_pptx_tree_start()
   .meeting_pptx_text(2,'Context',650000,380000,10800000,420000,['WAITHAKA NDEGWA  /  '.portfolio_label($note)],1200,'526962',true)
   .meeting_pptx_text(3,'Title',650000,910000,10800000,1450000,[$s['title']],$titleFont,'073B6A',true)
   .meeting_pptx_text(4,'Points',700000,2470000,10750000,3770000,$s['points'],$bodyFont,'243E43',false,true)
   .meeting_pptx_text(5,'Footer',650000,6380000,10800000,340000,[$note['date'].'  |  Reviewed revision '.$r['revision'].'  |  '.$n.' / '.$total],1100,'526962');
  $parts[$part]=$decl.'<p:sld'.$ns.'><p:cSld><p:bg><p:bgPr><a:solidFill><a:srgbClr val="F4F6F4"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>'.$tree.'</p:spTree></p:cSld>'.$override.'</p:sld>';
  $parts['ppt/slides/_rels/slide'.$n.'.xml.rels']=meeting_office_relationships([['rId1','slideLayout','../slideLayouts/slideLayout1.xml']]);
 }
 $parts['ppt/presentation.xml']=$decl.'<p:presentation'.$ns.'><p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst><p:sldIdLst>'.$slides.'</p:sldIdLst><p:sldSz cx="12192000" cy="6858000" type="screen16x9"/><p:notesSz cx="6858000" cy="9144000"/></p:presentation>';
 $parts['ppt/_rels/presentation.xml.rels']=meeting_office_relationships($rels);$parts['[Content_Types].xml']=meeting_office_types($types);
 return meeting_package($parts);
}
