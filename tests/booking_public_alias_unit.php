<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/booking_mailboxes.php';
function alias_ok(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function alias_denied(callable $f):void {try{$f();}catch(InvalidArgumentException|RuntimeException $e){return;}throw new RuntimeException('Expected alias refusal');}
$uid=123;$a=['user'=>$uid,'id'=>str_repeat('a',32),'email'=>'isaac@ubunifuinstitute.com','label'=>'Ubunifu Institute','status'=>'connected','booking_slug'=>''];
$b=['user'=>$uid,'id'=>str_repeat('b',32),'email'=>'isaac@goblisfoundation.org','label'=>'Goblis Foundation','status'=>'connected','booking_slug'=>''];
alias_ok(booking_public_alias_resolve(['owner'=>$uid],'ubunifu-institute',[$a,$b])===['id'=>$a['id'],'label'=>'Ubunifu Institute'],'Known exact connected sender works without additional assignment');
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'ubunifu-institute',[$a,array_replace($a,['id'=>str_repeat('c',32),'status'=>'disconnected'])]));
alias_denied(fn()=>booking_public_alias_assignment([$a,$b],$b,$uid,'ubunifu-institute'));
alias_denied(fn()=>booking_public_alias_assignment([$a,$b],$a,$uid,'goblis-group'));
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'goblis-group',[$a,$b]));
$c=['user'=>$uid,'id'=>str_repeat('c',32),'email'=>'synthetic-group@example.invalid','label'=>'Synthetic group','status'=>'connected','booking_slug'=>''];
$d=['user'=>$uid,'id'=>str_repeat('d',32),'email'=>'synthetic-labl@example.invalid','label'=>'Synthetic Labl','status'=>'connected','booking_slug'=>''];
$c=booking_public_alias_assignment([$a,$b,$c,$d],$c,$uid,'goblis-group');
$d=booking_public_alias_assignment([$a,$b,$c,$d],$d,$uid,'labl-group');
alias_ok(booking_public_alias_resolve(['owner'=>$uid],'goblis-group',[$a,$b,$c,$d])===['id'=>$c['id'],'label'=>'Goblis Group'],'Explicit group association');
alias_ok(booking_public_alias_resolve(['owner'=>$uid],'labl-group',[$a,$b,$c,$d])===['id'=>$d['id'],'label'=>'Labl Group'],'Explicit Labl association');
$a=booking_public_alias_assignment([$a,$b],$a,$uid,'ubunifu-institute');
$b=booking_public_alias_assignment([$a,$b],$b,$uid,'goblis-foundation');
$records=[$a,$b];
$got=booking_public_alias_resolve(['owner'=>$uid],'ubunifu-institute',$records);
alias_ok($got===['id'=>$a['id'],'label'=>$a['label']],'Only intended public identity; no email returned');
booking_public_alias_check_host($got,$a['id']);
alias_denied(fn()=>booking_public_alias_check_host($got,$b['id']));
alias_denied(fn()=>booking_public_alias_check_host($got,null));
alias_denied(fn()=>booking_public_alias_assignment($records,$b,$uid,'ubunifu-institute'));
alias_denied(fn()=>booking_public_alias_assignment($records,$a,$uid,'different-name'));
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>456],'ubunifu-institute',$records));
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'unknown',$records));
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'ubunifu-institute',[$a,array_replace($b,['booking_slug'=>'ubunifu-institute'])]));
$closed=array_replace($a,['status'=>'disconnected']);
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'ubunifu-institute',[$closed,$b]));
alias_denied(fn()=>booking_public_alias_assignment([$closed,$b],$b,$uid,'ubunifu-institute'));
foreach(['','a','manage','for','../../book','Ubunifu','a--b','a-b-','a@example.org',str_repeat('a',61)]as$bad)alias_denied(fn()=>booking_public_slug($bad));
alias_ok(booking_public_alias_assignment($records,$a,$uid,'ubunifu-institute')===$a,'Same alias is idempotent');
echo "PASS: permanent organisation-specific booking links, owner and exact host checks, disconnected reservations, no account fallback.\n";
