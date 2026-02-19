<?php

declare(strict_types=1);

namespace Drupal\voting_system\Access;

use Drupal\Core\Access\AccessInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Access check for API routes.
 *
 * Supports optional API key authentication for external clients.
 */
class ApiAccessCheck implements AccessInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Checks access for API routes.
   *
   * @param \Symfony\Component\Routing\Route $route
   *   The route.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The route match.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The current user account.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return \Drupal\Core\Access\AccessResult
   */
  public function access(
    Route $route,
    RouteMatchInterface $routeMatch,
    AccountInterface $account,
    Request $request,
  ): AccessResult {
    $config = $this->configFactory->get('voting_system.settings');
    $apiKeyRequired = (bool) $config->get('api_key_required');

    if (!$apiKeyRequired) {
      return AccessResult::allowed()->addCacheTags(['config:voting_system.settings']);
    }

    $configuredKey = (string) $config->get('api_key');
    if (empty($configuredKey)) {
      return AccessResult::allowed()->addCacheTags(['config:voting_system.settings']);
    }

    // Accept key from Authorization header (Bearer) or X-API-Key header.
    $providedKey = $request->headers->get('X-API-Key')
      ?? $this->extractBearerToken($request);

    if ($providedKey === $configuredKey) {
      return AccessResult::allowed()
        ->addCacheTags(['config:voting_system.settings'])
        ->setCacheMaxAge(0);
    }

    return AccessResult::forbidden('Invalid or missing API key.')
      ->addCacheTags(['config:voting_system.settings'])
      ->setCacheMaxAge(0);
  }

  /**
   * Extracts Bearer token from Authorization header.
   */
  private function extractBearerToken(Request $request): ?string {
    $auth = $request->headers->get('Authorization', '');
    if (str_starts_with($auth, 'Bearer ')) {
      return substr($auth, 7);
    }
    return NULL;
  }

}
