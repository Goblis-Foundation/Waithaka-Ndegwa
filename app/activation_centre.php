<?php
declare(strict_types=1);

/**
 * Owner-only, read-only activation register. Local saved state is NOT a live
 * provider response, an inbox receipt, settlement, an approved source report
 * or a completed physical-device test.
 */
function activation_definitions(): array {
    return [
        70=>['title'=>'Personal Meta & WhatsApp','path'=>'/write/connections#integrations-meta','action'=>'Review Meta connections','next'=>'Authorize the personal Facebook identity through its own Login app; separately verify WhatsApp Business sender, coexistence, webhook and template rights. Never substitute a Page or company portfolio.'],
        71=>['title'=>'Social & community publishing','path'=>'/write/connections#integrations-social','action'=>'Review personal channels','next'=>'Verify each exact personal profile, scopes and direct-post product entitlement. Configure Threads, Telegram, Discord and Signal in Communities; confirm the exact Facebook Connect subscriber destination. Assisted completion is not a provider-verified receipt. Approve every real post and record the provider receipt; paid API access requires a separate spending decision.'],
        72=>['title'=>'Giving & settlements','path'=>'/write/connections#integrations-finance','action'=>'Review receiving providers','next'=>'Verify the live merchant, signed callbacks, an expressly approved real settlement and recurring-mandate/cancellation evidence. Card/PayPal checkout, bank giving and paid editorial services stay separate.'],
        73=>['title'=>'Monthly newsletter & delivery','path'=>'/write/newsletter/sender','action'=>'Complete newsletter sender setup','next'=>'Review the saved sender details and dated inbox evidence; complete bounce/complaint and suppression acceptance before any subscription send. Review queued messages individually; no historical bulk release.'],
        74=>['title'=>'Goal 2030 approved impact','path'=>'/write/impact','action'=>'Review source-owned reports','next'=>'Confirm each source-owned endpoint and approved closed-month report with correction/withdrawal evidence. Never publish targets as progress, combine overlapping counts or replace missing values with zero.'],
        75=>['title'=>'Google & Microsoft productivity','path'=>'/write/google#calendars','action'=>'Review calendar accounts','next'=>'Use isaac@goblisfoundation.org as the canonical account; isaac@afritracelink.com is its alias, not a separate grant. Review the canonical returned calendars, then verify permitted account-specific Workspace/Microsoft operations with an actual read-back.'],
        76=>['title'=>'Live experience & devices','path'=>'/write/app','action'=>'Review device enrollment','next'=>'Perform real phone/tablet, assistive-technology, passkey/push and field Core Web Vitals checks. Install the activity companion and verify Health Connect source sharing/permissions and the separate Google Health/Strava account grants. Passing synthetic browser scans does not certify real-device experience.'],
        209=>['title'=>'Mail-domain authentication','path'=>'/write/google','action'=>'Review mail setup','next'=>'Check the daily read-only SPF and relay results. Use a separately approved delivery test to verify SPF, DKIM and DMARC in message headers. This page never changes DNS or sends mail.'],
        280=>['title'=>'Editorial photographic coverage','path'=>'/write/desk/photo-coverage','action'=>'Review catalogue photographs','next'=>'Keep every new header source-verified, appropriately attributed and independently accepted at desktop and mobile sizes. Recalculate coverage from the latest exact live audit; text-only presentation is not completed coverage.'],
        286=>['title'=>'Individual opportunity publication','path'=>'/write/desk/research','action'=>'Review dated research','next'=>'Verify current official call, individual eligibility, opening and closing or rolling status, canonical identity and appropriate photograph; independently check the published listing. Private research does not establish publication.'],
        287=>['title'=>'Recovery and operational assurance','path'=>'/write/operations','action'=>'Review operational evidence','next'=>'Obtain current backup, restore-rehearsal, alert-receipt, expired-grant and cost evidence. Any isolated restore or externally delivered test requires its own authorization and controlled cleanup.'],
        288=>['title'=>'Remaining requested capabilities','path'=>'/write/connections','action'=>'Review available connections','next'=>'Reconcile unsupported or missing network, analytics, productivity, travel and original-content capabilities. Verify entitlement, consent and cost before further implementation; assisted handling is not an automated provider operation.'],
        340=>['title'=>'Jikimu & Waithaka institutional course access','path'=>'/write/foundation-access','action'=>'Review Foundation Course access','next'=>'Verify uncapped source-owned Jikimu access and Waithaka private innovation review, sponsored or direct-waiver referral, no Waithaka invoice, free learner access, one-account handoff and actual course activation. Other integrated organisations retain their reviewed places and deposit arrangements. Separate source deployment, public status, approved sponsorship/waiver, Jikimu credit, private learner evidence and verified financial settlement.'],
        353=>['title'=>'Personal applications and outcomes','path'=>'/write/applications','action'=>'Review personal submission evidence','next'=>'Record only actual individual applications with source and submission evidence. Keep institutional proposals and opportunity research separate. Confirm genuine outcomes and actual receipts independently.'],
        393=>['title'=>'Executive AI and project operations','path'=>'/write/ai','action'=>'Review executive AI workspace','next'=>'Complete the original document-to-action, meeting, calendar and booking requirements; preserve native ChatGPT projects and independently activate the private MCP connection. OpenAI leads implementation and coding, Claude audits and checks, Gemini, Microsoft and AWS assist. Verify provider credentials, exact revision, spending controls, approved source scope and separate Codex/Claude Code runtime acceptance. Retain every unresolved task and release gate.'],
        438=>['title'=>'KRA eTIMS fiscal integration','path'=>'/write/jobs#kra-services','action'=>'Review fiscal readiness','next'=>'Confirm exact taxpayer and branch enrollment, sandbox device/classification/rounding and issuance reconciliation, certification and separate production approval. Local fiscal preparation and receipts do not establish statutory issuance.'],
        446=>['title'=>'Whole-system capability and acceptance','path'=>'/write/reconciliation','action'=>'Review full implementation register','next'=>'Work through every original P0/P1 checklist group, including shared records, document lifecycle, reviewed workflows, finance, mobility, travel, public journeys, SEO, portfolio and AI governance. Verify independently with security, device and provider evidence; retain the original issue until its criteria are met.'],

    ];
}
function activation_local_facts(): array {
    $facts=['services'=>[],'finance'=>[],'sender'=>null,'impact'=>[],
        'calendars'=>null,'jikimu'=>null,'delivery_worker'=>null,'observed_at'=>gmdate('c')];
    // A provider error is unknown, not a disconnected account.
    foreach(['facebook_profile','linkedin','x','tiktok_read','tiktok_business','instagram','google_search_console','google_analytics','google_drive','google_tasks','google_postmaster','meetings_microsoft']as $service) {
        try {
            $row=publishing_connection($service);
            $state=$row?(string)($row['status']??'unknown'):'disconnected';
            $facts['services'][$service]=in_array($state,['connected','pending_confirmation','disconnected','reconnect'],true)?$state:'unknown';
        }catch(Throwable){$facts['services'][$service]='unknown';}
    }
    foreach(['mpesa','pesapal','paypal']as $provider) {
        try {
            $saved=function_exists('integration_hub_configured')&&integration_hub_configured($provider);
            $env=(string)setting($provider.'.environment','sandbox');
            $facts['finance'][$provider]=$saved?($env==='live'?'configured_live':'configured_nonlive'):'not_configured';
        }catch(Throwable){$facts['finance'][$provider]='unknown';}
    }
    try {
        $s=newsletter_sender();
        $facts['sender']=[
            'from_valid'=>filter_var($s['from']??'',FILTER_VALIDATE_EMAIL)!==false,
            'reply_valid'=>($s['reply_to']??'')===''||filter_var($s['reply_to'],FILTER_VALIDATE_EMAIL)!==false,
            'name_present'=>trim((string)($s['name']??''))!=='',
            'postal_present'=>trim((string)($s['postal_address']??''))!=='',
            'transport_ready'=>email_transport_ready(),
        ];
    }catch(Throwable){/* Cannot infer delivery readiness from missing data. */}
    foreach(array_keys(impact_sources())as $source) {
        try {
            $snapshot=impact_snapshot($source);
            if(($snapshot['status']??'')==='withheld'||isset($snapshot['withdrawn_report']))$state='withdrawn';
            elseif(($snapshot['status']??'')==='unavailable')$state='source_unavailable';
            elseif(($snapshot['status']??'')==='available'&&($snapshot['data']['schema_version']??null)===2&&($snapshot['data']['approved_for_publication']??null)===true)$state='approved_snapshot';
            else $state='no_approved_report';
            $facts['impact'][$source]=$state;
        }catch(Throwable){$facts['impact'][$source]='unknown';}
    }
    try {
        $owner=(int)(comm_config()['owner']??0);
        if($owner>0) {
            $connected=0;$pending=0;$other=0;
            foreach(google_calendar_accounts($owner)as $account) {
                $state=$account['status']??'';
                if($state==='connected')$connected++;
                elseif($state==='pending_confirmation')$pending++;
                else $other++;
            }
            $facts['calendars']=['connected'=>$connected,'pending'=>$pending,'other'=>$other];
        }
    }catch(Throwable){/* A failed inventory must not be shown as zero accounts. */}
    // Only the cached, freshness-checked public Jikimu state; no network call or private learner data.
    try {
        if(function_exists('ubij_public_state'))$facts['jikimu']=ubij_public_state();
    }catch(Throwable){/* Missing local status is not evidence of access or denial. */}
    $facts['delivery_worker']=(bool)app_config('worker_enabled',false);
    return $facts;
}

