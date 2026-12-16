<?php
declare(strict_types=1);

// Disposable local records only. No OSCU transport, bank, mail or provider request.
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing') exit(2);
require __DIR__.'/prepare.php';
$settings = wk_test_database_settings();
$database = (string)(getenv('DB_DATABASE') ?: getenv('WK_TEST_DB_NAME'));
wk_test_assert_database_name($database);
$CONFIG = ['app_env'=>'testing','app_key'=>'local-fiscal-fixture-not-production','db'=>$settings+['name'=>$database]];
$APP_INSTALLED = true;
foreach (['functions','reader','communication','custom_jobs'] as $module) {
    require_once dirname(__DIR__).'/app/'.$module.'.php';
}

function fiscal_check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function fiscal_reject(array $job, callable $action, string $reason): void {
    try {
        $action();
    } catch (InvalidArgumentException|RuntimeException $e) {
        fiscal_check(str_contains($e->getMessage(), $reason), 'Unexpected refusal. '.$e->getMessage());
        fiscal_check(cj_owned($job['owner'],'job',$job['id']) === $job, 'Refused action modified the record');
        return;
    }
    throw new LogicException('Expected refusal for '.$reason);
}
function fiscal_form(array $job): array {
    return ['confirm'=>'1','version'=>(string)$job['version']];
}
function fiscal_fixture(int $uid, string $id, array $profile, string $today): array {
    $items = cj_items([['unit'=>'job','rate'=>'100.00','quantity'=>'1','description'=>'Synthetic service']]);
    $quote = ['currency'=>'KES','supplier'=>$profile,'client'=>['pin'=>'','name'=>'Synthetic client'],
        'tax'=>'not_registered','items'=>$items,'totals'=>cj_totals($items,'not_registered')];
    $job = ['kind'=>'job','owner'=>$uid,'id'=>$id,'entity'=>$profile['entity'],'currency'=>'KES',
        'created'=>time(),'version'=>0,'quote_revision'=>1,'quote_state'=>'accepted','quote'=>$quote,
        'invoice'=>null,'proforma'=>null,'completed'=>null,'payments'=>[],'credits'=>[],'refunds'=>[]];
    $job['accepted'] = ['hash'=>cj_quote_hash($job),'date'=>$today];
    return cj_store($uid,$job);
}

$uid = 1;
$today = cj_today();
$profile = cj_profile_save($uid, [
    'version'=>'0','confirm'=>'1','bank_review'=>'1','supplier_review'=>'1','active'=>'1',
    'entity'=>'personal','currency'=>'KES','tax_registration'=>'not_registered','pin'=>'A000000000Z',
    'seller'=>'Fixture supplier','email'=>'billing@example.invalid','address'=>'Fixture address',
    'holder'=>'Fixture supplier','bank_name'=>'Fixture bank','account'=>'SYNTHETIC',
    'verification'=>'Synthetic review'
]);
$id = str_repeat('a',32);
$job = fiscal_fixture($uid,$id,$profile,$today);
$digest = cj_kra_intent_digest($job,$profile);
$review = ['solution'=>'online_portal','tax_review'=>'1','absence_confirm'=>'1',
    'fiscal_digest'=>$digest,'evidence'=>'Synthetic review'];
$job = cj_kra_intent_update($uid,$id,fiscal_form($job)+$review,'kra-prepare');
fiscal_check(cj_kra_worksheet($uid,$job)['slug'] === 'kra-etims-preparation', 'Missing local worksheet');
fiscal_reject($job,fn()=>cj_kra_intent_update($uid,$id,fiscal_form($job)+$review,'kra-prepare'),'already exists');

// An uncertain external result is never a reason to start a second attempt.
$job = cj_kra_intent_update($uid,$id,fiscal_form($job)+$review,'kra-start');
fiscal_reject($job,fn()=>cj_kra_worksheet($uid,$job),'uncertain result');
$job = cj_kra_intent_update($uid,$id,fiscal_form($job)+$review,'kra-hold');
fiscal_reject($job,fn()=>cj_kra_intent_update($uid,$id,fiscal_form($job)+$review,'kra-start'),'transition is unavailable');
foreach (['kra-withdraw','kra-reopen'] as $action) {
    $uncertain = fiscal_form($job)+['absence_confirm'=>'0']+$review;
    fiscal_reject($job,fn()=>cj_kra_intent_update($uid,$id,$uncertain,$action),'no official invoice exists');
}

