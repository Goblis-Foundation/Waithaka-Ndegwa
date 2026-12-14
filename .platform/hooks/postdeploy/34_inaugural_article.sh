#!/usr/bin/env bash
set -euo pipefail
cd /var/app/current
# Replace the explicitly retired public introduction while preserving its canonical URL and publication state.
php bin/publish-inaugural-article.php
