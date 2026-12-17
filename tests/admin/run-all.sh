#!/usr/bin/env bash
# Jalankan seluruh QA admin berurutan.
# Prasyarat: server lokal (QA_BASE_URL, default http://127.0.0.1:2401),
# MySQL lokal, akun qa-admin (lihat README.md).
#
#   tests/admin/run-all.sh              # suite cepat (tanpa API live)
#   QA_LIVE=1 tests/admin/run-all.sh    # ikut checkout pesawat/KAI live
set -euo pipefail
cd "$(dirname "$0")/../.."

SUITES=(
  qa-admin
  qa-routes
  qa-visual
  qa-a11y
  qa-crud
  qa-verticals
  qa-settings
  qa-misc
  qa-blocked
  qa-security
)

if [[ "${QA_LIVE:-0}" == "1" ]]; then
  SUITES+=(qa-flight-checkout qa-kai-checkout)
fi

for t in "${SUITES[@]}"; do
  echo "=== $t"
  node "tests/admin/$t.mjs"
done

echo "=== unit"
TEST_BASE_URL="${QA_BASE_URL:-http://127.0.0.1:2401}" php tests/unit/run.php
