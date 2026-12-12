<?php
$nativeProjects=$dashboard['native_projects']??null;
$localProjects=$dashboard['local_projects']??null;
$projectFolder=static function():void{?><svg class="project-folder" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path stroke-linejoin="round" d="M3 6h7l2 3h9v11H3z"/></svg><?php };
?>
<section class="dashboard-projects" id="projects" aria-labelledby="dashboard-project-title">
<div class="dashboard-section-heading"><div><span class="writer-kicker">Continue your work</span><h2 id="dashboard-project-title">Projects</h2><p class="muted">Open your original ChatGPT projects or manage your local project plans. Neither replaces the other.</p></div><div class="dashboard-day-actions"><a class="wbtn" href="<?=url('/write/chatgpt#add-projects')?>">Add existing ChatGPT projects</a><a class="wbtn" href="<?=url('/write/projects')?>">Manage project plans</a></div></div>
<div class="dashboard-projects-grid">
<section class="executive-workspace-card" aria-label="Native ChatGPT projects">
<h3>ChatGPT projects<?=is_array($nativeProjects)?' · '.count($nativeProjects):''?></h3>
<p>Private saved shortcuts open the original projects under your existing ChatGPT account and subscription. This is not a live inventory of the ChatGPT sidebar.</p>
<?php if($nativeProjects===null):?><p role="status">Saved project directory unavailable. Open the original workspace or try again.</p><?php elseif(!$nativeProjects):?><p>No native project shortcuts have been saved yet. Add the original project addresses; do not create replacement projects.</p><?php else:?>
<?php $nativeList=static function(array $rows)use($projectFolder):void{?><ul class="project-list"><?php foreach($rows as$r):?><li><a href="<?=e($r['url'])?>" target="_blank" rel="noopener noreferrer"><?php $projectFolder();?><span><strong><?=e($r['title'])?></strong><small><?=e(portfolio_label($r))?><?=$r['workspace']!==''?' · '.e($r['workspace']):''?><?=$r['pinned']?' · Pinned':''?></small></span><span aria-hidden="true">↗</span></a></li><?php endforeach;?></ul><?php };$nativeList(array_slice($nativeProjects,0,6));?>
<?php if(count($nativeProjects)>6):?><details><summary>Show all <?=count($nativeProjects)?> saved ChatGPT projects</summary><?php $nativeList(array_slice($nativeProjects,6));?></details><?php endif;?>
<?php endif;?>
<p><a href="<?=url('/write/chatgpt')?>">Search, pin and organise project shortcuts</a> · <a href="https://chatgpt.com/" target="_blank" rel="noopener noreferrer">Open ChatGPT ↗</a></p>
</section>
<section class="executive-workspace-card" aria-label="Local executive projects">
<h3>Executive project plans<?=is_array($localProjects)?' · '.count($localProjects):''?></h3><p>Retained project plans, milestones and deadlines in this workspace. Current projects appear before completed or cancelled records.</p>
<?php if($localProjects===null):?><p role="status">Saved project plans unavailable. Review the private project register.</p><?php elseif(!$localProjects):?><p>No local projects have been saved.</p><?php else:?>
<?php $localList=static function(array $rows)use($projectFolder):void{?><ul class="project-list"><?php foreach($rows as$r):?><li><a href="<?=url('/write/projects?id='.$r['id'])?>"><?php $projectFolder();?><span><strong><?=e($r['title'])?></strong><small><?=e(portfolio_label($r).' · '.str_replace('_',' ',$r['state']))?><?=$r['due']!==''?' · '.e($r['due']):''?></small></span><span aria-hidden="true">→</span></a></li><?php endforeach;?></ul><?php };$localList(array_slice($localProjects,0,6));?>
<?php if(count($localProjects)>6):?><details><summary>Show all <?=count($localProjects)?> retained project plans</summary><?php $localList(array_slice($localProjects,6));?></details><?php endif;?>
<?php endif;?>
<p><a href="<?=url('/write/projects')?>">Open project register</a></p>
</section>
</div></section>
