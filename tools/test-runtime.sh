#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"
./tools/build-release.sh
mkdir -p .release/test-results
rm -f .release/test-results/*.json .release/test-results/*.txt

npx --yes @wp-playground/cli@3.1.45 run-blueprint \
	--wp=7.1 \
	--mount=./.release/lineweb-withdrawal-for-woocommerce:/wordpress/wp-content/plugins/lineweb-withdrawal-for-woocommerce \
	--mount=./tests:/lwfw-tests \
	--mount=./languages:/lwfw-locales \
	--mount=./.release/test-results:/lwfw-test-results \
	--blueprint=tests/regression-blueprint.json

php -r 'foreach (glob(".release/test-results/*") as $file) { echo file_get_contents($file), PHP_EOL; }'
