<?php
/**
 * Grant voting_system permissions to authenticated role.
 * Run with: drush php:script /app/grant-permissions.php
 */

use Drupal\user\Entity\Role;

// Grant 'access voting system' to authenticated users.
$role = Role::load('authenticated');
if ($role) {
  $role->grantPermission('access voting system');
  $role->save();
  echo "Granted 'access voting system' to authenticated role.\n";
} else {
  echo "ERROR: Could not load 'authenticated' role.\n";
}

// Grant 'administer voting system' to admin role.
$admin_role = Role::load('administrator');
if ($admin_role) {
  $admin_role->grantPermission('administer voting system');
  $admin_role->grantPermission('access voting system');
  $admin_role->save();
  echo "Granted 'administer voting system' to administrator role.\n";
} else {
  echo "WARNING: 'administrator' role not found.\n";
}
