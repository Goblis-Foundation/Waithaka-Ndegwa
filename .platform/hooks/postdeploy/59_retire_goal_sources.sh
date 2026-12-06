#!/usr/bin/env bash
set -euo pipefail
cd /var/app/current
php -r 'require "app/bootstrap.php";require_once "app/goal_retirement.php";echo json_encode(retired_goal_cleanup(),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;'
