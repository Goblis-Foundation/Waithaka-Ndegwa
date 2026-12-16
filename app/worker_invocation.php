<?php
declare(strict_types=1);

/** Validate before bootstrap. The production timer can run independent jobs even with the general queue off. */
function worker_arguments_valid(array $arguments): bool
{
    return $arguments === [] || $arguments === ['--monthly-roundup']
        || (count($arguments) === 1 && is_string($arguments[0] ?? null)
            && preg_match('/\A(?:[1-9]|[1-4][0-9]|50)\z/', $arguments[0]) === 1);
}
function worker_require_command(array $args): void
{
    if (!$args || !worker_arguments_valid(array_slice($args, 1))) {
        fwrite(STDERR, "Usage: worker [1-50 | --monthly-roundup]\nAll valid invocations run work. For a read-only check use Operations in the private portal.\n");
        exit(2);
    }
}
