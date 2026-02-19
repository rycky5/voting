<?php

declare(strict_types=1);

namespace Drupal\voting_system\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Standardizes JSON API responses.
 */
class ApiResponseService {

  public function __construct(
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Returns a successful JSON response.
   *
   * @param mixed $data
   *   The response data.
   * @param int $status
   *   HTTP status code.
   * @param array $meta
   *   Optional metadata.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   */
  public function success(mixed $data, int $status = 200, array $meta = []): JsonResponse {
    $body = [
      'status' => 'success',
      'data' => $data,
    ];
    if (!empty($meta)) {
      $body['meta'] = $meta;
    }
    return new JsonResponse($body, $status);
  }

  /**
   * Returns an error JSON response.
   *
   * @param string $message
   *   Human-readable error message.
   * @param int $status
   *   HTTP status code.
   * @param string $code
   *   Machine-readable error code.
   * @param array $details
   *   Optional additional details.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   */
  public function error(string $message, int $status = 400, string $code = 'ERROR', array $details = []): JsonResponse {
    $body = [
      'status' => 'error',
      'error' => [
        'code' => $code,
        'message' => $message,
      ],
    ];
    if (!empty($details)) {
      $body['error']['details'] = $details;
    }
    return new JsonResponse($body, $status);
  }

  /**
   * Logs and returns a 500 server error response.
   *
   * @param \Throwable $e
   *   The caught exception.
   * @param string $context
   *   Description of where the error occurred.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   */
  public function serverError(\Throwable $e, string $context = ''): JsonResponse {
    $this->logger->error('API server error [@context]: @message', [
      '@context' => $context,
      '@message' => $e->getMessage(),
      '@trace' => $e->getTraceAsString(),
    ]);
    return $this->error('An internal server error occurred.', 500, 'SERVER_ERROR');
  }

}
