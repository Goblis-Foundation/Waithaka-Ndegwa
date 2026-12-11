#!/usr/bin/env bash
set -euo pipefail
cd /var/app/current
php -r 'require "app/bootstrap.php"; $uid=(int)(comm_config()["owner"]??0); if($uid<1){echo "Planner owner not configured; no preference changed.".PHP_EOL; exit;} comm_lock("planner.preferences.".$uid,static function()use($uid){$key="planner.preferences.".$uid;$old=comm_get($key,[]);$new=planner_pair_preference_migration($old);if($new!==$old){comm_put($key,$new);echo "Owner paired reminder preference initialized; existing device permissions and per-item overrides unchanged.".PHP_EOL;}else echo "Owner reminder policy already initialized.".PHP_EOL;});'
