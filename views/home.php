<section class="home-hero">
  <div class="container home-hero-grid">
    <div class="home-hero-copy" data-reveal>
      <span class="eyebrow">A personal journey. An African ambition.</span>
      <h1>Waithaka<br>Ndegwa</h1>
      <p class="hero-lead">On the frontlines of social change in Africa, building practical solutions to some of the world’s most pressing social, economic, and environmental challenges.</p>
      <p class="hero-note">I am a social entrepreneur, innovation strategist and ecosystem builder. I write about what I am learning, what has failed, and the practical work of turning ideas into enterprises.</p>
      <div class="button-row"><a class="button button-primary" href="<?=url('/my-thoughts')?>">Read My Thoughts</a><a class="button button-secondary" href="#goals-2030">My 2030 goals</a></div>
    </div>
    <div class="home-hero-media" data-reveal>
      <figure class="hero-main-image"><img <?=responsive_image_attrs(asset('images/journey/speaking.webp'),'(max-width: 380px) calc(100vw - 67px), (max-width: 560px) calc(100vw - 82px), (max-width: 820px) calc(100vw - 122px), (max-width: 1050px) 330px, 480px')?> alt="Waithaka Ndegwa speaking at an event" fetchpriority="high" decoding="async"></figure>
      <figure class="hero-secondary-image"><img <?=responsive_image_attrs(asset('images/journey/farm-cassava.webp'),'(max-width: 560px) calc(43vw - 20px), (max-width: 820px) calc(42vw - 28px), 250px')?> alt="Working with harvested cassava on a farm" loading="lazy" fetchpriority="low" decoding="async"></figure>
      <div class="hero-location"><span>Roots</span><strong>Gakanga & Charity · Endarasha, Kenya</strong><small>At the foot of the Nyandarua Mountains, looking towards Mount Kenya.</small></div>
    </div>
  </div>
</section>


<section class="section surface personal-home-story"><div class="container personal-story-grid"><div><span class="eyebrow">The person behind the work</span><h2>Not a straight line.<br>Still moving forward.</h2></div><div class="personal-story-copy"><p>Born in Nyeri Town, raised around Gakanga and Charity in Endarasha, and later supported through Bosco Boys Nairobi by the Salesians of Don Bosco, who paid for my full high school education, I have learned how much a timely opportunity can change a life.</p><p>I have also failed in business. Late salaries, delays in paying suppliers, difficult financing and unpaid invoices have taught me lessons I now bring to a leaner, more deliberate startup journey. I want to share that learning with readers as we widen access to incubation and markets.</p><a class="text-link" href="<?=url('/about')?>">Read my story, lessons and commitments →</a></div></div></section>

<section class="section personal-home-purpose"><div class="container personal-story-grid"><div><span class="eyebrow">Why this matters to me</span><h2>A meaningful life,<br>shared with others.</h2></div><div class="personal-story-copy"><p>I believe a fulfilling life is connected to the well-being of people and nature. The opportunities others helped me find have shaped a responsibility to create possibilities for others, too.</p><p>My Thoughts is where I share that journey honestly: personal experience, practical ideas, difficult lessons and questions worth exploring together. You do not need to have all the answers to take a useful next step.</p><div class="button-row"><a class="text-link" href="<?=url('/about#personal-values')?>">Read the values behind the work →</a><a class="text-link" href="<?=url('/explore')?>">Choose your next step →</a></div></div></div></section>

