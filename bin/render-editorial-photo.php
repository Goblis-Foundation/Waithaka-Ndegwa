<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==5)exit(2);
[$self,$input,$prefix,$w,$h]=$argv;$w=(int)$w;$h=(int)$h;
$s=getimagesize($input);
if(!$s||$s[0]!==$w||$s[1]!==$h||$s['mime']!=='image/jpeg'||$w*$h>30000000)throw new RuntimeException('Unexpected original dimensions');
$src=imagecreatefromjpeg($input);
if(!$src)throw new RuntimeException('Invalid photographic data');
foreach([[1200,630,'.jpg'],[640,336,'-small.jpg']]as[$width,$height,$suffix]){
    $canvas=imagecreatetruecolor($width,$height);
    // Keep the original composition visible. No subject is cropped, invented or overlaid.
    imagefill($canvas,0,0,imagecolorallocate($canvas,238,242,240));
    $scale=min($width/$w,$height/$h);$dw=(int)round($w*$scale);$dh=(int)round($h*$scale);
    imagecopyresampled($canvas,$src,intdiv($width-$dw,2),intdiv($height-$dh,2),0,0,$dw,$dh,$w,$h);
    if(!imagejpeg($canvas,$prefix.$suffix,86))throw new RuntimeException('Photographic encoding failed');
    imagedestroy($canvas);
}
imagedestroy($src);
