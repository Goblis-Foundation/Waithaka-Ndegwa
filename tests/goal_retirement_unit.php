<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/goal_retirement.php';
require dirname(__DIR__).'/app/communications_cycle.php';
function ok(bool $v,string $message):void{if(!$v)throw new RuntimeException($message);}
foreach(['The ambition is 30 successful startups by June 2030.','Our target of 30 ventures.','Goblis Group’s source-approved report for November records 4 successful startups.','Goblis Foundation’s source-approved report for November records 12 corroborating connections.','Establish or be directly involved in 30 successful startups through Goblis Group.','Goblis Group aims to employ 2,030 permanent staff.','<p>Progress toward <strong>30 successful startups</strong></p>']as$s)ok(retired_goal_mentions($s),'Retired claim detected: '.$s);
foreach(['An incubator is inviting 30 startups to apply.','Goblis Group operates businesses in Kenya.','Thirty grants to early-stage companies.','Ubunifu Institute targets 2,030 social enterprises.','AfriTrace aims to open markets for 30,000 African enterprises.','The incubated enterprises aim to employ 10,150 people.']as$s)ok(!retired_goal_mentions($s),'Unrelated text retained: '.$s);
ok(retired_goal_mentions(['variants'=>[['text'=>'Our target of 30 ventures.']]]),'Nested approved content cannot repeat old commitment.');
$keys=retired_goal_setting_keys();ok(count($keys)===6&&count(array_unique($keys))===6&&!in_array('impact.snapshot.ubunifu',$keys,true)&&!in_array('impact.token.afritrace',$keys,true),'Only six retired feed keys are deleted.');
$record=['prepared_at'=>'fixture','rows'=>[['kind'=>'daily','source'=>'goblis_group'],['kind'=>'daily','source'=>'ubunifu'],['kind'=>'daily','source'=>'goblis_foundation'],['kind'=>'daily','source'=>'afritrace'],['kind'=>'article','source'=>'personal'],['kind'=>'newsletter','source'=>'personal']]];
$clean=communications_cycle_current_history($record);
ok(array_column($clean['rows'],'source')===['ubunifu','afritrace','personal','personal'],'Retire cached source briefs without dropping articles/newsletters.');
echo "PASS: retired source and claim boundaries, history filtering and approved delivery safeguards.\n";
