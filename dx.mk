# Managed by DiluxOne/.github (scripts/sync-repos.py pre-pr, #479): the security gate
# (#956), then its kind's pack (kinds/<kind>/pack.yml `pre-pr-make`), when it has
# a kind. Do not edit it here, it is rewritten.
# `make pre-pr` is the one check before a pull request. This repository's
# Makefile includes it, and adds its own checks as prerequisites:
#   pre-pr: my-check
DX_TOOLS ?= $(shell d=$$(git rev-parse --absolute-git-dir 2>/dev/null || echo "$${TMPDIR:-/tmp}/dx-pre-pr"); echo "$$d/dx-tools")
export DX_TOOLS
DX_PHP_IMAGE ?= composer:2
DX_RUN ?= docker run --rm -i
export DX_PHP_IMAGE DX_RUN
.PHONY: pre-pr
define DX_PRE_PR
dx_finally() {
  rc=$$?
  (cd build/pre-pr && npx wp-env destroy --force) || true
  rm -rf build/pre-pr || true
  bash "$${DX_CENTRAL:-.dx-central}/kinds/wordpress-plugin/offline-setup.sh" restore || true
  exit $$rc
}
trap dx_finally EXIT
dx_central=$${DX_CENTRAL:-.dx-central}
test -f "$$dx_central/scripts/security-gate.py" || { echo "pre-pr: DX_CENTRAL ($$dx_central) is not a checkout of DiluxOne/.github" >&2; exit 1; }
python3 "$$dx_central/scripts/security-gate.py" install
python3 "$$dx_central/scripts/security-gate.py" run --json "$$(git rev-parse --git-dir)/dx-review/security-gate.json"
mkdir -p "$$DX_TOOLS/bin" "$$DX_TOOLS/home"
DX_CENTRAL_DIR=$$(cd "$${DX_CENTRAL:-.dx-central}" 2>/dev/null && pwd -P || true)
export DX_CENTRAL_DIR
cat > "$$DX_TOOLS/bin/dx-run" <<'DX_RUN_EOF'
#!/usr/bin/env bash
# Written by `make pre-pr` (DiluxOne/.github#1203): runs a command in the pack's PHP image.
set -euo pipefail
mounts=() seen=" "
for dir in "$$PWD" "$$DX_TOOLS" "$${DX_CENTRAL_DIR:-}" "$${TMPDIR:-/tmp}"; do
  [ -n "$$dir" ] && [ -d "$$dir" ] || continue
  case "$$seen" in *" $$dir "*) continue ;; esac
  seen="$$seen$$dir " mounts+=(-v "$$dir:$$dir")
done
# shellcheck disable=SC2086 # DX_RUN is a command and its options
exec $${DX_RUN:-docker run --rm -i} -u "$$(id -u):$$(id -g)" -e HOME="$$DX_TOOLS/home" -e COMPOSER_HOME="$$DX_TOOLS/home/composer" "$${mounts[@]}" -w "$$PWD" "$$DX_PHP_IMAGE" "$$@"
DX_RUN_EOF
printf '%s\n' '#!/usr/bin/env bash' 'exec "$$DX_TOOLS/bin/dx-run" composer "$$@"' > "$$DX_TOOLS/bin/composer"
printf '%s\n' '#!/usr/bin/env bash' 'exec "$$DX_TOOLS/bin/dx-run" php "$$@"' > "$$DX_TOOLS/bin/php"
printf '%s\n' '#!/usr/bin/env bash' 'exec "$$DX_TOOLS/bin/dx-run" php "$$DX_TOOLS/wp" "$$@"' > "$$DX_TOOLS/bin/wp"
chmod 0755 "$$DX_TOOLS"/bin/*
export PATH="$$DX_TOOLS/bin:$$PATH"
central=$${DX_CENTRAL:-.dx-central}
test -f "$$central/scripts/pre-pr.py" || { echo "pre-pr: DX_CENTRAL ($$central) is not a checkout of DiluxOne/.github" >&2; exit 1; }
central=$$(cd "$$central" && pwd -P)
dx_tools=$${DX_TOOLS:-"$$(git rev-parse --absolute-git-dir 2>/dev/null || echo "$${TMPDIR:-/tmp}/dx-pre-pr")/dx-tools"}
if [ -f "$$central/scripts/tool.sh" ]; then bash "$$central/scripts/tool.sh" wp-cli "$$dx_tools/wp"; case ":$$PATH:" in *":$$dx_tools/bin:"*) ;; *) export PATH="$$dx_tools:$$PATH" ;; esac; fi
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
ports=$$(python3 "$$central/scripts/pre-pr.py" wp-env build/pre-pr)
read -r WP_ENV_PORT WP_ENV_TESTS_PORT <<< "$$ports"
export WP_ENV_PORT WP_ENV_TESTS_PORT WP_BASE_URL="http://localhost:$$WP_ENV_PORT" WP_NETWORK_URL="http://localhost:$$WP_ENV_TESTS_PORT"
slug=$${PWD##*/}
(cd build/pre-pr && npx wp-env start)
(export DX_OFFLINE_DIR="$$PWD/build/dx-offline"; cd build/pre-pr && bash "$$central/kinds/wordpress-plugin/offline-setup.sh" block)
targets=$$(python3 "$$central/scripts/pre-pr.py" integration-targets)
for site in $$targets; do if [ "$$site" = network ]; then (cd build/pre-pr && bash "$$central/kinds/wordpress-plugin/network-setup.sh" "$$slug"); fi; echo "pre-pr: integration suite, $$site"; (cd build/pre-pr && npx wp-env run tests-cli sh -c "cd wp-content/plugins/$$slug && php vendor/bin/phpunit -c phpunit-integration.xml"); done
plan=$$(git diff --name-only origin/main...HEAD | DIR=. REPO_POLICY=.github/review-policy.yml python3 "$$central/scripts/repro-ways.py" affected 2>/dev/null) || plan='{"targeted":false}'
if grep -rqsE --include="*.[cm]js" --include="*.js" --include="*.ts" "wp-env.{0,4}run" tests/e2e playwright.config.*; then echo "pre-pr: E2E left to the pull request: its specs call wp-env run from the checkout, which reaches the checkout's own environment (make env), not the pre-pr's; name e2e in pre-pr-own to run them yourself" >&2; else TARGETED=$$plan RUN="npx playwright test" SITE=single CENTRAL=$$central bash "$$central/scripts/e2e-run.sh" run; fi
tree=$$(STAGE_ROOT=$$(mktemp -d) bash "$$central/scripts/stage-plugin.sh" "$${PWD##*/}")
php "$$central/scripts/review-rules.php" --kind wordpress-plugin --repo . --tree "$$tree"
if command -v wp >/dev/null; then out=$$(wp i18n make-pot "$$tree" "$$tree.pot" 2>&1) || { printf "%s\n" "$$out" >&2; exit 1; }; if printf "%s\n" "$$out" | grep -E "^(Warning|Error):" >&2; then echo "pre-pr: wp i18n make-pot reported warnings, as the i18n check of the pull request does" >&2; exit 1; fi; fi
endef
export DX_PRE_PR
pre-pr:
	@bash -euo pipefail -c "$$DX_PRE_PR"
