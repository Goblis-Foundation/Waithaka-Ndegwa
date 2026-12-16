<?php
declare(strict_types=1);

/**
 * Dated editorial notes for specific closed rounds. These only clarify the
 * archived page. No application link, eligibility, or closing time is changed.
 */
function opportunity_round_note(array $record, bool $closed, bool $preview): ?array {
    $fields=$record['fields']??[];
    if(!$closed||$preview||($record['kind']??null)!=='opportunity'
        ||empty($record['public_visible'])||($record['state']??null)!=='closed'
        ||!empty($fields['sponsored'])||!empty($fields['opens_at'])
        ||!empty($record['lifecycle']['revisions']))return null;
    $verified=$fields['verified_on']??null;
    $slug=$record['slug']??'';
    if($slug==='mastercard-foundation-scholars-alu-open'&&$verified==='2026-11-06'
        &&($fields['deadline_mode']??'')==='unknown'&&empty($fields['deadline'])&&empty($fields['deadline_date'])
        &&($fields['deadline_label']??'')==="Admissions currently open; confirm ALU's current application deadline"){
        return [
            'summary'=>'The Mastercard Foundation lists admissions at African Leadership University as closed. The January 2027 intake closed on 30 November 2026.',
            'closing'=>'30 November 2026 for the January 2027 intake',
            'detail'=>'ALU lists 5 January 2027 as the opening date for May admissions. Check scholarship availability separately with the Mastercard Foundation.',
            'sources'=>[
                'Scholarship status'=>'https://mastercardfdn.org/en/what-we-do/our-programs/mastercard-foundation-scholars-program/where-to-apply/african-leadership-university-alu/',
                'ALU intake dates'=>'https://www.alueducation.com/apply-now/',
            ],
        ];
    }
    if($slug==='mbzuai-graduate-scholarships-2027'&&$verified==='2026-11-05'
        &&($fields['deadline_mode']??'')==='fixed'
        &&($fields['deadline']??null)===strtotime('2026-12-15T17:00:00+04:00')){
        return [
            'summary'=>'The main MBZUAI graduate application window closed on 15 December 2026. MBZUAI lists later deadlines in three subject areas for the autumn 2027 intake.',
            'closing'=>'15 December 2026 for most programmes. See the separate dates above.',
            'detail'=>'The dates are 22 January 2027 for Computational Biology (MSc and PhD) and 28 February 2027 for the Master in Applied Artificial Intelligence and MSc in Human-Computer Interaction. Each deadline is 5 pm in Abu Dhabi, 4 pm in Kenya. Check funding for your degree separately.',
            'sources'=>[
                'MBZUAI master’s dates'=>'https://mbzuai.ac.ae/admissions/graduate-masters-admissions/',
                'MBZUAI doctoral dates'=>'https://mbzuai.ac.ae/admissions/graduate-phd-admissions',
            ],
        ];
    }
    return null;
}
