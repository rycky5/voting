#!/usr/bin/env bash
# =============================================================================
# dump-db.sh - Exports a fresh database dump
# =============================================================================
set -e

DUMP_FILE="database/voting_system.sql"
mkdir -p database

echo "Exporting database dump to $DUMP_FILE ..."
lando drush sql:dump --result-file=/app/$DUMP_FILE --yes --extra-dump=--no-tablespaces
echo "Done. Dump saved: $DUMP_FILE"
