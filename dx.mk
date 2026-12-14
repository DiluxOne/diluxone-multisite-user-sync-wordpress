# Managed by DiluxOne/.github (scripts/sync-repos.py pre-pr, #479): the security gate
# (#956), then its kind's pack (kinds/<kind>/pack.yml `pre-pr-make`), when it has
# a kind. Do not edit it here, it is rewritten.
# `make pre-pr` is the one check before a pull request. This repository's
# Makefile includes it, and adds its own checks as prerequisites:
#   pre-pr: my-check
.PHONY: pre-pr
define DX_PRE_PR
dx_finally() {
  rc=$$?
  npx wp-env stop || true
  bash "$${DX_CENTRAL:-.dx-central}/kinds/wordpress-plugin/offline-setup.sh" restore || true
  exit $$rc
}
trap dx_finally EXIT
dx_central=$${DX_CENTRAL:-.dx-central}
test -f "$$dx_central/scripts/security-gate.py" || { echo "pre-pr: DX_CENTRAL ($$dx_central) is not a checkout of DiluxOne/.github" >&2; exit 1; }
python3 "$$dx_central/scripts/security-gate.py" install
python3 "$$dx_central/scripts/security-gate.py" run --json "$$(git rev-parse --git-dir)/dx-review/security-gate.json"
central=$${DX_CENTRAL:-.dx-central}
test -f "$$central/scripts/e2e-run.sh" || { echo "pre-pr: DX_CENTRAL ($$central) is not a checkout of DiluxOne/.github" >&2; exit 1; }
dx_tools="$$(git rev-parse --absolute-git-dir 2>/dev/null || echo "$${TMPDIR:-/tmp}/dx-pre-pr")/dx-tools"
if [ -f "$$central/scripts/tool.sh" ]; then bash "$$central/scripts/tool.sh" wp-cli "$$dx_tools/wp"; export PATH="$$dx_tools:$$PATH"; fi
composer install --no-interaction --prefer-dist --no-progress
composer lint
composer stan
composer psalm:taint
KIND=wordpress-plugin python3 "$$central/scripts/unit-suite.py" run
if [ -d languages ]; then bash "$$central/scripts/plugin-i18n.sh" check languages; fi
npm ci --no-audit --no-fund
bash "$$central/kinds/wordpress-plugin/offline-setup.sh" apply
WP_ENV_CORE=$$(bash "$$central/kinds/wordpress-plugin/wp-core.sh")
export WP_ENV_CORE
npx wp-env start
npx wp-env run tests-cli sh -c "cd wp-content/plugins/$${PWD##*/} && php vendor/bin/phpunit -c phpunit-integration.xml"
plan=$$(git diff --name-only origin/main...HEAD | DIR=. REPO_POLICY=.github/review-policy.yml python3 "$$central/scripts/repro-ways.py" affected 2>/dev/null) || plan='{"targeted":false}'
TARGETED=$$plan RUN="npx playwright test" SITE=single CENTRAL=$$central bash "$$central/scripts/e2e-run.sh" run
tree=$$(STAGE_ROOT=$$(mktemp -d) bash "$$central/scripts/stage-plugin.sh" "$${PWD##*/}")
php "$$central/scripts/review-rules.php" --kind wordpress-plugin --repo . --tree "$$tree"
if command -v wp >/dev/null; then out=$$(wp i18n make-pot "$$tree" "$$tree.pot" 2>&1) || { printf "%s\n" "$$out" >&2; exit 1; }; if printf "%s\n" "$$out" | grep -E "^(Warning|Error):" >&2; then echo "pre-pr: wp i18n make-pot reported warnings, as the i18n check of the pull request does" >&2; exit 1; fi; fi
endef
export DX_PRE_PR
pre-pr:
	@bash -euo pipefail -c "$$DX_PRE_PR"
