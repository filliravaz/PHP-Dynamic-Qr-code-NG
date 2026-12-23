#!/usr/bin/env bash
set -u -o pipefail

# Unified auto-discovering test runner for PHP-Dynamic-Qr-code-NG.
#
# Usage:
#   scripts/run-tests.sh [unit|js|db|all]
#
# Suites:
#   unit - All standalone PHP test scripts under tests/ (no MariaDB required)
#   js   - All JavaScript test scripts under tests/ (executed with Node.js)
#   db   - All MariaDB integration PHP test scripts under tests/ (sequential)
#   all  - Runs unit, js, and db suites in order (default)

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO_ROOT"

MODE="${1:-all}"
case "$MODE" in
    unit|js|db|all) ;;
    *)
        echo "ERROR: Unknown test suite '$MODE'. Expected one of: unit, js, db, all." >&2
        exit 2
        ;;
esac

is_db_test() {
    local file="$1"
    local base
    base="$(basename "$file")"

    case "$file" in
        tests/db/*|tests/integration/*)
            return 0
            ;;
    esac

    case "$base" in
        dashboard_queries_test.php|auth_indexes_migration_test.php|pagination_test.php|MigrationManagerCacheTest.php)
            return 0
            ;;
    esac

    if grep -qE '@requires-db|@group[[:space:]]+db' "$file"; then
        return 0
    fi

    return 1
}

TOTAL=0
PASSED=0
FAILED_TESTS=()

run_test() {
    local file="$1"
    shift
    TOTAL=$((TOTAL + 1))
    echo ""
    echo ">>> Running: ${file}"
    if "$@"; then
        echo "<<< PASS: ${file}"
        PASSED=$((PASSED + 1))
    else
        local rc=$?
        echo "<<< FAIL (exit ${rc}): ${file}" >&2
        FAILED_TESTS+=("${file} (exit ${rc})")
    fi
}

mapfile -t ALL_PHP_TESTS < <(find tests -type f -name '*.php' | sort)
mapfile -t ALL_JS_TESTS < <(find tests -type f -name '*.js' | sort)

UNIT_PHP_TESTS=()
DB_PHP_TESTS=()
for f in "${ALL_PHP_TESTS[@]}"; do
    if is_db_test "$f"; then
        DB_PHP_TESTS+=("$f")
    else
        UNIT_PHP_TESTS+=("$f")
    fi
done

if [[ "$MODE" == "unit" || "$MODE" == "all" ]]; then
    echo "=== Standalone PHP Tests (${#UNIT_PHP_TESTS[@]} discovered) ==="
    for f in "${UNIT_PHP_TESTS[@]}"; do
        run_test "$f" php "$f"
    done
fi

if [[ "$MODE" == "js" || "$MODE" == "all" ]]; then
    echo "=== JavaScript Tests (${#ALL_JS_TESTS[@]} discovered) ==="
    for f in "${ALL_JS_TESTS[@]}"; do
        run_test "$f" node "$f"
    done
fi

if [[ "$MODE" == "db" || "$MODE" == "all" ]]; then
    echo "=== Database Integration Tests (${#DB_PHP_TESTS[@]} discovered) ==="
    # Execute DB tests sequentially so MigrationManagerCacheTest's server-wide
    # general_log inspection is never polluted by concurrent DB queries.
    for f in "${DB_PHP_TESTS[@]}"; do
        if [[ "$(basename "$f")" == "MigrationManagerCacheTest.php" ]]; then
            MIG_USER="${DATABASE_ROOT_USER:-${DATABASE_USER:-root}}"
            MIG_PASS="${DATABASE_ROOT_PASSWORD:-${DATABASE_PASSWORD:-rootpassword}}"
            run_test "$f" env \
                MIGRATION_TEST_REQUIRE_DB=1 \
                DATABASE_USER="$MIG_USER" \
                DATABASE_PASSWORD="$MIG_PASS" \
                php "$f"
        else
            run_test "$f" php "$f"
        fi
    done
fi

echo ""
echo "========================================"
echo "Test Suite Summary (mode: ${MODE}): ${PASSED}/${TOTAL} passed, ${#FAILED_TESTS[@]} failed."

if [[ "$TOTAL" -eq 0 ]]; then
    echo "ERROR: No test files discovered for mode '${MODE}'." >&2
    exit 1
fi

if [[ "${#FAILED_TESTS[@]}" -gt 0 ]]; then
    echo "Failing tests:" >&2
    for failure in "${FAILED_TESTS[@]}"; do
        echo "  - ${failure}" >&2
    done
    exit 1
fi

exit 0
