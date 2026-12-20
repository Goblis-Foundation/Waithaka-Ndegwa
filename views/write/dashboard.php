<?php
$dashCanCommunicate=$dashboard['can_communicate'];$dashDevices=$dashboard['devices'];$dashOpen=$dashboard['open'];$dashOverdue=$dashboard['overdue'];
$todayZone=comm_zone($dashboard['timezone']);$today=(new DateTimeImmutable('@'.(int)$dashboard['observed_at']))->setTimezone($todayZone);
$metrics=[
 ['Open commitments',$dashboard['commitments_open'],'/write/followups','Retained obligations'],
 ['Due or overdue',$dashboard['commitments_due'],'/write/followups','Due within 3 days, including overdue'],
 ['Active projects',$dashboard['projects_active'],'/write/projects','Projects marked active'],
 ['Documents to review',$dashboard['documents_review'],'/write/documents','Unarchived sources awaiting review'],
];
$groups=[
 ['AI & capture','Work in your original projects or capture and review new information.',[
  ['/write/chatgpt','ChatGPT workspace','Original projects, native AI and the private connection'],
  ['/write/documents','Document inbox','Upload and interpret documents, images and source evidence'],
  ['/write/program#program-intake','Program from document','Review a schedule from a document or direct photo'],
  ['/write/voice','Voice capture','Record, transcribe and organise your own notes'],
  ['/write/notes','Notes & reports','Prepare reviewed records and reports'],
  ['/write/studio','AI studio','Develop ideas and prepare drafts'],
 ]],
 ['Projects & organisations','Work across organisations without mixing source records.',[
  ['/write/portfolio','Executive portfolio','Personal and institutional contexts'],
  ['/write/projects','Projects & milestones','Dependencies, actions and progress'],
  ['/write/followups','Commitments & deadlines','Follow through on retained obligations'],
  ['/write/program/recurring','Recurring activities','Review and maintain scheduled work'],
  ['/write/foundation-access','Foundation access','Institutional access and reconciliation'],
  ['/write/impact','Goal 2030 reporting','Approved evidence and source status'],
 ]],
 ['Meetings & communication','Prepare meetings, manage bookings and review communications.',[
  ['/write/meetings','Meetings & booking','Google Meet, Zoom, Teams and Webex'],
  ['/write/meetings/workbench','Meeting workbench','Review minutes, decisions and agreed actions'],
  ['/write/program','Daily & weekly program','Calendar, activities and reminders'],
  ['/write/booking-mailboxes','Booking identities','Review organisation-specific booking configuration'],
  ['/write/communication/mail','Email and meetings','Read linked inboxes and check calendars'],
  ['/write/communication?tab=inbox','Communication Centre','Review enquiries and next steps'],
  ['/write/correspondence','Email & response log','Retained correspondence and delivery evidence'],
 ]],
 ['Publishing & opportunities','Manage public content in separate workspaces.',[
  ['/write/articles','Article library','Search, edit, schedule and review published writing'],
  ['/write/media-centre','Media centre','Social accounts and publishing activity'],
  ['/write/publishing','Social publishing','Review scheduled posts and delivery'],
  ['/write/newsletter','Newsletters','Review editions and subscriber communications'],
  ['/write/editorial','Resources & evidence','Learning materials and source evidence'],
  ['/write/desk','Publishing desk','Partner features and commercial briefs'],
 ]],
 ['Connections & continuity','Review provider access, recovery and the system itself.',[
  ['/write/connections','Integrations','Connection inventory and capability boundaries'],
  ['/write/google','Google workspace','Connected Google capabilities'],
  ['/write/microsoft','Microsoft 365','Connected Outlook and Microsoft capabilities'],
  ['/write/continuity','Independent access & recovery','Continue in original workspaces during downtime'],
  ['/write/app','App & notifications','Review devices and reminder preferences'],
  ['/write/security','Account security','Devices, sign-in and passkeys'],
 ]],
];
if(!$dashCanCommunicate)$groups[2][2]=array_values(array_filter($groups[2][2],static fn($r)=>!in_array($r[0],['/write/communication/mail','/write/communication?tab=inbox','/write/correspondence','/write/booking-mailboxes'],true)));
if($dashboard['is_owner']){
 $groups[1][2][]=['/write/jobs','Jobs & commercial documents','Rate cards, quotations, invoices, payment receipts and reviewed supplier profiles'];
 $groups[1][2][]=['/write/finance','Financial planning','Review monthly budgets, cash observations and source evidence by context and currency'];
 $groups[1][2][]=['/write/finance?overview=1','Financial overview & forecast','Compare entities by currency, review monthly history and run rolling budget scenarios'];
 $groups[2][2][]=['/write/travel','Travel & journeys','Private air, water and land itineraries and reviewed programme handoff'];
 $groups[3][2][]=['/write/letters','Letters Centre','Private correspondence folders, monthly references, AI drafting and optional signatures'];
 $groups[3][2][]=['/write/speeches','Speeches Centre','Ideas, speech manuscripts, fact and rights review, branded outputs'];
 $groups[3][2][]=['/write/live-studio','Live & field studio','Interview and broadcast preparation, local capture and reviewed destinations'];
 array_unshift($groups[0][2],['/write/knowledge','Knowledge & search','Find original records across authorised private contexts'],['/write/action-inbox','Reviewed action inbox','Review source evidence, prepare local actions and retain exact execution receipts'],['/write/relationships','Relationships Centre','People, organisations and linked correspondence or projects'],['/write/agreements','Agreements & obligations','Reviewed contracts, notices and source-linked commitments'],['/write/document-library','Document library','Classifications, folders, version chains, comparisons and retention reviews'],['/write/ai','AI Operations Centre','Choose a provider; review projects and selected source text']);
 $groups[3][2][]=['/write/desk/reviews','Opportunities','Review individual opportunities, source status and deadlines'];
 $groups[3][2][]=['/write/seo-checks','SEO & search visibility','Public metadata, indexing and editorial review'];
 $groups[3][2][]=['/write/applications','Personal applications','Track submission and outcome evidence'];
 $groups[4][2][]=['/write/activation','Launch readiness','Review unresolved provider and deployment gates'];
 $groups[4][2][]=['/write/reconciliation','Implementation register','Retain all tracked workstreams'];
}
?>
<main class="write-main writer-dashboard dashboard-home executive-home">
  <div class="writer-head dashboard-heading"><div><span class="writer-kicker">Executive operations</span><h1>My day</h1><p class="muted">Plan, capture, decide and follow through across your workspaces.</p><span class="admin-day-label"><?=e($today->format('l, j F Y'))?> · <?=e($dashboard['timezone'])?></span></div><div class="dashboard-day-actions"><a class="wbtn primary" href="<?=url('/write/program')?>">Plan an activity</a><a class="wbtn" href="<?=url('/write/chatgpt')?>">ChatGPT workspace</a><a class="wbtn" href="<?=url('/write/projects')?>">Projects</a><a class="wbtn" href="<?=url('/write/documents')?>">Documents & photos</a><a class="wbtn" href="<?=url('/write/voice')?>">Capture voice</a></div></div>
  <?php foreach(flashes()as$f):?><div class="notice <?=$f['type']==='error'?'error':''?>"><?=e($f['message'])?></div><?php endforeach;?>
  <nav class="dashboard-jump" data-page-outline aria-label="Dashboard sections"><a href="#day">Today</a><a href="#attention">Needs attention</a><a href="#projects">Projects</a><a href="#workspaces">Workspaces</a><a href="#library">Publishing</a></nav>
  <section class="admin-dashboard-metrics executive-metrics" aria-label="Executive work overview">
    <?php foreach($metrics as[$label,$value,$href,$description]):?><a class="admin-dashboard-metric" href="<?=url($href)?>"><span><?=e($label)?></span><strong><?=$value===null?'—':number_format($value)?></strong><small><?=e($value===null?'Saved count unavailable':$description)?></small></a><?php endforeach;?>
  </section>
  <div class="dashboard-day-grid" id="day">
    <section class="dashboard-today" aria-labelledby="today-title">
      <div class="dashboard-section-heading"><div><span class="writer-kicker">Daily schedule</span><h2 id="today-title">Today's activities</h2><p class="muted"><?=e($dashboard['timezone'])?> · Saved program and connected-calendar snapshot</p></div><a class="wbtn" href="<?=url('/write/program')?>">Full program</a></div>
      <?php $agenda=$dashboard['agenda_counts']??null;$dayZone=comm_zone($dashboard['timezone']);$dayNow=(int)($dashboard['observed_at']??time());$dayDate=(new DateTimeImmutable('@'.$dayNow))->setTimezone($dayZone)->format('Y-m-d'); ?>
      <?php if($agenda!==null):?><div class="dashboard-day-counts"><?php foreach(['now'=>'In progress','upcoming'=>'Upcoming','earlier'=>'Earlier unfinished']as$k=>$label):?><div><strong><?=intval($agenda[$k]??0)?></strong><span><?=e($label)?></span></div><?php endforeach;?></div><?php endif;?>
      <?php if($dashboard['activities']===null):?><p>Today's activities could not be loaded. Open the program to review.</p><?php elseif(!$dashboard['activities']):?><p>No active activities in your saved plan for today. Add a commitment or refresh your connected calendars.</p><?php else:?>
      <ol class="dashboard-agenda dashboard-day-timeline"><?php foreach($dashboard['activities']as$activity):$phase=$activity['phase']??($activity['end']<=$dayNow?'earlier':($activity['start']<=$dayNow?'now':'upcoming'));$fromTime=(new DateTimeImmutable('@'.$activity['start']))->setTimezone($dayZone);$toTime=(new DateTimeImmutable('@'.$activity['end']))->setTimezone($dayZone);$source=$activity['source']??'program';$target=$source==='program'&&!empty($activity['id'])?'/write/program?date='.$dayDate.'&edit='.$activity['id']:($source==='booking'&&!empty($activity['id'])?'/write/booking-review?id='.$activity['id']:'/write/program?date='.$dayDate);?><li data-phase="<?=e($phase)?>"><time><?=e($fromTime->format('H:i'))?><small><?=e($toTime->format($toTime->format('Y-m-d')===$dayDate?'H:i':'D j H:i'))?></small></time><div><span class="dashboard-agenda-phase"><?=e(['now'=>'In progress','upcoming'=>'Upcoming','earlier'=>'Earlier today'][$phase]??'Review')?></span><strong><?=e($activity['title'])?></strong><small><?=e($source)?><?=!empty($activity['stale'])?' · refresh needed':''?><?=!empty($activity['location'])?' · '.e($activity['location']):''?></small></div><div class="dashboard-agenda-actions"><?php if(!empty($activity['join'])&&!empty($activity['status'])&&in_array($activity['status'],['confirmed','planned'],true)&&empty($activity['stale'])&&preg_match('~^https://~i',(string)$activity['join'])):?><a href="<?=e($activity['join'])?>" target="_blank" rel="noopener noreferrer">Join<span class="sr-only"> <?=e($activity['title'])?></span></a><?php endif;?><a href="<?=url($target)?>">Review<span class="sr-only"> <?=e($activity['title'])?></span></a></div></li><?php endforeach;?></ol>
      <?php if(($dashboard['active_total']??0)>count($dashboard['activities'])):?><p><a href="<?=url('/write/program')?>">View all <?=intval($dashboard['active_total'])?> activities</a></p><?php endif;?><?php endif;?>
      <?php if(!empty($dashboard['completed'])):?><details class="dashboard-done"><summary>Completed or cancelled · <?=intval($dashboard['completed_total']??count($dashboard['completed']))?></summary><?php foreach($dashboard['completed']as$activity):?><p><?=e($activity['title'].' · '.$activity['status'])?></p><?php endforeach;?></details><?php endif;?>
      <?php $coverageRows=$dashboard['calendar_coverage']??[];$coverageZone=$dayZone;require __DIR__.'/calendar_coverage.php';?>
      <div class="dashboard-day-actions"><a class="wbtn" href="<?=url('/write/program#program-intake')?>">Interpret document or photo</a><a class="wbtn" href="<?=url('/write/program')?>">Refresh calendars / manage schedule</a></div>
      <p class="dashboard-footnote"><?=$dashboard['calendar_observed']?'Calendar last refreshed '.e((new DateTimeImmutable('@'.(int)$dashboard['calendar_observed']))->setTimezone($dayZone)->format('j M H:i T')):'Connected calendar freshness is unverified. Refresh from the daily program.'?><?=!empty($dashboard['calendar_incomplete'])?' · Some calendar results need review.':''?></p>
    </section>
    <aside class="dashboard-attention" id="attention" aria-labelledby="attention-title">
      <span class="writer-kicker">Keep things moving</span><h2 id="attention-title">Needs attention</h2>
      <a class="dashboard-task" href="<?=url('/write/followups')?>"><span><strong>Commitments &amp; deadlines</strong><small><?php if(!empty($dashboard['followup_checked'])):?>Last worker scan <?=e(gmdate('j M H:i',$dashboard['followup_checked']))?> UTC<?=($dashboard['followup_state']??'')!=='checked'?' · review coverage':''?>.<?php else:?>Worker scan not yet verified.<?php endif;?></small></span><b><?=$dashboard['followup_critical']===null?'—':intval($dashboard['followup_critical'])?></b></a>
      <div class="executive-deadlines"><h3>Next commitments</h3>
      <?php if($dashboard['commitment_queue']===null):?><p class="dashboard-footnote">Saved obligations could not be read.</p><?php elseif(!$dashboard['commitment_queue']):?><p class="dashboard-footnote">No open obligations in the retained register.</p><?php else:?><ol>
        <?php foreach($dashboard['commitment_queue']as$r):?><li><a href="<?=url('/write/followups?id='.$r['id'])?>"><strong><?=e($r['title'])?></strong><small><?=e(portfolio_label($r))?> · <?=e($r['due']!==''?$r['due'].' · '.$r['timezone']:'No due date')?></small><span class="executive-deadline-state" data-deadline="<?=e($r['deadline'])?>"><?=e(ucfirst($r['deadline']))?></span></a></li><?php endforeach;?>
      </ol><?php endif;?><a href="<?=url('/write/followups')?>">Review all commitments →</a></div>
      <?php if($dashCanCommunicate):?><a class="dashboard-task" href="<?=url('/write/communication?tab=inbox')?>"><span><strong>Open conversations</strong><small><?=$dashOverdue===null?'Saved count unavailable':($dashOverdue?intval($dashOverdue).' overdue follow-ups':'Review messages and next steps.')?></small></span><b><?=$dashOpen===null?'—':intval($dashOpen)?></b></a><?php endif;?>
      <a class="dashboard-task" href="<?=url('/write/program#planning-preferences')?>"><span><strong>Activity reminders</strong><small><?=($dashboard['reminder_sequence']??'paired')==='paired'?'20 and 10 minutes before · individual overrides retained':'Custom reminder sequence · review preferences'?></small></span><span class="dashboard-chip"><?=!empty($dashboard['reminder_enabled'])&&!empty($dashboard['worker_enabled'])&&!empty($dashboard['devices'])?'Configured':'Check setup'?></span></a>
      <a class="dashboard-task" href="<?=url('/write/app')?>"><span><strong>Device notifications</strong><small><?=$dashDevices===null?'Device inventory could not be loaded.':($dashDevices?'Review your devices and reminder preferences.':'Connect your phone or computer to receive reminders.')?></small></span><span class="dashboard-chip"><?=$dashDevices===null?'Unknown':($dashDevices?intval($dashDevices).' connected':'Set up')?></span></a>
      <?php if(!empty($dashboard['is_owner'])):
          $notices=$dashboard['booking_notices']??null;
          $senders=$dashboard['booking_senders']??null;
          $spend=$dashboard['ai_spend_attention']??null;?>
      <a class="dashboard-task" href="<?=url('/write/communication?tab=notices')?>">
        <span><strong>Booking notices</strong><small><?php if(!empty($dashboard['booking_unmatched'])):?>
          <?=intval($dashboard['booking_unmatched'])?> additional held records need a booking or sender check.
        <?php else:?><?= $notices===null?'Saved count unavailable. Open the review queue.':($notices===0?'No current notices waiting for you.':'Review held notices and record your decision.') ?><?php endif;?></small></span>
        <b><?= $notices===null?'—':number_format($notices) ?></b>
      </a>
      <?php if(!$senders||!$senders['enabled']||$senders['confirmed']<$senders['total']):?>
      <a class="dashboard-task" href="<?=url('/write/booking-mailboxes')?>">
        <span><strong>Organisation booking links</strong><small><?php if(!$senders):?>Saved sender checks unavailable.<?php else:?>
          <?=empty($senders['enabled'])?'Public booking is paused. ':''?><?=intval($senders['confirmed'])?> of <?=intval($senders['total'])?> senders confirmed locally. Review access before sharing links.
        <?php endif;?></small></span><span aria-hidden="true">→</span>
      </a>
      <?php endif;?>
      <a class="dashboard-task" href="<?=url('/write/ai?usage=1#ai-spending')?>"><span><strong>AI budget review</strong><small><?php if(!is_array($spend)):?>Saved budget observations unavailable.<?php elseif(!$spend['current_budgets']):?>No local budgets configured for the current UTC month.<?php elseif(!$spend['current_attention']):?>No warnings in retained current-month observations; actual provider spend is not verified.<?php else:?><?=intval($spend['reached'])?> at target · <?=intval($spend['warning'])?> warnings · <?=intval($spend['unknown'])?> unobserved · <?=intval($spend['stale'])?> stale (may overlap).<?php endif;?></small></span><b><?=!is_array($spend)?'—':(!$spend['current_budgets']?'—':intval($spend['current_attention']))?></b></a>
      <?php if(is_array($spend)&&($spend['previous_incomplete']+($spend['previous_invoice_attention']??0))>0):?><a class="dashboard-task" href="<?=url('/write/ai?usage=1&spend_month='.$spend['previous_month'].'#ai-spending')?>"><span><strong>Previous AI budget month</strong><small><?=e($spend['previous_month'])?> UTC · <?=intval($spend['previous_incomplete'])?> missing final observations · <?=intval($spend['previous_invoice_attention']??0)?> invoice comparisons needing review; not provider reconciliation.</small></span><b><?=intval($spend['previous_incomplete']+($spend['previous_invoice_attention']??0))?></b></a><?php endif;?>
      <?php endif;?>
      <?php if($dashboard['is_owner']):?><a class="dashboard-task" href="<?=url('/write/activation')?>"><span><strong>Launch readiness</strong><small>Provider permissions, delivery and acceptance tasks.</small></span><span aria-hidden="true">→</span></a><?php endif;?>
      <p class="dashboard-footnote">Counts describe retained records and saved worker observations, not live provider checks.</p>
    </aside>
  </div>
  <?php require __DIR__.'/dashboard_projects.php';?>
  <section class="executive-workspaces" id="workspaces" aria-labelledby="workspace-title">
    <div class="dashboard-section-heading"><div><span class="writer-kicker">Workspaces</span><h2 id="workspace-title">Workspaces and tools</h2><p class="muted">Go directly to the original module and authoritative record. No duplicated activity or article feed.</p></div><?php if($dashboard['is_owner']):?><a href="<?=url('/write/control-centre')?>">Full directory →</a><?php endif;?></div>
    <div class="executive-workspace-grid">
    <?php foreach($groups as[$label,$description,$links]):?><section class="executive-workspace-card" <?=$label==='Publishing & opportunities'?'id="library"':''?>><h3><?=e($label)?></h3><p><?=e($description)?></p><ul><?php foreach($links as[$href,$name,$detail]):?><li><a href="<?=url($href)?>"><span><strong><?=e($name)?></strong><small><?=e($detail)?></small></span><span aria-hidden="true">→</span></a></li><?php endforeach;?></ul></section><?php endforeach;?>
    </div>
  </section>
  <details class="dashboard-journeys"><summary>Website &amp; workspace · manage each visitor journey</summary><p>Public pages serve visitors. Reviews, personal information and delivery controls stay in the protected workspace.</p><div class="dashboard-destination-grid">
    <?php foreach(workspace_home_journeys(!empty($dashboard['is_owner']))as[$label,$public,$private,$flow]):?><article><h3><?=e($label)?></h3><small><?=e($flow)?></small><div><a href="<?=url($public)?>" target="_blank" rel="noopener noreferrer">View public page<span class="sr-only">: <?=e($label)?></span> ↗</a> · <a href="<?=url($private)?>">Manage<span class="sr-only"> <?=e($label)?></span> →</a></div></article><?php endforeach;?>
  </div><p><a class="wbtn" href="<?=url('/write/control-centre')?>">All workspaces →</a></p></details>
</main>