<section class="section experience-explore"><div class="container"><span class="eyebrow">Choose your starting point</span><h2>Find the part of the journey that speaks to you.</h2><div class="experience-grid">
<?php foreach([['/my-thoughts','Read My Thoughts','Personal reflections on enterprise, work, places and the lessons that change a point of view.'],['/opportunities','Find an opportunity','Scholarships, fellowships, individual grants, training, competitions and other opportunities people can apply for directly.'],['/startup-journeys','Follow a venture','Read the experiments, decisions and evidence behind a venture as its journey is published.'],['/start-here','Find your starting point','Explore practical resources, founder stories and ways to take part in the learning.'],['/#goals-2030','Explore Goal 2030','Discover my commitments to incubating sustainable social enterprises and widening access to markets across Africa.'],['/contact','Connect with me','Share an idea, ask a question or explore ways to collaborate on practical solutions and meaningful change.']] as $item):?><a class="experience-card" href="<?=url($item[0])?>"><h3><?=e($item[1])?> →</h3><p><?=e($item[2])?></p></a><?php endforeach;?></div></div></section>
<section class="section home-opportunities" aria-labelledby="home-opportunities-title"><div class="container">
  <div class="home-opportunities-head"><div><span class="eyebrow">Opportunities for people</span><h2 id="home-opportunities-title">Useful openings, checked for individual applicants.</h2><p>Scholarships, fellowships, individual research funding, training, competitions, founder programmes and other calls where a person can apply directly. Organisation-only grants stay outside this personal opportunity directory.</p></div><a class="button button-primary" href="<?=url('/opportunities')?>">Explore opportunities</a></div>
  <nav class="home-opportunity-paths" aria-label="Browse opportunity types">
    <a href="<?=url('/opportunities?type=scholarship')?>"><strong>Scholarships</strong><span>Funded study and academic routes</span></a>
    <a href="<?=url('/opportunities?type=fellowship')?>"><strong>Fellowships</strong><span>Professional, academic and leadership programmes</span></a>
    <a href="<?=url('/opportunities?type=research')?>"><strong>Research</strong><span>Calls and grants open to individual researchers</span></a>
    <a href="<?=url('/opportunities?type=training')?>"><strong>Training</strong><span>Skills, exchanges and structured learning</span></a>
  </nav>
  <?php if(!empty($homeOpportunities)):?><div class="home-opportunity-current"><div class="home-opportunity-current-head"><span class="eyebrow">Current now</span><a class="text-link" href="<?=url('/opportunities?browse=all')?>">View full directory →</a></div><div class="home-opportunity-grid">
  <?php foreach($homeOpportunities as$r):$of=$r['public']['fields'];?><article class="home-opportunity-card">
    <div class="home-opportunity-meta"><span><?=e(desk_types()[$of['type']]??'Opportunity')?></span><span><?=e(ol_status(ol_public_record($r)))?></span></div>
    <h3><a href="<?=e(url(desk_path($r)))?>"><?=e($of['title'])?></a></h3>
    <p><?=e($of['summary'])?></p>
    <div class="home-opportunity-foot"><span><?=e($of['organisation'])?></span><strong><?php if(!empty($of['deadline_label'])):?><?=e($of['deadline_label'])?><?php elseif(!empty($of['deadline'])):?>Closes <?=e((new DateTimeImmutable('@'.$of['deadline']))->setTimezone(new DateTimeZone($of['timezone']))->format('j M Y'))?><?php elseif(($of['deadline_mode']??'')==='rolling'):?>Rolling<?php else:?>Check current deadline<?php endif;?></strong></div>
  </article><?php endforeach;?></div></div><?php endif;?>
</div></section>

<?php include __DIR__.'/impact_summary.php'; ?>
<section class="regional-lens">
  <div class="container regional-lens-grid" data-reveal>
    <div><span class="eyebrow">An African starting point</span><h2>Rooted in Kenya. Looking outward without losing the ground beneath the argument.</h2></div>
    <div><p>Many of the questions I care about cross borders: food systems, enterprise, infrastructure, energy, trade, tourism, technology and how opportunity moves. I follow those connections across East Africa and the rest of Africa, then compare them with what I encounter in Europe, the United Kingdom, North America, South America, Asia and elsewhere when the comparison helps rather than distracts.</p><div class="region-chips"><span>Kenya</span><span>East Africa</span><span>Africa</span><span>Europe</span><span>United Kingdom</span><span>North America</span><span>South America</span><span>Asia</span><span>Elsewhere</span></div></div>
  </div>
</section>

<section class="section surface"><div class="container benchmark-focus"><div><span class="eyebrow">A practical starting point</span><h2>Turn an assumption into a useful conversation.</h2><p>The problem interview worksheet helps you prepare questions, record observations and separate what you heard from what you assumed.</p><a class="button button-primary" href="<?=url('/resources/problem-interview-worksheet')?>">Use the problem interview worksheet</a></div><aside><span class="eyebrow">Blank working tool</span><h3>Read online or download editable text.</h3><p>Use your own evidence. The worksheet is a guide to inquiry, not proof of demand or a promise of success.</p><a class="text-link" href="<?=url('/resources')?>">Explore all practical resources →</a></aside></div></section>
<section class="section"><div class="container benchmark-subscribe"><span class="eyebrow">Stay connected</span><h2>Follow new thinking and practical lessons.</h2><p>Choose the subjects you want to follow. Confirm your email, manage your preferences and unsubscribe whenever you wish.</p><div class="button-row"><a class="button button-primary" href="<?=url('/newsletter')?>" data-analytics-event="newsletter_signup_open" data-content-id="homepage">Choose email updates</a><a class="text-link" href="<?=url('/feed.xml')?>">Follow by RSS →</a></div></div></section>
