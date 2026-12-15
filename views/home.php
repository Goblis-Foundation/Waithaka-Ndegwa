<section class="home-hero">
  <div class="container home-hero-grid">
    <div class="home-hero-copy" data-reveal>
      <span class="eyebrow">Social entrepreneur · Innovation strategist</span>
      <h1>Waithaka<br>Ndegwa</h1>
      <p class="hero-lead">Building sustainable enterprises and widening access to opportunity in Africa.</p>
      <p class="hero-note">Read my experiences and ideas, find opportunities for individuals, and follow the work of turning ideas into practical solutions.</p>
      <div class="button-row"><a class="button button-primary" href="<?=url('/my-thoughts')?>">Read My Thoughts</a><a class="button button-secondary" href="<?=url('/opportunities')?>">Find opportunities</a></div>
      <p><a class="text-link" href="#goals-2030">Explore Goal 2030 →</a></p>
    </div>
    <div class="home-hero-media" data-reveal>
      <figure class="hero-main-image"><img <?=responsive_image_attrs(asset('images/journey/speaking.webp'),'(max-width: 380px) calc(100vw - 67px), (max-width: 560px) calc(100vw - 82px), (max-width: 820px) calc(100vw - 122px), (max-width: 1050px) 330px, 480px')?> alt="Waithaka Ndegwa speaking at an event" fetchpriority="high" decoding="async"></figure>
      <figure class="hero-secondary-image"><img <?=responsive_image_attrs(asset('images/journey/farm-cassava.webp'),'(max-width: 560px) calc(43vw - 20px), (max-width: 820px) calc(42vw - 28px), 250px')?> alt="Working with harvested cassava on a farm" loading="lazy" fetchpriority="low" decoding="async"></figure>
      <div class="hero-location"><span>Roots</span><strong>Gakanga & Charity · Endarasha, Kenya</strong><small>At the foot of the Nyandarua Mountains, looking towards Mount Kenya.</small></div>
    </div>
  </div>
</section>


<?php include __DIR__.'/partials_professional_focus.php'; ?>
<section class="section experience-explore"><div class="container"><span class="eyebrow">Start with what you need</span><h2>Find your next step</h2><div class="experience-grid">
<?php foreach([['/my-thoughts','Read My Thoughts','Personal reflections on enterprise, work, places and the lessons that change a point of view.'],['/opportunities','Find an opportunity','Scholarships, fellowships, individual grants, training, competitions and other opportunities people can apply for directly.'],['/startup-journeys','Find inspiration in startup stories','Read personal experiences, setbacks, decisions and lessons behind real enterprise journeys.'],['/founders','Read founder stories','Discover personal accounts of courage, setbacks, resilience and enterprise.'],['/#goals-2030','Explore Goal 2030','Follow the independently reported incubation and market access commitments of Ubunifu Institute and AfriTrace.'],['/contact','Connect with me','Share an idea, ask a question or explore ways to collaborate on practical solutions and meaningful change.']] as $item):?><a class="experience-card" href="<?=url($item[0])?>"><h3><?=e($item[1])?> →</h3><p><?=e($item[2])?></p></a><?php endforeach;?></div></div></section>
<section class="section home-opportunities" aria-labelledby="home-opportunities-title"><div class="container">
  <div class="home-opportunities-head"><div><span class="eyebrow">Opportunities for people</span><h2 id="home-opportunities-title">Find opportunities for individuals</h2><p>Find scholarships, fellowships, research funding, training and other calls open to individuals. Check each opportunity's eligibility and deadline before applying.</p></div><a class="button button-primary" href="<?=url('/opportunities')?>">Browse all opportunities</a></div>
  <nav class="home-opportunity-paths" aria-label="Browse opportunity types">
    <a href="<?=url('/opportunities?type=scholarship')?>"><strong>Scholarships</strong><span>Funded study and academic routes</span></a>
    <a href="<?=url('/opportunities?type=fellowship')?>"><strong>Fellowships</strong><span>Professional, academic and leadership programmes</span></a>
    <a href="<?=url('/opportunities?type=research')?>"><strong>Research</strong><span>Calls and grants open to individual researchers</span></a>
    <a href="<?=url('/opportunities?type=training')?>"><strong>Training</strong><span>Skills, exchanges and structured learning</span></a>
  </nav>
  <?php if(!empty($homeOpportunities)):?><div class="home-opportunity-current"><div class="home-opportunity-current-head"><span class="eyebrow">Current listings</span><a class="text-link" href="<?=url('/opportunities')?>">All current listings →</a></div><div class="home-opportunity-grid">
  <?php foreach($homeOpportunities as$r):$of=$r['public']['fields'];?><article class="home-opportunity-card">
    <div class="home-opportunity-meta"><span><?=e(opportunity_public_category_label($of['type']??null))?></span><span><?=e(ol_status(ol_public_record($r)))?></span></div>
    <h3><a href="<?=e(url(desk_path($r)))?>"><?=e($of['title'])?></a></h3>
    <p><?=e($of['summary'])?></p>
    <div class="home-opportunity-foot"><span><?=e($of['organisation'])?></span><strong><?php if(!empty($of['deadline_label'])):?><?=e($of['deadline_label'])?><?php elseif(!empty($of['deadline'])):?>Closes <?=e((new DateTimeImmutable('@'.$of['deadline']))->setTimezone(new DateTimeZone($of['timezone']))->format('j M Y'))?><?php elseif(($of['deadline_mode']??'')==='rolling'):?>Rolling<?php else:?>Check current deadline<?php endif;?></strong></div>
  </article><?php endforeach;?></div></div><?php endif;?>
