<?php
declare(strict_types=1);
require_once __DIR__.'/opportunity_countries.php';

/**
 * Private editorial research policy for African opportunities.
 * This drives research order and classification only; it is never a public ranking.
 */
function opportunity_research_applicant_forms(): array {
    return [
        'for-profit'=>'For-profit enterprise or startup',
        'non-profit'=>'Non-profit, NGO, CBO or civil-society organisation',
        'research'=>'Research institution, university or researcher',
        'individual'=>'Individual founder, professional, student or innovator',
        'public'=>'Public institution or local authority',
        'mixed'=>'More than one applicant form',
    ];
}

function opportunity_research_instruments(): array {
    return [
        'grant'=>'Grant / non-dilutive funding',
        'prize'=>'Prize / challenge award',
        'equity'=>'Equity investment',
        'debt'=>'Loan / debt finance',
        'guarantee'=>'Guarantee / risk-sharing facility',
        'repayable-grant'=>'Repayable grant',
        'blended'=>'Blended finance',
        'research-grant'=>'Research grant',
        'contract'=>'Commissioned research / procurement contract',
        'in-kind'=>'In-kind incubation, technical assistance or services',
        'scholarship'=>'Scholarship / study funding',
        'fellowship'=>'Fellowship / stipend',
    ];
}

function opportunity_research_themes(): array {
    return [
        'research-funding',
        'startup-capital',
        'sme-finance',
        'innovation-grants',
        'non-profit-grants',
        'civil-society-funding',
        'climate-finance',
        'agriculture-and-food',
        'technology-and-digital',
        'health',
        'education',
        'energy',
        'creative-economy',
        'women-and-youth',
        'social-enterprise',
        'competitions-and-prizes',
    ];
}

function opportunity_research_country_order(): array {
    $countries=opportunity_africa_countries();
    $order=array_keys($countries);
    usort($order, static function(string $a,string $b): int {
        if($a==='kenya')return -1;
        if($b==='kenya')return 1;
        $aa=opportunity_africa_countries()[$a]['name']??$a;
        $bb=opportunity_africa_countries()[$b]['name']??$b;
        return strcmp($aa,$bb);
    });
    return $order;
}

function opportunity_person_public_types(): array {
    return [
        'scholarship',
        'fellowship',
        'training',
        'competition',
        'conference',
        'accelerator',
        'research',
        'grant',
        'startup-capital',
        'call',
    ];
}

/**
 * Waithaka Ndegwa publishes opportunities only when a person can apply directly.
 * Organisation-only grants, procurement, institutional calls and entity-only finance
 * stay in the relevant grant/funding workflows and do not enter this public catalogue.
 */
function opportunity_person_related_entry(array $entry): bool {
    $forms=$entry['applicant_forms']??[];
    if(is_string($forms))$forms=array_values(array_filter(array_map('trim',preg_split('/[,;|]/',$forms)?:[])));
    if(!is_array($forms))return false;
    $forms=array_values(array_unique(array_map(static fn($v)=>strtolower(trim((string)$v)),$forms)));
    if(!in_array('individual',$forms,true))return false;
    $type=strtolower(trim((string)($entry['type']??'')));
    return in_array($type,opportunity_person_public_types(),true);
}

function opportunity_person_public_policy(): array {
    return [
        'rule'=>'A named individual, student, researcher, professional, founder, innovator, artist, applicant or participant must be able to apply directly.',
        'include'=>[
            'Scholarships and funded study',
            'Fellowships and stipends',
            'Individual research grants and researcher calls',
            'Competitions and prizes open to people or individual founders',
            'Training, exchanges, residencies and professional development',
            'Accelerators or startup programmes where an individual founder can apply',
            'Jobs, internships, placements and volunteering',
            'Other calls where a person is an eligible direct applicant',
        ],
        'exclude'=>[
            'Organisation-only grants',
            'NGO, university, company or public-institution-only funding',
            'Procurement and institutional tenders',
            'Entity-only debt, equity, guarantees or blended finance',
            'Calls where a person cannot submit an application directly',
        ],
    ];
}

function opportunity_research_policy(): array {
    return [
        'countries'=>opportunity_research_country_order(),
        'themes'=>opportunity_research_themes(),
        'applicant_forms'=>array_keys(opportunity_research_applicant_forms()),
        'instruments'=>array_keys(opportunity_research_instruments()),
        'public_person_policy'=>opportunity_person_public_policy(),
        'source_rules'=>[
            'Prefer the funder, government, university, multilateral, foundation or programme owner as the primary source.',
            'Record the exact eligible countries and applicant form instead of inferring from geography.',
            'Keep grants, prizes, debt, equity, guarantees, repayable grants and blended finance distinct.',
            'Keep rolling programmes active only while the official application route remains available.',
            'Record closing dates exactly; do not invent a cutoff time when the source gives only a date.',
            'Archive expired calls and retain them as research history instead of presenting them as open.',
        ],
    ];
}
