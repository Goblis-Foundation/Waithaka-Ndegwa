<?php
declare(strict_types=1);

/**
 * Public Opportunities is active again on Waithaka Ndegwa.
 * Only the retired legacy Writer route is redirected, and it stays on this site.
 * Never forward private/free-text query data.
 */
function wk_opportunity_migration_target(string $path, array $query): ?string
{
    if ($path==='/write/opportunities' || str_starts_with($path,'/write/opportunities/')) {
        return '/write/desk/reviews';
    }
    return null;
}
