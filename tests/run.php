<?php
declare(strict_types=1);

/** Repeatable, offline application tests. Each suite executes in its own process. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__.'/prepare.php';

function wk_test_help(): void
{
    echo <<<'HELP'
Usage:
  php tests/run.php --lint     PHP syntax and JavaScript syntax (requires Node.js).
  php tests/run.php --unit     Pure policy/runtime tests and offline AWS-plan tests; no database.
  php tests/run.php            All suites, including isolated DB and local HTTP tests.

Full local example, for the project's isolated MariaDB server:
  WK_TEST_ALLOW_WRITES=1 \
  WK_TEST_DB_HOST=127.0.0.1 WK_TEST_DB_PORT=3307 \
  WK_TEST_DB_USER=root WK_TEST_DB_PASS='' composer --no-plugins test

Use fixture credentials for a disposable server only. The account needs CREATE
DATABASE plus schema/table privileges. Each run creates fresh, explicitly named
waithaka_test_<run>_<suite>_test databases. Existing databases are never reused.
Databases are retained for inspection; this runner never drops them. GitHub CI
discards its entire MySQL service container after each job.

APP/DB/provider environment variables and app/config.php are not inherited by
test processes. Mail is disabled. HTTP uses the safe test router on its own
temporary loopback port, then terminates only the server it started.

CI runs PHP 8.3 and 8.4 against MySQL 8.4. Local MariaDB results establish local
compatibility only; they do not replace the MySQL CI matrix.

Dependency checks used by CI:
  composer validate --strict
  composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins
  composer check-platform-reqs
  composer audit --locked --no-interaction

HELP;
}

function wk_test_child_environment(): array
{
    $environment = [];
    // An allowlist, not a denylist, prevents inheriting production connection,
    // provider, Composer auth, AWS profile or automatic PHP-prepend variables.
    foreach (['PATH', 'SystemRoot', 'WINDIR', 'TEMP', 'TMP', 'TMPDIR', 'LANG', 'LC_ALL'] as $key) {
        $value = getenv($key);
        if ($value !== false) $environment[$key] = $value;
    }
    $environment['AWS_EC2_METADATA_DISABLED'] = 'true';
    return $environment;
}

function wk_test_stop_process(mixed &$process): void
{
    if (!is_resource($process)) return;
    $status = proc_get_status($process);
    if ($status['running']) {
        proc_terminate($process);
        $deadline = microtime(true) + 2;
        do {
            usleep(50000);
            $status = proc_get_status($process);
        } while ($status['running'] && microtime(true) < $deadline);
        if ($status['running']) proc_terminate($process, 9);
    }
    proc_close($process);
    $process = null;
}

function wk_test_process_command(array $command, array $environment): array
{
    // PHP proc_open omits empty environment values on the local PHP 8.3 build.
    // Restore only empty assignments through env(1); nonempty credentials always
    // stay in the environment and never appear in process arguments or logs.
    $empty = [];
    foreach ($environment as $key => $value) if ($value === '') $empty[] = $key.'=';
    return $empty ? array_merge(['/usr/bin/env'], $empty, $command) : $command;
}

function wk_test_process(array $command, array $environment, string $label, bool $quiet = false, int $timeout = 120): bool
{
    $output = tmpfile();
    if ($output === false) throw new RuntimeException('Cannot create a temporary process log.');
    $process = null;
    try {
        // Array arguments bypass the shell. Passwords travel only in the child environment.
        $process = proc_open(wk_test_process_command($command, $environment), [0 => ['file', '/dev/null', 'r'], 1 => $output, 2 => $output],
            $pipes, dirname(__DIR__), $environment, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start '.$label.'.');
        $deadline = microtime(true) + $timeout;
        do {
            $status = proc_get_status($process);
            if (!$status['running']) break;
            if (microtime(true) >= $deadline) {
                wk_test_stop_process($process);
                throw new RuntimeException($label.' exceeded its '.$timeout.' second timeout.');
            }
            usleep(50000);
        } while (true);
        $closed = proc_close($process);
        $process = null;
        $code = $status['exitcode'] >= 0 ? $status['exitcode'] : $closed;
        rewind($output);
        $text = (string)stream_get_contents($output);
        if (!$quiet || $code !== 0) {
            echo "\n[".($code === 0 ? 'PASS' : 'FAIL').'] '.$label."\n";
            if ($text !== '') echo rtrim($text)."\n";
        }
        return $code === 0;
    } finally {
        wk_test_stop_process($process);
        fclose($output);
    }
}

function wk_test_lint(array $environment): bool
{
    $root = dirname(__DIR__);
    $files = [$root.'/index.php'];
    foreach (['app', 'bin', 'deploy', 'install', 'tests', 'views', 'assets/js'] as $directory) {
        if (!is_dir($root.'/'.$directory)) continue;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isLink() || !$file->isFile()) continue;
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if ($relative === 'app/config.php' || preg_match('~(?:^|/)\.~', $relative)) continue;
            if (in_array($file->getExtension(), ['php', 'js'], true)) $files[] = $file->getPathname();
        }
    }
    sort($files, SORT_STRING);
    $counts = ['php' => 0, 'js' => 0];
    $passed = true;
    foreach ($files as $file) {
        $extension = pathinfo($file, PATHINFO_EXTENSION);
        $command = $extension === 'php' ? [PHP_BINARY, '-l', $file] : ['node', '--check', $file];
        $ok = wk_test_process($command, $environment, substr($file, strlen($root) + 1), true, 30);
        $passed = $ok && $passed;
        $counts[$extension]++;
    }
    echo ($passed ? 'PASS' : 'FAIL').': syntax checks for '.$counts['php'].' PHP files and '.$counts['js']." JavaScript files.\n";
    return $passed;
}

function wk_test_fixture_environment(array $base, string $configuration): array
{
    return array_merge($base, [
        'APP_CONFIG_FILE' => $configuration,
        'APP_ENV' => 'testing',
        'APP_READY' => '1',
        'APP_URL' => 'http://127.0.0.1',
        'APP_KEY' => 'local-test-key-not-for-production-use',
        'APP_TIMEZONE' => 'Africa/Nairobi',
        'APP_FORCE_CANONICAL' => '0',
        'APP_ALLOWED_HOSTS' => '127.0.0.1',
        'TRUSTED_PROXY_CIDRS' => '',
        'SESSION_DRIVER' => 'database',
        'MAIL_TRANSPORT' => 'disabled',
        'MAIL_FROM' => 'fixture@example.invalid',
        'MAIL_FROM_NAME' => 'Local test fixture',
        'MAIL_POSTAL_ADDRESS' => 'Synthetic test address',
        'MEDIA_DRIVER' => 'local',
    ]);
}

function wk_test_suite_environment(array $base, array $settings, string $name): array
{
    wk_test_assert_database_name($name);
    $dsn = 'mysql:host='.$settings['host'].';port='.$settings['port'].';dbname='.$name.';charset=utf8mb4';
    return array_merge($base, [
        'WK_TEST_ALLOW_WRITES' => '1',
        'WK_TEST_DB_HOST' => $settings['host'],
        'WK_TEST_DB_PORT' => (string)$settings['port'],
        'WK_TEST_DB_USER' => $settings['user'],
        'WK_TEST_DB_PASS' => $settings['pass'],
        'WK_TEST_DB_NAME' => $name,
        'DB_HOST' => $settings['host'],
        'DB_PORT' => (string)$settings['port'],
        'DB_DATABASE' => $name,
        'DB_USERNAME' => $settings['user'],
        'DB_PASSWORD' => $settings['pass'],
        'DB_SSL_CA' => '',
        'JOURNEYS_TEST_ALLOW_WRITES' => '1',
        'JOURNEYS_TEST_DSN' => $dsn,
        'JOURNEYS_TEST_USER' => $settings['user'],
        'JOURNEYS_TEST_PASSWORD' => $settings['pass'],
        'PUBLISHING_TEST_ALLOW_WRITES' => '1',
        'PUBLISHING_TEST_DSN' => $dsn,
        'PUBLISHING_TEST_USER' => $settings['user'],
        'PUBLISHING_TEST_PASSWORD' => $settings['pass'],
    ]);
}

function wk_test_http(array $environment, string $temporaryDirectory): array
{
    if (!extension_loaded('curl')) throw new RuntimeException('HTTP tests require the curl extension.');
    $socket = @stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
    if ($socket === false) throw new RuntimeException('Cannot reserve a temporary loopback port for HTTP tests.');
    $address = (string)stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int)substr(strrchr($address, ':'), 1);
    if ($port < 1) throw new RuntimeException('Could not select the HTTP test port.');
    $baseUrl = 'http://127.0.0.1:'.$port;
    $environment['APP_URL'] = $baseUrl;
    $environment['WK_TEST_BASE_URL'] = $baseUrl;
    $environment['TEST_BASE_URL'] = $baseUrl;
    $log = $temporaryDirectory.'/http-server.log';
    $process = null;
    try {
        $serverCommand = [PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', dirname(__DIR__), __DIR__.'/010_security_router.php'];
        $process = proc_open(wk_test_process_command($serverCommand, $environment),
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes, dirname(__DIR__), $environment, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start the isolated HTTP test server.');
        $deadline = microtime(true) + 15;
        $ready = false;
        do {
            if (!proc_get_status($process)['running']) break;
            // Verify our process actually bound the port before contacting it.
            $started = str_contains((string)@file_get_contents($log), 'Development Server ('.$baseUrl.') started');
            if ($started) {
                $handle = curl_init($baseUrl.'/healthz');
                curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT_MS => 500,
                    CURLOPT_CONNECTTIMEOUT_MS => 250, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '']);
                $body = curl_exec($handle);
                $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
                curl_close($handle);
                if ($status === 200 && $body === '{"ok":true}' && proc_get_status($process)['running']) {
                    $ready = true;
                    break;
                }
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        if (!$ready) throw new RuntimeException('The isolated HTTP test server did not become ready.');
        $results = ['passed' => 0, 'failures' => []];
        foreach (['010_security_http.php' => 'HTTP security and shared layouts',
                  'publishing_http_test.php' => 'HTTP publishing workflow',
                  'newsletter_http_test.php' => 'HTTP newsletter workflow',
                  'implementation_http_test.php' => 'HTTP media, operations and feedback',
                  'archive_http_test.php' => 'HTTP archive discovery and editorial privacy',
                  'editorial_http.php' => 'HTTP editorial publishing and evidence',
                  'reader_http_test.php' => 'HTTP reader preferences and follow-up',
                  'founder_story_http_test.php' => 'HTTP founder final-copy approval',
                  'planner_http_test.php' => 'HTTP daily program and remembered-device restoration',
                  'discovery_http_test.php' => 'HTTP search and discovery controls',
                  'growth_http_test.php' => 'HTTP Google tag coverage and campaigns'] as $file => $label) {
            if (wk_test_process([PHP_BINARY, __DIR__.'/'.$file], $environment, $label)) $results['passed']++;
            else $results['failures'][] = $label;
        }
        if ($results['failures']) echo substr((string)file_get_contents($log), -12000)."\n";
        return $results;
    } catch (Throwable $exception) {
        if (is_file($log)) fwrite(STDERR, substr((string)file_get_contents($log), -12000)."\n");
        throw $exception;
    } finally {
        // Never pkill or terminate a server owned by another test run.
        wk_test_stop_process($process);
        if (is_file($log)) unlink($log);
    }
}

$temporaryDirectory = null;
$configuration = null;
$exitCode = 1;
try {
    $arguments = array_slice($argv, 1);
    if (count($arguments) > 1 || ($arguments && !in_array($arguments[0], ['--help', '--unit', '--lint'], true))) {
        throw new RuntimeException('Unknown test option. Use php tests/run.php --help.');
    }
    $mode = $arguments[0] ?? 'all';
    if ($mode === '--help') {
        wk_test_help();
        exit(0);
    }
    if (PHP_VERSION_ID < 80300) throw new RuntimeException('These tests require PHP 8.3 or newer.');
    $environment = wk_test_child_environment();
    if ($mode === '--lint') {
        $exitCode = wk_test_lint($environment) ? 0 : 1;
    } else {
        $settings = $mode === 'all' ? wk_test_database_settings() : null;
        $runId = gmdate('Ymd_His').'_'.bin2hex(random_bytes(3));
        $temporaryDirectory = sys_get_temp_dir().'/waithaka-tests-'.$runId;
        if (!mkdir($temporaryDirectory, 0700)) throw new RuntimeException('Cannot create the test fixture directory.');
        $configuration = $temporaryDirectory.'/fixture-config.php';
        if (file_put_contents($configuration, "<?php\nreturn [];\n") === false) throw new RuntimeException('Cannot write isolated fixture configuration.');
        chmod($configuration, 0600);
        $environment = wk_test_fixture_environment($environment, $configuration);
        echo 'Test runtime: PHP '.PHP_VERSION."\n";
        $failed = [];
        $suiteCount = 0;
        $passedCount = 0;
        foreach (['010_security_unit.php' => 'Pure security', 'publishing_test.php' => 'Pure publishing', 'linkedin_cm_dev_unit.php' => 'Disabled LinkedIn CM development foundation', 'publishing_automation_test.php'=>'Weekly publishing slots and media boundaries','social_operations_unit.php'=>'Native social operations planning, analytics and safety', 'communications_cycle_unit.php'=>'Source-governed daily/weekly communications cycle',
                  'field_leg_calendar_unit.php'=>'Journey availability save, lock order and refreshed conflicts',
                  'booking_calendar_grants_unit.php'=>'Booking calendar scopes, destinations and account ownership',
                  'booking_notice_review_unit.php'=>'Personal handling of institutional booking notices',
                  'newsletter_inbox_unit.php'=>'Owner newsletter observations and provider evidence separation',
                  'social_grant_unit.php'=>'Personal profile, publication and renewal permissions',
                  'desk_unavailable_unit.php'=>'Private and unavailable listing boundaries and public directory links',
                  'postdeploy_workflow_sha_unit.php'=>'Post-deployment workflow SHA pinning',
                  'runtime_config_test.php' => 'Pure runtime configuration',
                  'impact_unit.php' => '2030 reporting validation and source boundaries', 'goal_retirement_unit.php' => 'Retired Goal 2030 source, history and delivery safeguards',
                  'google_workspace_unit.php'=>'Google report, calendar selection and MCP boundaries',
                  'search_review_schedule_unit.php'=>'Opt-in scheduled search review, cancellation and ownership',
                  'writer_auth_unit.php'=>'Writer authentication and verification',
                  'google_meet_unit.php'=>'Selected private Meet imports and account boundaries',
                  'youtube_actions_unit.php'=>'Reviewed YouTube channel actions and independent results',
                  'instagram_native_unit.php'=>'Native Instagram image/Reel recovery and verified receipts',
                  'social_video_unit.php'=>'Facebook/X video recovery and Connect destination boundaries',
                  'communities_unit.php'=>'Threads, Telegram, Discord, Signal and audience recovery boundaries',
                  'google_actions_unit.php'=>'Reviewed Google actions and independent results',
                  'google_calendar_sync_unit.php'=>'Incremental calendar snapshots and notification authentication',
                  'preparation_status_unit.php'=>'Private preparation monitoring and privacy',
                  'openai_unit.php'=>'Stateless OpenAI output and safe failure boundaries',
                  'gemini_unit.php'=>'Stateless Gemini document and model boundaries',
                  'executive_ai_unit.php'=>'Owner-scoped multi-provider AI routing and safe output boundaries',
                  'kra_oscu_sandbox_unit.php'=>'Sandbox-only KRA OSCU reference access and secret isolation',
                  'kra_oscu_catalogue_unit.php'=>'Sandbox KRA reference catalogue retention, cursor and privacy safeguards',
                  'kra_oscu_device_unit.php'=>'Sandbox device initialization, encrypted credential retention and replay guard',
                  'kra_oscu_device_catalogue_unit.php'=>'Scoped encrypted device reference bridge and sandbox classification review',
                  'wise_statement_unit.php'=>'Scoped read-only Wise statement request and response contract',
                  'paypal_reporting_unit.php'=>'Bounded PayPal transaction evidence and pagination contracts',
                  'communication_mail_unit.php'=>'Mailbox privacy and draft header boundaries',
                  'app_security_unit.php'=>'Passkey origin, challenge and assertion verification',
                  'communication_unit.php'=>'Availability, DST and notification boundaries','booking_public_alias_unit.php'=>'Permanent organisation booking identity and fail-closed link routing',
                  'support_receipts_unit.php'=>'Individual and institution receipt identity',
                  'workspace_reports_unit.php'=>'Private reports, weekly routines and booking review gates',
                  'document_image_review_unit.php'=>'Private comparison of verified image originals',
                  'document_pdf_unit.php'=>'Native branded PDF rendering and signature boundaries',
                  'planner_unit.php'=>'Daily program parsing, timezone, maps and trust boundaries',
                  'meetings_unit.php'=>'Meeting account, read permissions and join-link boundaries',
                  'studio_unit.php' => 'Private capture and explicit AI drafting boundaries',
                  'meta_mcp_unit.php' => 'Local aggregate Meta MCP lifecycle and privacy',
                  'instagram_engagement_unit.php' => 'Instagram engagement ownership and private read boundaries',
                  'media_centre_unit.php' => 'Social reporting privacy, input and identity boundaries',
                  'newsletter_sender_unit.php'=>'Owner-only newsletter footer configuration and frozen-sender invalidation',
                  'newsletter_unit.php'=>'Pure newsletter policy','youtube_test.php'=>'Pure YouTube policy','tiktok_test.php'=>'Pure TikTok permissions and reporting',
                  'tiktok_business_test.php'=>'Pure TikTok Accounts API publishing policy',
                  'analytics_unit.php'=>'Analytics destination and campaign privacy',
                  'editorial_unit.php'=>'Editorial content and evidence privacy',
                  'reader_tools_unit.php'=>'Public calendar precision and reader feedback',
                  'knowledge_sources_unit.php'=>'Private search scope, milestones and instruction labels',
                  'home_presentation_unit.php'=>'Home stylesheet source and transfer budget',
                  'public_content_flow_unit.php'=>'Public content and directory journeys',
                  'reader_unit.php'=>'Reader preferences and private-link policy',
                  'discovery_test.php'=>'Search, report and image contracts',
                  'opportunities_unit.php'=>'Opportunity exact-copy approval, privacy, expiry and transaction boundaries','opportunity_country_unit.php'=>'African country eligibility, exclusions, SEO and deadline ordering','ubunifu_events_unit.php'=>'Ubunifu public event snapshot synchronization, source privacy and withdrawal','ubunifu_public_catalogue_unit.php'=>'Ubunifu independent public catalogue refresh, exact allowlists, source privacy and withdrawal','opportunity_research_scope_unit.php'=>'Country-by-country grants, capital and research scope','europe_scholarship_release_unit.php'=>'Reviewed European scholarship publication and duplicate safeguards','unaoc_individual_release_unit.php'=>'Reviewed UNAOC individual pathway, conditional award and source safeguards','malawi_individual_release_unit.php'=>'Reviewed Malawi individual opportunities, exact country scope and deadline safeguards','aurora_individual_release_unit.php'=>'Aurora individual research stipend, source provenance and no inferred closing date','each_individual_release_unit.php'=>'Reviewed EACH individual scholarship and exact first-round closing date','choreomundus_individual_release_unit.php'=>'Reviewed Choreomundus individual funding and conservative deadline','north_america_individual_release_unit.php'=>'North American current-cycle individual awards and photographic publication gate','asia_egypt_individual_release_unit.php'=>'AIT and E-JUST scholarship provenance and photographic gate','humboldt_individual_release_unit.php'=>'Humboldt civil-society residency date precision, source and photographic gate','photo_coverage_unit.php'=>'Public-snapshot photographic classification and private review inventory','opportunity_lifecycle_test.php'=>'Exact opening, closing and archive lifecycle boundaries','africa_country_release_unit.php'=>'Country opportunity expansion content and official-source boundaries','international_africa_release_unit.php'=>'International opportunities for African applicants and deadline precision','education_research_release_unit.php'=>'Education, scholarship and research opportunities plus compact landing','country_opportunities_batch2_unit.php'=>'Second country-by-country opportunity research batch','country_opportunities_batch3_unit.php'=>'Urgent Nigeria Uganda and pan-African opportunity batch','country_opportunities_batch4_unit.php'=>'Mauritius and Global EbA opportunity batch','country_opportunities_batch5_unit.php'=>'AU ECOSOCC research publication opportunity','country_opportunities_batch6_unit.php'=>'Kenya rolling startup-capital opportunities','country_opportunities_batch7_unit.php'=>'Nigeria Malawi and Tanzania opportunity batch','personalized_source_articles_unit.php'=>'Six updated personalized articles from attached source notes','linkedin_article_summaries_unit.php'=>'Recovered LinkedIn article summaries and Writer draft import boundaries','social_enterprise_weekly_unit.php'=>'First verified weekly social-enterprise research release','research_opportunities_release_unit.php'=>'6 November researched opportunity release','tanzania_railways_vision_2050_test.php'=>'Tanzania railways Vision 2050 article','africa_fintech_banking_article_test.php'=>'African fintech banking article','microsoft_actions_unit.php'=>'Microsoft reviewed action, grant isolation and ambiguous delivery boundaries','microsoft_workspace_unit.php'=>'Microsoft 365 identity, OAuth, read and conflict boundaries','article_groups_unit.php'=>'Article group classification and reported-progress policy','enterprise_unit.php'=>'Enterprise profile privacy and publication policy','pesapal_connection_unit.php'=>'Pesapal IPN connection policy','location_unit.php'=>'Country, location and phone policy','readiness_unit.php'=>'Pure operations diagnostics','owner_identity_unit.php'=>'Owner alias canonical identity boundaries','activity_unit.php'=>'Private fitness connections, targets and reports','workspace_home_unit.php'=>'Dashboard local-state privacy and journey boundaries','activation_unit.php'=>'Owner-only activation control and evidence boundaries','personal_applications_unit.php'=>'Private personal submission, outcome and receipt evidence boundaries','mail_feedback_unit.php'=>'Signed SNS and email contracts'] as $file => $label) {
            $suiteCount++;
            if (wk_test_process([PHP_BINARY, __DIR__.'/'.$file], $environment, $label)) $passedCount++;
            else $failed[] = $label;
        }
        $suiteCount++;
        if(wk_test_process(['node',__DIR__.'/passkey_trust_browser_test.js'],$environment,'Passkey trusted-device choice in the browser'))$passedCount++;
        else $failed[]='Passkey trusted-device choice in the browser';
        $suiteCount++;
        if(wk_test_process(['node',__DIR__.'/document_qr_test.js'],$environment,'Document QR privacy and print boundaries'))$passedCount++;
        else $failed[]='Document QR privacy and print boundaries';
        $suiteCount++;
        if(wk_test_process(['node',__DIR__.'/app_browser_test.js'],$environment,'App installation and unsaved update lifecycle'))$passedCount++;
        else $failed[]='App installation and unsaved update lifecycle';
        $suiteCount++;
        if(wk_test_process(['node',__DIR__.'/analytics_browser_test.js'],$environment,'Offline Google tag consent and duplicate-event states'))$passedCount++;
        else $failed[]='Offline Google tag consent and duplicate-event states';
        $suiteCount++;
        if(wk_test_process(['node',__DIR__.'/goal_tabs_test.js'],$environment,'Goal tabs keyboard and deep-link navigation'))$passedCount++;
        else $failed[]='Goal tabs keyboard and deep-link navigation';
        $suiteCount++;
        if(wk_test_process(['node',__DIR__.'/workspace_navigation_test.js'],$environment,'Workspace tabs, validation and horizontal navigation'))$passedCount++;
        else $failed[]='Workspace tabs, validation and horizontal navigation';
        $suiteCount++;
        if(wk_test_process(['node',__DIR__.'/performance_audit_test.js'],$environment,'Public performance completeness and no-write boundaries'))$passedCount++;
        else $failed[]='Public performance completeness and no-write boundaries';
        $suiteCount++;
        if(wk_test_process(['node',__DIR__.'/location_browser_test.js'],$environment,'Country-dependent location fields'))$passedCount++;
        else $failed[]='Country-dependent location fields';
        $suiteCount++;
        if(wk_test_process(['python3','-B',__DIR__.'/readiness_deployment_test.py'],$environment,'Offline AWS recovery and cutover plans'))$passedCount++;
        else $failed[]='Offline AWS recovery and cutover plans';
        $suiteCount++;
        if(wk_test_process(['python3','-B',__DIR__.'/release_continuity_test.py'],$environment,'Immutable production release and Start Here availability gates'))$passedCount++;
        else $failed[]='Immutable production release and Start Here availability gates';
        foreach (['repair_rolling_role_test.py'=>'Scoped rolling-deployment IAM repair and bootstrap policy',
                  'branded_dns_test.py'=>'Offline branded DNS preparation and recovery',
                  'dns_probe_test.py'=>'Offline authoritative, parent and recursive DNS checks',
                  'google_migration_deployment_test.py'=>'Temporary migration access cleanup boundaries',
                  'monthly_archive_contract_test.py'=>'Monthly archive acceptance before and after first publication',
                  'microsoft_domain_dns_test.py'=>'Additive Microsoft domain verification DNS','founder_migration_backup_test.py'=>'Founder migration recovery-point boundaries'] as $file => $label) {
            $suiteCount++;
            if (wk_test_process(['python3','-B',__DIR__.'/'.$file], $environment, $label)) $passedCount++;
            else $failed[]=$label;
        }
        if ($mode === 'all') {
            $suiteCount++;
            if(wk_test_process([PHP_BINARY,__DIR__.'/youtube_http_test.php'],$environment,'YouTube resumable protocol fixture'))$passedCount++;
            else $failed[]='YouTube resumable protocol fixture';
            $suites = [
                'security' => '010_security_database.php',
                'fiscal_review' => 'fiscal_review_database.php',
                'writer_auth' => 'writer_auth_database.php',
                'journeys' => 'journeys_workflows.php',
                'publishing' => 'publishing_database_test.php',
                'communities' => 'communities_database.php',
                'operations' => 'operations_test.php',
                'newsletter' => 'newsletter_database_test.php',
                'readiness' => 'readiness_database.php',
                'feedback' => 'mail_feedback_database.php',
                'media' => 'media_library_database.php',
                'youtube' => 'youtube_database_test.php',
                'tiktok' => 'tiktok_database_test.php',
                'tiktok_business' => 'tiktok_business_database_test.php',
                'editorial' => 'editorial_database.php',
                'article_groups' => 'article_groups_database.php',
                'reader' => 'reader_database_test.php',
                'founder_story' => 'founder_story_database.php',
                'founder_migration' => 'founder_migration_database.php',
                'discovery' => 'discovery_database_test.php',
                'campaign' => 'campaign_database_test.php',
                'owner_alias' => 'owner_identity_database.php',
                'google' => 'google_workspace_database.php',
                'communication' => 'communication_database.php',
                'support_receipts' => 'support_receipts_database.php',
                'planner' => 'planner_database.php',
                'http' => '010_security_http.php',
            ];
            foreach ($suites as $suite => $file) {
                $suiteCount += $suite === 'http' ? 11 : 1;
                $name = 'waithaka_test_'.$runId.'_'.$suite.'_test';
                $suiteEnvironment = wk_test_suite_environment($environment, $settings, $name);
                $prepare = [PHP_BINARY, __DIR__.'/prepare.php', '--database='.$name];
                if ($suite === 'publishing') $prepare[] = '--empty';
                try {
                    if (!wk_test_process($prepare, $suiteEnvironment, 'Prepare '.$suite.' database')) {
                        $failed[] = $suite.' preparation';
                        continue;
                    }
                    if ($suite === 'http') {
                        $results = wk_test_http($suiteEnvironment, $temporaryDirectory);
                        $passedCount += $results['passed'];
                        $failed = array_merge($failed, $results['failures']);
                    } elseif (wk_test_process([PHP_BINARY, __DIR__.'/'.$file], $suiteEnvironment, ucfirst($suite).' database')) {
                        $passedCount++;
                    } else $failed[] = $suite;
                } catch (Throwable $exception) {
                    $failed[] = $suite;
                    fwrite(STDERR, '[FAIL] '.$suite.': '.$exception->getMessage()."\n");
                }
            }
            echo "\nDisposable databases were retained for inspection; no databases were dropped.\n";
        }
        $exitCode = $failed ? 1 : 0;
        echo "\n".($failed ? 'FAIL' : 'PASS').': '.$passedCount.'/'.$suiteCount." suites passed.\n";
        if ($failed) echo 'Failed suites: '.implode(', ', $failed)."\n";
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Test runner failed: '.$exception->getMessage()."\n");
} finally {
    if ($configuration !== null && is_file($configuration)) unlink($configuration);
    if ($temporaryDirectory !== null && is_dir($temporaryDirectory)) rmdir($temporaryDirectory);
}
exit($exitCode);