</div></section>

<?php include __DIR__.'/impact_summary.php'; ?>
<section class="section surface personal-home-story" aria-labelledby="home-story-title"><div class="container personal-story-grid"><div><span class="eyebrow">About me</span><h2 id="home-story-title">A life shaped by opportunity.</h2></div><div class="personal-story-copy"><p>Growing up in Endarasha taught me the importance of livelihoods, opportunity and the environment. Building businesses, including experiencing failure, reinforced the importance of evidence, responsibility and resilience.</p><p>My work brings those lessons into social entrepreneurship, innovation and enterprise development, rooted in Kenya and connected to the wider world.</p><div class="button-row"><a class="text-link" href="<?=url('/about')?>">Read my story and lessons →</a><a class="text-link" href="<?=url('/about#personal-values')?>">Explore my values →</a></div></div></div></section>


<section class="section personal-home-purpose"><div class="container personal-story-grid"><div><span class="eyebrow">Why this matters to me</span><h2>A meaningful life,<br>shared with others.</h2></div><div class="personal-story-copy"><p>I believe a fulfilling life is connected to the well-being of people and nature. The opportunities others helped me find have shaped a responsibility to create possibilities for others, too.</p><p>My Thoughts is where I share that journey honestly: personal experience, practical ideas, difficult lessons and questions worth exploring together. You do not need to have all the answers to take a useful next step.</p><div class="button-row"><a class="text-link" href="<?=url('/about#personal-values')?>">Read the values behind the work →</a><a class="text-link" href="<?=url('/explore')?>">Browse all sections →</a></div></div></div></section>

<section class="section surface"><div class="container benchmark-focus"><div><span class="eyebrow">Inspiration from experience</span><h2>Every venture has a story.</h2><p>I share the questions, difficult decisions and lessons behind enterprise journeys to encourage others, not to run an incubation programme here.</p><a class="button button-primary" href="<?=url('/startup-journeys')?>">Explore Startup Journeys</a></div><aside><span class="eyebrow">Enterprise support</span><h3>Develop your own idea with Ubunifu.</h3><p>Structured learning, resources, incubation and enterprise development belong to Ubunifu Institute.</p><a class="text-link" href="https://www.ubunifuinstitute.com/">Visit Ubunifu Institute →</a></aside></div></section>
<section class="section"><div class="container benchmark-subscribe"><span class="eyebrow">Stay connected</span><h2>Follow new thinking and practical lessons.</h2><p>Choose the subjects you want to follow. Confirm your email, manage your preferences and unsubscribe whenever you wish.</p><div class="button-row"><a class="button button-primary" href="<?=url('/newsletter')?>" data-analytics-event="newsletter_signup_open" data-content-id="homepage">Choose email updates</a><a class="text-link" href="<?=url('/feed.xml')?>">Follow by RSS →</a></div></div></section>
