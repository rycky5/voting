#!/usr/bin/env bash
# =============================================================================
# setup.sh - Initial project setup script for Lando environment
# Run this after cloning the repository.
# =============================================================================

set -e

echo "=============================================="
echo " Voting System - Drupal Project Setup"
echo "=============================================="

# Start Lando environment.
echo "[1/6] Starting Lando..."
lando start

# Install Composer dependencies.
echo "[2/6] Installing Composer dependencies..."
lando composer install --no-interaction --prefer-dist

# Check if a DB dump exists to import.
if [ -f "database/voting_system.sql" ]; then
  echo "[3/6] Importing database dump..."
  lando db-import < database/voting_system.sql
else
  echo "[3/6] No database dump found. Installing Drupal fresh..."
  lando drush site:install standard \
    --db-url=mysql://drupal:drupal@database/drupal \
    --account-name=admin \
    --account-pass=admin \
    --account-mail=admin@example.com \
    --site-name="Voting System" \
    --yes

  echo "  Enabling required modules..."
  lando drush pm:enable voting_system --yes
  lando drush pm:enable file --yes

  echo "  Granting permissions to authenticated users..."
  lando drush php-eval "
    \$role = \Drupal\user\Entity\Role::load('authenticated');
    \$role->grantPermission('access voting system');
    \$role->save();
  "

  echo "  Exporting initial database dump..."
  mkdir -p database
  lando drush sql:dump --result-file=/app/database/voting_system.sql --yes
  echo "  Dump saved to database/voting_system.sql"
fi

# Run database updates.
echo "[4/6] Running database updates..."
lando drush updatedb --yes

# Clear caches.
echo "[5/6] Clearing caches..."
lando drush cache:rebuild

# Display site URL.
echo "[6/6] Setup complete!"
echo ""
echo "=============================================="
echo " Site URL:   http://voting-system.lndo.site"
echo " Admin:      http://voting-system.lndo.site/user/login"
echo " Username:   admin"
echo " Password:   admin"
echo " Mail:       http://mail.voting-system.lndo.site"
echo "=============================================="
