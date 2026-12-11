<?php
declare(strict_types=1);

/** Native, bounded OOXML extraction. Never extract a package to disk, evaluate
 * formulas, follow external relationships, render active content or open links.
 * Return a complete text-cell/paragraph view within the stated limits or refuse
 * the entire document. Images, charts, notes and embedded objects are not read. */
final class PlannerOfficePackage {
 private ZipArchive $zip;
 private int $read=0;
 private array $seen=[];
 private const LIMIT=8388608;
 public function __construct(string $path) {
  $this->zip=new ZipArchive();
  if($this->zip->open($path,ZipArchive::RDONLY)!==true)throw new InvalidArgumentException('Unable to open this Office document.');
  if($this->zip->numFiles>3000){$this->zip->close();throw new InvalidArgumentException('Office package contains too many parts.');}
  for($i=0;$i<$this->zip->numFiles;$i++){
   $name=$this->zip->getNameIndex($i);if(!is_string($name)||isset($this->seen[$name])){$this->zip->close();throw new InvalidArgumentException('Invalid or duplicate Office package part.');}
   $this->seen[$name]=true;
   if(preg_match('~(?:^|/)(?:vbaProject\.bin|activeX|embeddings)(?:/|$)~i',$name)){$this->zip->close();throw new InvalidArgumentException('Use an Office document without macros, ActiveX or embedded objects.');}
  }
 }
 public function close():void {$this->zip->close();}
 public function has(string $part):bool {return isset($this->seen[$part]);}
 public function xml(string $part):DOMDocument {
  $stat=$this->zip->statName($part,ZipArchive::FL_UNCHANGED);
  if(!$stat||$stat['size']<1||$stat['size']>2097152||$this->read+$stat['size']>self::LIMIT)throw new InvalidArgumentException('Office XML is missing or exceeds the safe extraction limit. Split the document.');
  $xml=$this->zip->getFromName($part,$stat['size']+1,ZipArchive::FL_UNCHANGED);
  if(!is_string($xml)||strlen($xml)!==$stat['size']||str_contains($xml,"\0")||!mb_check_encoding($xml,'UTF-8')||preg_match('/<!DOCTYPE|<!ENTITY/i',$xml))throw new InvalidArgumentException('Unsupported Office XML.');
  $this->read+=strlen($xml);
  $d=new DOMDocument();
  if(!@$d->loadXML($xml,LIBXML_NONET|LIBXML_COMPACT)||$d->doctype!==null)throw new InvalidArgumentException('Unable to read Office XML.');
  return $d;
 }
 /** Resolve only a relationship of the expected type to a canonical package path. */
 public function relation(string $rels,string $id,string $prefix,string $kind,string $pattern):string {
  $d=$this->xml($rels);$matches=[];
  foreach($d->getElementsByTagNameNS('http://schemas.openxmlformats.org/package/2006/relationships','Relationship')as$r)if($r->getAttribute('Id')===$id)$matches[]=$r;
  if(count($matches)!==1)throw new InvalidArgumentException('Office relationship is missing or ambiguous.');
  $r=$matches[0];$target=$r->getAttribute('Target');
  if(!in_array($r->getAttribute('TargetMode'),['','Internal'],true)||$r->getAttribute('Type')!=='http://schemas.openxmlformats.org/officeDocument/2006/relationships/'.$kind)throw new InvalidArgumentException('Unsupported external or mismatched Office relationship.');
  $part=str_starts_with($target,'/')?substr($target,1):$prefix.$target;
  if(!preg_match($pattern,$part)||!$this->has($part))throw new InvalidArgumentException('Unsupported Office part path.');
  return $part;
 }
}
function planner_office_xpath(DOMDocument $d,string $prefix,string $namespace):DOMXPath {$x=new DOMXPath($d);$x->registerNamespace($prefix,$namespace);return $x;}
function planner_office_nodes(DOMXPath $x,string $query,?DOMNode $node=null):DOMNodeList {
 $rows=$x->query($query,$node);if($rows===false)throw new LogicException('Invalid Office extraction query.');return $rows;
}
function planner_office_rich(DOMXPath $x,DOMNode $node,string $prefix):string {
 $text='';foreach(planner_office_nodes($x,'./'.$prefix.':t|./'.$prefix.':r/'.$prefix.':t',$node)as$t)$text.=$t->textContent;
 return $text;
}
function planner_office_source(array &$out,string $ref,string $text):void {
 if(isset($out['sources'][$ref])||count($out['sources'])>=2000||strlen($text)>24000)throw new InvalidArgumentException('Office source is too large or has duplicate references. Split the document.');
 $line=$ref.' | '.$text."\n";if(strlen($out['text'])+strlen($line)>200000)throw new InvalidArgumentException('Office text exceeds 200 KB. Split the document rather than importing an incomplete source.');
 $out['sources'][$ref]=$text;$out['text'].=$line;
}
function planner_office_xlsx(PlannerOfficePackage $pkg,array &$out):void {
 $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$relNs='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
 $book=$pkg->xml('xl/workbook.xml');$x=planner_office_xpath($book,'s',$ns);
 $sheets=planner_office_nodes($x,'/s:workbook/s:sheets/s:sheet');
 if($sheets->length<1||$sheets->length>30)throw new InvalidArgumentException('Use a workbook with 1–30 worksheets.');
 $property=planner_office_nodes($x,'/s:workbook/s:workbookPr')->item(0);
 $dateSystem=$property instanceof DOMElement&&in_array($property->getAttribute('date1904'),['1','true'],true)?'1904':'1900';
 $out['text']="Workbook date system: ".$dateSystem.". Numeric cells remain numeric; formulas are never calculated. Hidden sheets/rows are included.\n";
 $shared=[];
 if($pkg->has('xl/sharedStrings.xml')){
  $doc=$pkg->xml('xl/sharedStrings.xml');$sx=planner_office_xpath($doc,'s',$ns);
  foreach(planner_office_nodes($sx,'/s:sst/s:si')as$si){if(count($shared)>=10000)throw new InvalidArgumentException('Too many shared strings. Split the workbook.');$shared[]=planner_office_rich($sx,$si,'s');}
 }
 $formats=[];
 if($pkg->has('xl/styles.xml')){
  $doc=$pkg->xml('xl/styles.xml');$sx=planner_office_xpath($doc,'s',$ns);$custom=[];
  foreach(planner_office_nodes($sx,'/s:styleSheet/s:numFmts/s:numFmt')as$f)$custom[$f->getAttribute('numFmtId')]=$f->getAttribute('formatCode');
  foreach(planner_office_nodes($sx,'/s:styleSheet/s:cellXfs/s:xf')as$f){if(count($formats)>=10000)throw new InvalidArgumentException('Too many cell styles.');$id=$f->getAttribute('numFmtId');$formats[]=['numFmtId'=>$id,'formatCode'=>$custom[$id]??null];}
 }
 $cells=0;$n=0;$parts=[];
 foreach($sheets as$sheet){
  $n++;$name=$sheet->getAttribute('name');$part=$pkg->relation('xl/_rels/workbook.xml.rels',$sheet->getAttributeNS($relNs,'id'),'xl/','worksheet','~^xl/worksheets/sheet[1-9][0-9]*\.xml$~D');
  if(isset($parts[$part]))throw new InvalidArgumentException('Duplicate worksheet relationship.');$parts[$part]=true;
  $d=$pkg->xml($part);$sx=planner_office_xpath($d,'s',$ns);$rows=[];$prior=0;
  foreach(planner_office_nodes($sx,'/s:worksheet/s:sheetData/s:row')as$row){
   $number=$row->getAttribute('r');if(!preg_match('/^[1-9][0-9]{0,6}$/D',$number)||(int)$number>1048576||(int)$number<=$prior)throw new InvalidArgumentException('Invalid worksheet row order.');$prior=(int)$number;
   $values=[];$metadata=[];
   foreach(planner_office_nodes($sx,'./s:c',$row)as$c){
    if(++$cells>10000)throw new InvalidArgumentException('Use at most 10,000 worksheet cells per import.');
    $coord=$c->getAttribute('r');if(!preg_match('/^([A-Z]{1,3})([1-9][0-9]{0,6})$/D',$coord,$m)||$m[2]!==$number||isset($metadata[$m[1]]))throw new InvalidArgumentException('Invalid or duplicate cell coordinate.');
    $col=$m[1];$type=$c->getAttribute('t');$style=$c->getAttribute('s');$v=planner_office_nodes($sx,'./s:v',$c)->item(0);$value=$v?->textContent??'';
    $formula=planner_office_nodes($sx,'./s:f',$c)->item(0);
    if($type==='s'){if(!preg_match('/^(?:0|[1-9][0-9]{0,4})$/D',$value)||!array_key_exists((int)$value,$shared))throw new InvalidArgumentException('Unresolved shared string.');$value=$shared[(int)$value];}
    elseif($type==='inlineStr'){$inline=planner_office_nodes($sx,'./s:is',$c)->item(0);$value=$inline?planner_office_rich($sx,$inline,'s'):'';}
    elseif(!in_array($type,['','n','str','b','e','d'],true))throw new InvalidArgumentException('Unsupported worksheet cell type.');
    $metadata[$col]=['value'=>$value,'type'=>$type?:'n'];
    if($style!==''){if(!ctype_digit($style)||!isset($formats[(int)$style]))throw new InvalidArgumentException('Unresolved worksheet number format.');$metadata[$col]['numberFormat']=$formats[(int)$style];}
    if($formula!==null){$metadata[$col]['formula']=$formula->textContent;$metadata[$col]['cachedOnly']=true;}
    $values[$col]=$value;
   }
   if(!$metadata)continue;
   $ref='W'.$n.':R'.$number;
   $record=['sheet'=>$name,'cells'=>$metadata];planner_office_source($out,$ref,json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
   $rows[]=['ref'=>$ref,'values'=>$values,'metadata'=>$metadata];
  }
  $out['sheets'][]=['name'=>$name,'rows'=>$rows];
 }
 $out['warnings'][]='Workbook formulas, numeric dates and errors must be checked against the original. Cached results are not recalculated. Charts and embedded images are not interpreted.';
}
function planner_office_pptx(PlannerOfficePackage $pkg,array &$out):void {
 $ns='http://schemas.openxmlformats.org/presentationml/2006/main';$drawing='http://schemas.openxmlformats.org/drawingml/2006/main';$relNs='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
 $doc=$pkg->xml('ppt/presentation.xml');$x=planner_office_xpath($doc,'p',$ns);$slides=planner_office_nodes($x,'/p:presentation/p:sldIdLst/p:sldId');
 if($slides->length<1||$slides->length>80)throw new InvalidArgumentException('Use a presentation with 1–80 slides.');
 $n=0;$parts=[];
 foreach($slides as$s){
  $n++;$part=$pkg->relation('ppt/_rels/presentation.xml.rels',$s->getAttributeNS($relNs,'id'),'ppt/','slide','~^ppt/slides/slide[1-9][0-9]*\.xml$~D');if(isset($parts[$part]))throw new InvalidArgumentException('Duplicate slide relationship.');$parts[$part]=true;
  $d=$pkg->xml($part);$sx=planner_office_xpath($d,'a',$drawing);$i=0;
  // XML document order retains table cells and text paragraphs, including empty paragraph locations.
  foreach(planner_office_nodes($sx,'//a:p')as$p){
   $i++;$text='';foreach(planner_office_nodes($sx,'./a:r/a:t|./a:fld/a:t|./a:br',$p)as$t)$text.=$t->localName==='br'?"\n":$t->textContent;
   if(trim($text)!=='')planner_office_source($out,'S'.$n.':P'.$i,json_encode($text,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
  }
  if($i===0)$out['warnings'][]='Slide '.$n.' has no extractable text paragraphs.';
 }
 $out['warnings'][]='Slide paragraphs and table-cell text are extracted in presentation order, not visual reading order. Images, charts, speaker notes and embedded content are not interpreted.';
}
function planner_office_extract(string $path,string $ext):array {
 if(!in_array($ext,['xlsx','pptx'],true))throw new InvalidArgumentException('Choose XLSX or PPTX.');
 $pkg=new PlannerOfficePackage($path);$out=['text'=>'','sources'=>[],'sheets'=>[],'warnings'=>[]];
 try{if($ext==='xlsx')planner_office_xlsx($pkg,$out);else planner_office_pptx($pkg,$out);}
 finally{$pkg->close();}
 if(!$out['sources'])throw new InvalidArgumentException('No readable Office text or cells were found.');
 return $out;
}
/** Local import is deliberately restricted to explicitly named, literal,
 * dated columns. A formula or ambiguous numeric date must not become an action. */
function planner_office_local_rows(array $doc,string $zone):array {
 $rows=[];$warnings=$doc['warnings'];$allowed=['title','start','end','kind','location','project','notes','timezone','priority','reminder','reminder_sequence'];
 foreach($doc['sheets']as$sheet){
  $header=null;
  foreach($sheet['rows']as$row){
   $values=$row['values'];$nonempty=array_filter($values,static fn($v)=>trim($v)!=='');if(!$nonempty)continue;
   if($header===null){
    $header=array_map(static fn($v)=>strtolower(trim($v)),$nonempty);
    if(count(array_unique($header))!==count($header)||array_diff($header,$allowed)||array_diff(['title','start','end'],$header))throw new InvalidArgumentException('For a local workbook import, each nonempty sheet must begin with unique title, start, end and supported optional column names. Alternatively select AI interpretation.');
    foreach(array_keys($header)as$col)if(isset($row['metadata'][$col]['formula']))throw new InvalidArgumentException('Header names must be literal values.');
    continue;
   }
   if(count($rows)>=100)throw new InvalidArgumentException('Import up to 100 entries at once.');
   try{
    if(array_diff(array_keys($nonempty),array_keys($header)))throw new InvalidArgumentException('Cells outside the named columns require review.');
    $input=[];foreach($header as$col=>$name){$meta=$row['metadata'][$col]??[];if(isset($meta['formula'])||($meta['type']??'')==='e')throw new InvalidArgumentException('Formula or error cells need review.');if(trim($values[$col]??'')!==''||in_array($name,['title','start','end'],true))$input[$name]=$values[$col]??'';}
    foreach(['start','end']as$key)if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/D',$input[$key]??''))throw new InvalidArgumentException('Use explicit ISO date and time values, not spreadsheet serials.');
    $input['recipients']='';$rows[]=planner_fields($input,$zone)+['source_ref'=>$row['ref']];
   }catch(InvalidArgumentException $e){$warnings[]=$row['ref'].': '.$e->getMessage();}
  }
 }
 if(!$rows)throw new InvalidArgumentException('No valid literal dated worksheet rows found. '.implode(' ',array_slice($warnings,0,10)));
 return ['rows'=>$rows,'warnings'=>$warnings];
}
