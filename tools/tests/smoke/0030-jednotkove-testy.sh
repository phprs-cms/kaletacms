echo "== jednotkové testy"
# 3.45 (step 7): a partial run (ONLY= / START=) leaves them to php tools/unit-tests.php unless it selects this section
if [ "${SMOKE_UNIT:-1}" = 1 ]; then php "$ROOT/tools/unit-tests.php" || ERRORS=$((ERRORS+1)); else echo "  --     skipped in a partial run (php tools/unit-tests.php runs them)"; fi