/** Dated, independently checked GitHub production receipts. These are historical
 * software release evidence, not a live runtime or external-provider check. */
function activation_release_receipts():array {
 return [
  287=>[
   ['pr'=>416,'run'=>48940516514,'state'=>'Failed precondition','label'=>'Earlier Ready/Green guard stopped deployment'],
   ['pr'=>420,'run'=>48944955924,'state'=>'Production passed','label'=>'Stable exact-version health checks'],
   ['pr'=>479,'run'=>49218388289,'state'=>'Production passed after retry','label'=>'Article autosave release; initial artifact-service failure retained','date'=>'14 December 2026'],
  ],
  288=>[
   ['pr'=>422,'run'=>48947008067,'state'=>'Production passed','label'=>'International SEO and canonical discovery'],
   ['pr'=>423,'run'=>48947621434,'state'=>'Production passed','label'=>'Page-level search performance'],
   ['pr'=>424,'run'=>48948909661,'state'=>'Production passed','label'=>'Contextual internal linking'],
  ],
  393=>[
   ['pr'=>421,'run'=>48945484348,'state'=>'Production passed','label'=>'Scoped project and milestone bridge'],
   ['pr'=>425,'run'=>48951280493,'state'=>'Production passed','label'=>'AI article production and photography'],
   ['pr'=>504,'run'=>49333307003,'state'=>'Production passed','label'=>'Integrated AI, four-platform meetings and budget oversight','date'=>'14 December 2026'],
  ],
  438=>[
   ['pr'=>444,'run'=>48983022023,'state'=>'Production passed','label'=>'Sandbox reference and device foundation; no fiscal issuance','date'=>'12 December 2026'],
  ],
  446=>[
   ['pr'=>504,'run'=>49333307003,'state'=>'Production passed','label'=>'Integrated release only; umbrella acceptance remains open','date'=>'14 December 2026'],
  ],
 ];
}
/** Transform allowlisted booleans/states only. Never forward tokens, IDs, addresses or raw provider records. */
function activation_assess(array $facts): array {
    $services=is_array($facts['services']??null)?$facts['services']:[];
    $finance=is_array($facts['finance']??null)?$facts['finance']:[];
    $impact=array_intersect_key(is_array($facts['impact']??null)?$facts['impact']:[],impact_sources());
    $sender=is_array($facts['sender']??null)?$facts['sender']:null;
    $calendar=is_array($facts['calendars']??null)?$facts['calendars']:null;
    $known=static fn(string $s):bool=>isset($services[$s])&&in_array($services[$s],['connected','pending_confirmation','disconnected','reconnect'],true);
    $social=['linkedin','x','tiktok_read'];
    $socialLinked=array_reduce($social,static fn(int $total,string $k):int=>$total+(($services[$k]??'')==='connected'?1:0),0);
    $knownSocial=count(array_filter($social,$known));
    $financeLive=count(array_filter(['mpesa','pesapal','paypal'],static fn(string $p):bool=>($finance[$p]??'')==='configured_live'));
    $knownFinance=count(array_filter(['mpesa','pesapal','paypal'],static fn(string $p):bool=>isset($finance[$p])&&$finance[$p]!=='unknown'));
    $approved=count(array_filter(array_values($impact),static fn(string $v):bool=>$v==='approved_snapshot'));
    $knownImpact=count(array_filter(array_values($impact),static fn(string $v):bool=>$v!=='unknown'));
    $meta=($services['facebook_profile']??'unknown')==='connected'
        ? 'Personal Facebook identity is saved. This does not verify WhatsApp Business or profile posting rights.'
        : (($services['facebook_profile']??'unknown')==='unknown'?'Personal Meta authorization could not be checked locally.':'Personal Facebook identity is not confirmed in Writer.');
    $network=$knownSocial===count($social)
        ? $socialLinked.'/3 personal service connections are saved; live posting permissions still need verification.'
        : 'Personal service inventory unavailable or incomplete; confirm all three exact accounts.';
    $money=$knownFinance===3
        ? $financeLive.'/3 payment providers have credentials marked for live use; settlement remains unverified.'
        : 'Payment configuration inventory incomplete. Never treat an unknown merchant status as active.';
    $mail=$sender===null?'Sender and delivery settings are unavailable for review.'
        : ((!empty($sender['from_valid'])&&!empty($sender['reply_valid'])&&!empty($sender['name_present'])&&!empty($sender['postal_present'])&&!empty($sender['transport_ready']))
          ? 'Sender fields and transport are configured. Saved settings alone do not establish inbox delivery or authorize subscriber release.'
          : 'Sender, mailing-address or transport prerequisites need review; do not release subscriber mail.');
    $impactText=$knownImpact===count(impact_sources())&&$knownImpact>0
        ? $approved.'/'.count(impact_sources()).' sources have a locally accepted approved snapshot; freshness and publication still require verification.'
        : 'Source-report inventory incomplete; no public progress is inferred from missing status.';
    $cal=$calendar===null?'Selected calendar inventory unavailable. Reauthorization and scoped Microsoft access still require review.'
        : max(0,(int)($calendar['connected']??0)).' saved connected Google calendar account(s), '.max(0,(int)($calendar['pending']??0)).' awaiting confirmation; actual token renewal and Microsoft permissions are separate.';
    $jikimu=is_array($facts['jikimu']??null)?$facts['jikimu']:[];
    $jikimuState=$jikimu['state']??null;
    $jikimuAt=$jikimu['checked_at']??null;
    // Independently discard stale, future, malformed and non-allowlisted cache facts.
    $jikimuCurrent=is_int($jikimuAt)&&$jikimuAt>=time()-1800&&$jikimuAt<=time()+60;
    $jikimuText=($jikimuCurrent?match($jikimuState){
        'accepting'=>'The locally cached public source reports accepting access; authenticated institutional credit, individual enrolment and financial settlement still require verification.',
        'not_accepting'=>'The locally cached public source reports access is not accepting; review the institution-owned allocation and approval status.',
        'legacy'=>'The locally cached public source reports legacy bounded capacity; uncapped activation is not established.',
        default=>'The cached public source status is unavailable; no cap removal or access activation is inferred.'
    }:'No current locally cached public status is available; no cap removal or access activation is inferred.');
    if($jikimuCurrent&&in_array($jikimuState,['accepting','not_accepting','legacy','unavailable'],true))$jikimuText.=' Cached check: '.gmdate('Y-m-d H:i',$jikimuAt).' UTC.';
    $messages=[
        70=>$meta,71=>$network,72=>$money,73=>$mail,
        74=>$impactText,75=>$cal,
        76=>'Automated production browser checks are installed. Physical-device and field-performance acceptance remain outstanding. Activity companion installation, Health Connect permissions and actual Google Health/Strava consent also need their own acceptance.',
        209=>'On 16 December 2026, run 49756299227 verified Google Workspace as the only SPF sender on all four authoritative nameservers. Google MX and the other TXT values were preserved. This local read does not inspect DNS or test delivery.',
        280=>'On 16 December 2026, run 49748676375 verified 81 of 81 public headers across 15 articles and 66 opportunities. The earlier review on 10 December 2026 (run 48544790957) verified 80 of 80 headers, 78 source-reviewed and 2 owner-approved. All future additions require a fresh independent review.',
        286=>'Research and editorial workspaces exist. Saved records do not establish current availability, individual eligibility or publication.',
        287=>'A local operations inventory exists. Backup configuration and successful deployments do not certify a real restoration or alert receipt. Dated release #420 strengthened the exact-version health guard; retain the earlier failed deployment as historical evidence.',
        288=>'Additional requested capabilities remain subject to implementation and entitlement review. SEO releases #422–424 passed production; actual indexing, search metrics and provider grants remain independently unverified. This local read does not infer provider support.',
        340=>$jikimuText,
        353=>'Private application records require owner-entered submission and outcome evidence. This local acceptance overview does not inspect or infer personal mailbox, portal, award or settlement activity.',
        393=>'Executive AI and project software is retained. Production #415 succeeded; #416 failed the Ready/Green deployment precondition without faulty public-route samples; successor 48940904739 and cumulative 48942015095 subsequently passed application, AWS and live public acceptance. Production #421 and #425 subsequently passed. Integrated release #504 passed production run 49333307003 on 14 December 2026. Private authenticated runtime acceptance remains required. This local read does not verify live inference, meeting provider activation, native project inventory, plugin connection or coding-agent execution.',
        438=>'Sandbox foundation #444 passed production run 48983022023. Local preparation, reference-data and device utilities do not establish an actual KRA sandbox call, signed fiscal receipt, certification or statutory invoice.',
        446=>'The original whole-system audit remains open. Integrated release #504 passed production run 49333307003; this is evidence for that software release only, not verification of every original checklist group, security requirement or external entitlement.'
    ];
    $rows=[];$releaseReceipts=activation_release_receipts();
    foreach(activation_definitions()as $number=>$definition) {
        $rows[]=$definition+['issue'=>$number,'observed'=>$messages[$number],
            'acceptance'=>match($number) {
                209=>'SPF verified. Delivery checks pending',
                280=>'Dated backlog complete; ongoing verification',
                default=>'Open until independently evidenced',
            },'release_receipts'=>$releaseReceipts[$number]??[]];
    }
    return $rows;
}
/** Allowlisted states only: no profile IDs, private labels, tokens or activity records leave inventory. */
function activation_connection_state(?array $row,int $owner,string $service): string {
    if(!$row||($row['status']??'')==='disconnected')return 'disconnected';
    if($owner<1||(int)($row['connected_by']??0)!==$owner)return 'other_owner';
    if(($row['status']??'')!=='connected')return in_array($row['status']??'',['pending_confirmation','reconnect'],true)?$row['status']:'unknown';
    if(empty($row['selected_resource']))return 'pending_confirmation';
    $metadata=json_decode((string)($row['metadata_json']??'{}'),true,32,JSON_THROW_ON_ERROR);
    if(!empty($metadata['owner_declared']))return 'assisted';
    if($service==='signal')return 'assisted';
    if($service==='threads'){$scopes=json_decode((string)($row['scopes_json']??'[]'),true,32,JSON_THROW_ON_ERROR);if(!is_array($scopes)||array_diff(['threads_basic','threads_content_publish'],$scopes))return 'permissions_missing';}
    return 'connected';
}
function activation_activity_state(int $owner,string $source,array $grant,array $client): string {
    if($owner<1||!$grant||($grant['status']??'')==='disconnected')return 'disconnected';
    if(($grant['owner']??0)!==$owner)return 'other_owner';
    if(empty($client['client_id'])||empty($client['client_secret'])||($source==='google_health'&&($client['dedicated_project']??false)!==true)||!isset($grant['client'])||!hash_equals((string)$grant['client'],fitness_client_fingerprint($client)))return 'reconnect';
    return in_array($grant['status']??'',['connected','pending_confirmation','reconnect'],true)?$grant['status']:'unknown';
}
function activation_connection_inventory(): array {
    $owner=(int)(comm_config()['owner']??0);$states=[];
    foreach(['threads','telegram','discord','signal']as$service){try{$states[$service]=activation_connection_state(publishing_connection($service),$owner,$service);}catch(Throwable){$states[$service]='unknown';}}
    foreach(['google_health','strava']as$source){try{$states[$source]=activation_activity_state($owner,$source,comm_get(fitness_key($owner,'grant',$source)),fitness_client($source));}catch(Throwable){$states[$source]='unknown';}}
    foreach(fitness_import_sources()as$source){try{$data=comm_get(fitness_key($owner,'data',$source));$states[$source]=!$data?'not_imported':(($data['owner']??0)!==$owner?'other_owner':(is_array($data['rows']??null)?'imported':'unknown'));}catch(Throwable){$states[$source]='unknown';}}
    return $states;
}
function activation_connection_rows(array $states): array {
    $definitions=[
        'threads'=>['Threads','/write/connections#integrations-communities','Connect the separate Threads app, confirm your profile, then approve text, photo or video in the posting studio.'],
        'telegram'=>['Telegram','/write/connections#integrations-communities','Verify a bot with administrator/posting rights and confirm the exact channel or supergroup.'],
        'discord'=>['Discord','/write/connections#integrations-communities','Verify the incoming webhook and confirm its server/channel. Prepare text, links or an owned photo/video in the posting studio.'],
        'signal'=>['Signal','/write/connections#integrations-communities','Confirm the private destination label. Complete the approved post in Signal and record your private reference.'],
        'google_health'=>['Google Health','/write/activity#connections','Save a dedicated Google Health Cloud project, authorize the linked account, then confirm its returned identity.'],
        'strava'=>['Strava','/write/activity#connections','Configure the Strava application, authorize your own athlete account and confirm the returned identity.'],
        'health_connect'=>['Android Health Connect','/write/activity#imports','Install the companion, grant workout access, export a file and review it before importing.'],
        'samsung_health'=>['Samsung Health','/write/activity#imports','Share workouts with Health Connect on the phone. Select Samsung Health in the companion, then review and import the export.'],
        'nike_run_club'=>['Nike Run Club','/write/activity#imports','Obtain your own activity records, map measured summaries to the CSV template and review the import. No Nike login or background sync is used.'],
        'google_fit'=>['Google Fit history','/write/activity#imports','Select available Google Fit workouts in the Health Connect companion or prepare the documented CSV, then review and import it.'],
    ];
    $labels=['connected'=>'Saved account confirmed','assisted'=>'Confirmed for assisted posting','pending_confirmation'=>'Confirm the returned account','reconnect'=>'Reconnect or update app setup','disconnected'=>'Connection needed','other_owner'=>'Owner connection needed','permissions_missing'=>'Publishing permission needed','unknown'=>'Status unavailable','imported'=>'Reviewed import saved','not_imported'=>'Reviewed import needed'];
    $rows=[];foreach($definitions as$key=>[$name,$path,$next]){$state=$states[$key]??'unknown';$rows[]=['key'=>$key,'name'=>$name,'status'=>$labels[$state]??$labels['unknown'],'path'=>$path,'next'=>$next];}return $rows;
}
function activation_oauth_services(): array {
    return [
        'facebook_profile'=>'Facebook personal profile',
        'instagram'=>'Instagram professional publishing',
        'instagram_insights'=>'Instagram Insights',
        'instagram_comments'=>'Instagram comments',
        'instagram_messages'=>'Instagram messages',
        'linkedin'=>'LinkedIn member publishing',
        'linkedin_analytics'=>'LinkedIn member analytics',
        'x'=>'X professional account',
        'x_media'=>'X media publishing',
        'tiktok_read'=>'TikTok read access',
        'tiktok_business'=>'TikTok native publishing',
        'threads'=>'Threads profile',
        'google_search_console'=>'Google Search Console',
        'google_analytics'=>'Google Analytics',
        'google_youtube_read'=>'YouTube read access',
        'google_youtube_manage'=>'YouTube channel management',
        'google_youtube_upload'=>'YouTube upload access',
        'google_youtube_analytics'=>'YouTube Analytics',
        'google_drive'=>'Google Drive selected files',
        'google_meet'=>'Google Meet artifacts',
        'google_meet_host'=>'Google Meet host policy',
        'google_tasks'=>'Google Tasks selected list',
        'google_gmail_read'=>'Gmail inbox read',
        'google_gmail_draft'=>'Gmail private drafts',
        'google_booking'=>'Website booking calendar',
    ];
}
/** Owner-safe OAuth queue: expose only service, label, saved state and whether app credentials exist. */
function activation_oauth_rows(int $owner): array {
    $rows=[];
    foreach(activation_oauth_services() as $service=>$name){
        $state='disconnected';$configured=false;
        try{
            $connection=publishing_connection($service);
            if($connection&&(int)($connection['connected_by']??0)===$owner){
                $saved=(string)($connection['status']??'unknown');
                $state=in_array($saved,['connected','pending_confirmation','reconnect','disconnected'],true)?$saved:'unknown';
            }elseif($connection)$state='other_owner';
            $client=publishing_service_client($service);
            $configured=!empty($client['client_id'])&&!empty($client['client_secret']);
        }catch(Throwable){$state='unknown';}
        $complete=$state==='connected';
        $rows[]=['service'=>$service,'name'=>$name,'state'=>$state,'configured'=>$configured,'complete'=>$complete,
            'start_path'=>'/write/connections/'.$service.'/start','review_path'=>'/write/connections#'.$service];
    }
    return $rows;
}
function activation_dispatch(string $path): bool {
    if($path!=='/write/activation')return false;
    require_auth();private_response_headers();journeys_method(['GET','HEAD']);
    $user=current_user();$owner=(int)(comm_config()['owner']??0);
    if($owner<1||!$user||(int)$user['id']!==$owner){http_response_code(403);echo 'Owner access required.';return true;}
    if(($_SERVER['REQUEST_METHOD']??'GET')==='HEAD')return true;
    $facts=activation_local_facts();$rows=activation_assess($facts);$connections=activation_connection_rows(activation_connection_inventory());$oauth=activation_oauth_rows($owner);
    $inventory=null;
    try {
        $inventory=reconciliation_stream_inventory(reconciliation_items(),reconciliation_issue_links(),array_column($rows,'issue'));
    }catch(Throwable){/* A malformed or unavailable register is not a successful reconciliation. */}
    render_write('activation',['writeTitle'=>'Activation & launch readiness','activationRows'=>$rows,
        'activationObservedAt'=>$facts['observed_at'],'activationWorker'=>$facts['delivery_worker'],
        'activationConnections'=>$connections,'activationOauthRows'=>$oauth,'activationWorkAreas'=>$inventory['total']??null,'activationStreamInventory'=>$inventory]);
    return true;
}
