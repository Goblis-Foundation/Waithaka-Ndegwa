<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/booking_mailboxes.php';
function alias_ok(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
function alias_denied(callable $f):void {try{$f();}catch(InvalidArgumentException|RuntimeException $e){return;}throw new RuntimeException('Expected alias refusal');}
function alias_fixture(array $row): array {
 $row['subject']='fixture-'.$row['id'];
 $row['id']=substr(hash('sha256',$row['user'].'|'.$row['subject'].'|'.$row['email']),0,32);
 $row['revision']=1;$row['scopes']=['https://www.googleapis.com/auth/gmail.send'];
 $row['credentials']=['access_token'=>'fixture-only-credential','expires_at'=>time()+3600];
 return $row;
}
$uid=123;
$a=alias_fixture(['user'=>$uid,'id'=>str_repeat('a',32),'email'=>'isaac@ubunifuinstitute.com','label'=>'Ubunifu Institute','status'=>'connected','booking_slug'=>'']);
$b=alias_fixture(['user'=>$uid,'id'=>str_repeat('b',32),'email'=>'isaac@goblisfoundation.org','label'=>'Goblis Foundation','status'=>'connected','booking_slug'=>'']);
alias_ok(booking_public_alias_resolve(['owner'=>$uid],'ubunifu-institute',[$a,$b])===['id'=>$a['id'],'label'=>'Ubunifu Institute'],'Known exact connected sender works without additional assignment');
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'ubunifu-institute',[$a,array_replace($a,['id'=>str_repeat('c',32),'status'=>'disconnected'])]));
alias_denied(fn()=>booking_public_alias_assignment([$a,$b],$b,$uid,'ubunifu-institute'));
alias_denied(fn()=>booking_public_alias_assignment([$a,$b],$a,$uid,'goblis-group'));
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'goblis-group',[$a,$b]));
$c=alias_fixture(['user'=>$uid,'id'=>str_repeat('c',32),'email'=>'synthetic-group@example.invalid','label'=>'Synthetic group','status'=>'connected','booking_slug'=>'']);
$d=alias_fixture(['user'=>$uid,'id'=>str_repeat('d',32),'email'=>'synthetic-labl@example.invalid','label'=>'Synthetic Labl','status'=>'connected','booking_slug'=>'']);
$wrongGroup=array_replace($a,['booking_slug'=>'goblis-group']);
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'goblis-group',[$wrongGroup]));
alias_ok(booking_sender_links([$wrongGroup],$uid)['goblis-group']['state']==='review','An institutional sender cannot be offered for a group');
$setup=booking_sender_links([$a,$b,$c],$uid);
alias_ok($setup['ubunifu-institute']['state']==='confirmed'&&$setup['goblis-foundation']['email']===$b['email'],'Known exact identities');
alias_ok($setup['goblis-group']['state']==='choose'&&array_values($setup['goblis-group']['options'])===[$c['email']],'Only one eligible group choice, never preassigned');
alias_ok($setup['labl-group']['email']===null&&$c['booking_slug']==='','No inferred group identity');
alias_ok(!str_contains(json_encode([$setup,booking_sender_summary($c,$uid)]),'fixture-'),'Credentials and subjects do not enter the view');
$empty=booking_sender_links([$a,$b],456);
alias_ok($empty['ubunifu-institute']['state']==='missing'&&$empty['goblis-group']['state']==='unassigned','No cross-owner discovery');
$dup=booking_sender_links([$a,$a],$uid);
alias_ok($dup['ubunifu-institute']['state']==='review','Duplicate subject fails closed');
foreach([
 'incomplete'=>['scopes'=>[]],
 'review'=>['subject'=>'changed'],
 'expired'=>['credentials'=>['access_token'=>'old','expires_at'=>time()-50]],
 'revoked'=>['revoked_at'=>time()],
 'pending'=>['status'=>'pending_confirmation'],
 'disconnected'=>['status'=>'disconnected'],
]as$state=>$change){
 $invalid=array_replace($a,$change);$candidate=array_replace($c,$change);
 $plan=booking_sender_links([$invalid,$candidate],$uid);
 alias_ok($plan['ubunifu-institute']['state']===$state&&$plan['goblis-group']['options']===[],'Ineligible sender excluded for '.$state);
 alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'ubunifu-institute',[$invalid]));
 alias_denied(fn()=>booking_public_alias_assignment([$candidate],$candidate,$uid,'goblis-group'));
}
$renew=$c;$renew['credentials']=['access_token'=>'expired','refresh_token'=>'renewable','expires_at'=>time()-20];
alias_ok(booking_sender_state($renew,$uid)==='renewal'&&booking_sender_links([$renew],$uid)['labl-group']['options']===[],'Renewal is not offered for new assignment');
$renew['booking_slug']='goblis-group';
alias_ok(booking_public_alias_resolve(['owner'=>$uid],'goblis-group',[$renew])['id']===$c['id'],'Existing refreshable grant keeps the original public identity');
$input=['action'=>'booking_link','selection'=>booking_sender_summary($c,$uid)['selection'],'booking_slug'=>'goblis-group'];
alias_denied(fn()=>booking_sender_update($c,$uid,$input,[$c]));
$saved=booking_sender_update($c,$uid,$input+['permanent'=>'1'],[$c]);
alias_ok($saved['booking_slug']==='goblis-group'&&$saved['revision']===2,'Explicitly approved binding advances revision');
alias_denied(fn()=>booking_sender_update($saved,$uid,$input+['permanent'=>'1'],[$saved]));
$disconnected=booking_sender_update($c,$uid,['selection'=>$input['selection'],'action'=>'disconnect'],[]);
$confirmation=['action'=>'confirm','sending_consent'=>'1','label'=>'Example'];
alias_denied(fn()=>booking_sender_update($disconnected,$uid,$confirmation+['selection'=>$input['selection']],[]));
alias_denied(fn()=>booking_sender_update($disconnected,$uid,$confirmation+['selection'=>booking_sender_summary($disconnected,$uid)['selection']],[]));
$held=booking_sender_links([array_replace($saved,['status'=>'disconnected']),$d],$uid);
alias_ok($held['goblis-group']['state']==='disconnected'&&$held['goblis-group']['options']===[],'Disconnected reservation cannot offer reassignment');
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

