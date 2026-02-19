<?php

declare(strict_types=1);

namespace Drupal\voting_system\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\voting_system\Repository\QuestionRepository;
use Drupal\voting_system\Repository\VoteRepository;
use Drupal\voting_system\Service\ApiResponseService;
use Drupal\voting_system\Service\VotingService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Handles external REST API endpoints for the voting system.
 *
 * All endpoints return JSON. No JSON:API module is used.
 */
class VotingApiController extends ControllerBase {

  public function __construct(
    private readonly QuestionRepository $questionRepository,
    private readonly VoteRepository $voteRepository,
    private readonly VotingService $votingService,
    private readonly ApiResponseService $apiResponse,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('voting_system.question_repository'),
      $container->get('voting_system.vote_repository'),
      $container->get('voting_system.voting_service'),
      $container->get('voting_system.api_response'),
      $container->get('file_url_generator'),
    );
  }

  /**
   * GET /api/v1/voting/questions
   *
   * Returns all active questions available for voting.
   */
  public function getQuestions(Request $request): JsonResponse {
    try {
      if (!$this->votingService->isVotingGloballyEnabled()) {
        return $this->apiResponse->error('Voting is currently disabled.', 503, 'VOTING_DISABLED');
      }

      $questions = $this->questionRepository->getQuestions(onlyEnabled: TRUE);
      $data = array_values(array_map(fn($q) => $this->formatQuestion($q), $questions));

      return $this->apiResponse->success($data, meta: ['total' => count($data)]);
    }
    catch (\Throwable $e) {
      return $this->apiResponse->serverError($e, 'getQuestions');
    }
  }

  /**
   * GET /api/v1/voting/questions/{question_id}
   *
   * Returns a single question with its options.
   */
  public function getQuestion(int $question_id, Request $request): JsonResponse {
    try {
      if (!$this->votingService->isVotingGloballyEnabled()) {
        return $this->apiResponse->error('Voting is currently disabled.', 503, 'VOTING_DISABLED');
      }

      $question = $this->questionRepository->getQuestion($question_id);
      if (!$question || !(bool) $question['status']) {
        return $this->apiResponse->error('Question not found.', 404, 'NOT_FOUND');
      }

      $options = $this->questionRepository->getOptions($question_id);
      $data = $this->formatQuestion($question);
      $data['options'] = array_values(array_map(
        fn($o) => $this->formatOption($o),
        $options,
      ));

      return $this->apiResponse->success($data);
    }
    catch (\Throwable $e) {
      return $this->apiResponse->serverError($e, 'getQuestion');
    }
  }

  /**
   * POST /api/v1/voting/questions/{question_id}/vote
   *
   * Casts a vote. Request body: {"option_id": 123}
   */
  public function castVote(int $question_id, Request $request): JsonResponse {
    try {
      $body = $this->parseJsonBody($request);
      if ($body === NULL) {
        return $this->apiResponse->error('Invalid JSON body.', 400, 'INVALID_BODY');
      }

      $optionId = isset($body['option_id']) ? (int) $body['option_id'] : 0;
      if ($optionId <= 0) {
        return $this->apiResponse->error('Field "option_id" is required and must be a positive integer.', 422, 'VALIDATION_ERROR');
      }

      $voterToken = $request->headers->get('X-Voter-Token')
        ?? ($body['voter_token'] ?? NULL);

      $result = $this->votingService->castVote(
        questionId: $question_id,
        optionId: $optionId,
        voterToken: $voterToken,
        ipAddress: $request->getClientIp(),
      );

      if (!$result['success']) {
        $httpStatus = match($result['code']) {
          'ALREADY_VOTED' => 409,
          'QUESTION_NOT_FOUND' => 404,
          'VOTING_DISABLED', 'QUESTION_VOTING_DISABLED' => 403,
          'AUTH_REQUIRED' => 401,
          default => 400,
        };
        return $this->apiResponse->error($result['message'], $httpStatus, $result['code']);
      }

      $results = $this->votingService->getResults($question_id);
      return $this->apiResponse->success([
        'voted' => TRUE,
        'option_id' => $optionId,
        'results' => $results,
      ], 201);
    }
    catch (\Throwable $e) {
      return $this->apiResponse->serverError($e, 'castVote');
    }
  }

  /**
   * GET /api/v1/voting/questions/{question_id}/results
   *
   * Returns voting results for a question.
   */
  public function getResults(int $question_id, Request $request): JsonResponse {
    try {
      $question = $this->questionRepository->getQuestion($question_id);
      if (!$question || !(bool) $question['status']) {
        return $this->apiResponse->error('Question not found.', 404, 'NOT_FOUND');
      }      $uid = (int) $this->currentUser()->id();
      $voterToken = $request->headers->get('X-Voter-Token');
      $hasVoted = $this->voteRepository->hasVoted($question_id, $uid, $voterToken);

      if (!$hasVoted && !(bool) $question['show_results']) {
        return $this->apiResponse->error(
          'Results are only available after voting.',
          403,
          'RESULTS_RESTRICTED',
        );
      }

      $results = $this->votingService->getResults($question_id);

      return $this->apiResponse->success([
        'question_id' => $question_id,
        'question_title' => $question['title'],
        'results' => $results,
      ]);
    }
    catch (\Throwable $e) {
      return $this->apiResponse->serverError($e, 'getResults');
    }
  }

  /**
   * Formats a question record for API output.
   */
  private function formatQuestion(array $question): array {
    return [
      'id' => (int) $question['id'],
      'uuid' => $question['uuid'],
      'title' => $question['title'],
      'description' => $question['description'],
      'voting_enabled' => (bool) $question['voting_enabled'],
      'show_results' => (bool) $question['show_results'],
      'created' => date('c', (int) $question['created']),
    ];
  }

  /**
   * Formats an option record for API output.
   */
  private function formatOption(array $option): array {
    $imageUrl = NULL;
    if (!empty($option['image_fid'])) {
      $file = $this->entityTypeManager()->getStorage('file')->load($option['image_fid']);
      if ($file) {
        $imageUrl = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
      }
    }

    return [
      'id' => (int) $option['id'],
      'title' => $option['title'],
      'description' => $option['description'],
      'image_url' => $imageUrl,
      'weight' => (int) $option['weight'],
    ];
  }

  /**
   * Parses JSON request body safely.
   */
  private function parseJsonBody(Request $request): ?array {
    $content = $request->getContent();
    if (empty($content)) {
      return [];
    }
    try {
      $decoded = json_decode($content, TRUE, 512, JSON_THROW_ON_ERROR);
      return is_array($decoded) ? $decoded : NULL;
    }
    catch (\JsonException) {
      return NULL;
    }
  }

}
