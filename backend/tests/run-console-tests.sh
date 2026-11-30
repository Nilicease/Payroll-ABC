#!/usr/bin/env bash

set -euo pipefail

TEST_DIR="$(cd -- "$(dirname -- "$0")" && pwd)"

echo '== Business rule unit tests =='
php "$TEST_DIR/unit/run.php"

echo
echo '== Payroll service cases =='
php "$TEST_DIR/unit/payroll_service.php"

echo
echo '== Live authentication and authorization API tests =='
php "$TEST_DIR/integration/auth_api.php"

echo
echo '== Live payroll API workflow tests =='
php "$TEST_DIR/integration/payroll_api.php"

echo
echo 'All console test suites passed.'