$shared=alias_fixture(['user'=>$uid,'id'=>str_repeat('e',32),'email'=>'isaac@goblisgroup.com','label'=>'Group','status'=>'connected','booking_slug'=>'goblis-group']);
alias_denied(fn()=>booking_public_alias_resolve(['owner'=>$uid],'labl-group',[$shared]));
alias_denied(fn()=>booking_public_alias_assignment([$shared,$d],$shared,$uid,'labl-group'));
$shared=booking_public_alias_assignment([$shared],$shared,$uid,'labl-group');
foreach(['goblis-group'=>'Goblis Group','labl-group'=>'Labl Group'] as $slug=>$label){
 alias_ok(booking_public_alias_resolve(['owner'=>$uid],$slug,[$shared])===['id'=>$shared['id'],'label'=>$label],'Keep separate public organisation names');
}
alias_denied(fn()=>booking_public_alias_assignment([$shared],$shared,$uid,'ubunifu-institute'));

alias_ok(booking_mailbox_manual_delivery(['host_mailbox'=>$shared]),'Shared booking setup does not authorize delivery');

$identity=['sub'=>$a['subject'],'email'=>strtoupper($a['email']),'email_verified'=>true];
alias_ok(booking_sender_matches_google($a,$identity),'Exact verified identity');
foreach([['sub'=>'wrong'],['email'=>$b['email']],['email_verified'=>false],['email_verified'=>'false'],['sub'=>null]] as $bad)
 alias_ok(!booking_sender_matches_google($a,$bad+$identity),'Reject unverifiable sender');
