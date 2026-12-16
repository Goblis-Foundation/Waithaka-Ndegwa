<?php
declare(strict_types=1);

function professional_focus_areas(): array {
 return [
  'social-entrepreneurship'=>['label'=>'Social Entrepreneurship','description'=>'Viable social enterprises, enterprise development, market access, impact investment and youth economic participation.'],
  'agribusiness'=>['label'=>'Agribusiness','description'=>'Regenerative agriculture, sustainable food systems, agricultural value chains and rural livelihoods.'],
  'infrastructure'=>['label'=>'Infrastructure','description'=>'Transport, logistics, water and the systems that connect communities, businesses and markets.'],
  'innovation'=>['label'=>'Innovation & Technology','description'=>'Responsible AI, digital transformation, practical technology and innovation that responds to real needs.'],
  'sustainability'=>['label'=>'Energy & Environmental Sustainability','description'=>'Renewable energy, climate action, environmental conservation and circular resource use.'],
  'travel'=>['label'=>'Travel & Culture','description'=>'Exploration, adventure, cultural exchange and learning from people, places and different perspectives.'],
 ];
}
function professional_profile_summary(): string {
 return 'Waithaka Ndegwa is a social entrepreneur, innovation strategist and ecosystem builder working towards commercially viable, socially useful and environmentally responsible enterprises. His interests span agribusiness, infrastructure, technology, clean energy, environmental sustainability, travel and culture.';
}
function professional_retired_story_material(mixed $value): bool {
 if(is_array($value)){foreach($value as$v)if(professional_retired_story_material($v))return true;return false;}
 if(!is_string($value)||$value==='')return false;
 $s=html_entity_decode(strip_tags($value),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $raw=html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8');
 return preg_match('~\\b(?:Bosco Boys|Salesians of Don Bosco|Riara University|Gakanga Primary School|Morrisson Primary School|Muhuri Muchiri High School|Christ the King High School|St\\. Pius X Seminary|Mjengo University|my educational journey|full high school education|entire high school education|My Journey, Purpose and an Invitation to Connect|studies in International Relations and Diplomacy)\\b~iu',$s)===1
  ||preg_match('~(?:^|/)early-learning(?:-[0-9]+w)?\\.webp(?:[?#"\\x27\\s]|$)~i',$raw)===1
  ||preg_match('~(?:^|[\\x22\\x27\\s=])(?:(?:https?:)?//(?:www\\.)?waithakandegwa\\.(?:com|co\\.ke)\\.?(?::[0-9]{1,5})?)?/resources(?:[/#?\\x22\\x27\\s>]|$)~i',$raw)===1;
}
function professional_intro_publication_blocked(array $fields, array $tags): bool {
 unset($fields['source_notes'], $fields['writer_note']);
 return professional_retired_story_material([$fields, $tags]);
}
function professional_intro_fields(string $body): array {
 return [
 'title'=>'Impact-Driven Inspiration: My Work, Passions and Purpose',
 'standfirst'=>'An introduction to the ideas behind my work in enterprise, agribusiness, infrastructure, technology, sustainability and travel—and an invitation to connect.',
 'content_html'=>$body,
 'seo_title'=>'Impact-Driven Inspiration: My Work, Passions and Purpose',
 'seo_description'=>'Explore Waithaka Ndegwa’s work and passions: social entrepreneurship, agribusiness, infrastructure, innovation, sustainability and travel.',
 'featured_image'=>'/assets/images/journey/speaking.webp',
 'featured_image_alt'=>'Waithaka Ndegwa speaking at an event',
 'featured_image_caption'=>'Sharing ideas and perspectives on practical change.',
 ];
}