$invoice = ['account_confirm'=>'1','bank_hash'=>$profile['bank_hash'],'issue_date'=>$today,'due_date'=>$today,
    'official_confirm'=>'1','source'=>'etims','external_reference'=>'FIXTURE-A','evidence'=>'Synthetic evidence',
    'fiscal_digest'=>$digest,'fiscal_reconcile_confirm'=>'1','actual_solution'=>'online_portal'];
foreach (['actual_solution'=>['client','same reviewed eTIMS solution'],
          'fiscal_digest'=>[str_repeat('0',64),'exact retained fiscal preparation'],
          'fiscal_reconcile_confirm'=>['0','exact retained fiscal preparation'],
          'source'=>['exception','withdraw the prior']] as $key=>[$value,$reason]) {
    $bad = fiscal_form($job)+[$key=>$value]+$invoice;
    fiscal_reject($job,fn()=>cj_invoice_prepare($uid,$id,$bad,'invoice'),$reason);
}
$job = cj_invoice_prepare($uid,$id,fiscal_form($job)+$invoice,'invoice');
fiscal_check($job['invoice']['fiscal_intent_digest'] === $digest && $job['invoice']['quote_hash'] === $job['accepted']['hash']
    && array_column($job['fiscal_intent']['history'],'state') === ['prepared','awaiting','held','linked'],
    'The original quotation and prior decisions must survive reconciliation');
fiscal_reject($job,fn()=>cj_invoice_prepare($uid,$id,fiscal_form($job)+$invoice,'invoice'),'existing document');
$other = fiscal_fixture($uid,str_repeat('b',32),$profile,$today);
$duplicate = fiscal_form($other)+['external_reference'=>' fixture-a ']+$invoice;
fiscal_reject($other,fn()=>cj_invoice_prepare($uid,$other['id'],$duplicate,'invoice'),'already linked to another job');

// Record synthetic commercial evidence, including retries and a partial refund.
$entry = ['evidence_checked'=>'1','evidence'=>'Fixture statement','currency'=>'KES','date'=>$today];
$payment = fiscal_form($job)+$entry+['payer'=>'Fixture client','request_id'=>str_repeat('c',32),
    'reference'=>'PAY-FIXTURE','amount'=>'100.00'];
$job = cj_transaction_add($uid,$id,$payment,'payments');
fiscal_check(cj_transaction_add($uid,$id,$payment,'payments') === $job, 'Payment replay created a second receipt');
$receipt = array_values($job['payments'])[0]['receipt'];
$refund = $entry+['request_id'=>str_repeat('d',32),'reference'=>'REFUND-FIXTURE','amount'=>'25.00'];
fiscal_reject($job,fn()=>cj_transaction_add($uid,$id,fiscal_form($job)+$refund,'refunds'),'existing credit');
$credit = $entry+['request_id'=>str_repeat('e',32),'reference'=>'CREDIT-FIXTURE','amount'=>'25.00'];
$job = cj_transaction_add($uid,$id,fiscal_form($job)+$credit,'credits');
fiscal_reject($job,fn()=>cj_transaction_add($uid,$id,fiscal_form($job)+['amount'=>'25.01']+$refund,'refunds'),'existing credit');
$claim = fiscal_form($job)+$refund;
$job = cj_transaction_add($uid,$id,$claim,'refunds');
fiscal_check(cj_transaction_add($uid,$id,$claim,'refunds') === $job, 'Refund replay changed the record');
fiscal_reject($job,fn()=>cj_transaction_add($uid,$id,['amount'=>'24.00']+$claim,'refunds'),'different details');
fiscal_reject($job,fn()=>cj_transaction_add($uid,$id,fiscal_form($job)+['request_id'=>str_repeat('f',32)]+$refund,'refunds'),'reference is already retained');
$totals = cj_financials($job);
fiscal_check($totals['balance'] === 0 && $totals['received'] === 10000 && $totals['refunded'] === 2500
    && $totals['credits'] === 2500 && array_values($job['payments'])[0]['receipt'] === $receipt,
    'Credit and refund must preserve the receipt and reconcile the exact balance');
echo "PASS: offline fiscal handoff, invoice evidence, duplicate receipts, credits and refunds.\n";
