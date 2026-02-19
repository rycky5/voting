<?php

declare(strict_types=1);

namespace Drupal\voting_system\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\voting_system\Repository\QuestionRepository;
use Drupal\voting_system\Repository\VoteRepository;
use Psr\Log\LoggerInterface;

/**
 * Core voting business logic.
 */
class VotingService {

  public function __construct(
    private readonly QuestionRepository $questionRepository,
    private readonly VoteRepository $voteRepository,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LoggerInterface $logger,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * Returns whether voting is globally enabled.
   *
   * @return bool
   */
  public function isVotingGloballyEnabled(): bool {
    return (bool) $this->configFactory
      ->get('voting_system.settings')
      ->get('voting_enabled');
  }

  /**
   * @param int $questionId
   * @return array{success: bool, message: string, code: string}
   */
  public function castVote(
    int $questionId,
    int $optionId,
    ?string $voterToken = NULL,
    ?string $ipAddress = NULL,
  ): array {
    if (!$this->isVotingGloballyEnabled()) {
      $this->logger->notice('Vote attempt while voting is globally disabled. Question: @q', ['@q' => $questionId]);
      return [
        'success' => FALSE,
        'message' => 'Voting is currently disabled.',
        'code' => 'VOTING_DISABLED',
      ];
    }

    $question = $this->questionRepository->getQuestion($questionId);
    if (!$question) {
      return [
        'success' => FALSE,
        'message' => 'Question not found.',
        'code' => 'QUESTION_NOT_FOUND',
      ];
    }

    if (!(bool) $question['status']) {
      return [
        'success' => FALSE,
        'message' => 'This question is not available.',
        'code' => 'QUESTION_UNAVAILABLE',
      ];
    }

    if (!(bool) $question['voting_enabled']) {
      return [
        'success' => FALSE,
        'message' => 'Voting is disabled for this question.',
        'code' => 'QUESTION_VOTING_DISABLED',
      ];
    }

    $options = $this->questionRepository->getOptions($questionId);
    if (!isset($options[$optionId])) {
      return [
        'success' => FALSE,
        'message' => 'Invalid option for this question.',
        'code' => 'INVALID_OPTION',
      ];
    }

    $uid = (int) $this->currentUser->id();

    if ($uid === 0 && empty($voterToken)) {
      return [
        'success' => FALSE,
        'message' => 'Authentication required to vote.',
        'code' => 'AUTH_REQUIRED',
      ];
    }

    if ($this->voteRepository->hasVoted($questionId, $uid, $voterToken)) {
      $this->logger->notice('User @u attempted to vote twice on question @q.', [
        '@u' => $uid,
        '@q' => $questionId,
      ]);
      return [
        'success' => FALSE,
        'message' => 'You have already voted on this question.',
        'code' => 'ALREADY_VOTED',
      ];
    }

    $recorded = $this->voteRepository->recordVote(
      $questionId,
      $optionId,
      $uid,
      $voterToken,
      $ipAddress,
    );

    if (!$recorded) {
      return [
        'success' => FALSE,
        'message' => 'You have already voted on this question.',
        'code' => 'ALREADY_VOTED',
      ];
    }

    // Invalidate question cache so results are fresh.
    $this->questionRepository->invalidateCache();

    return [
      'success' => TRUE,
      'message' => 'Vote registered successfully.',
      'code' => 'VOTE_RECORDED',
    ];
  }

  /**
   * Returns results for a question, respecting show_results setting.
   *
   * @param int $questionId
   *   The question ID.
   * @param bool $forceShow
   *   Force show results regardless of configuration (admin use).
   *
   * @return array
   *   ['show_results' => bool, 'total' => int, 'options' => [...]]
   */
  public function getResults(int $questionId, bool $forceShow = FALSE): array {
    $question = $this->questionRepository->getQuestion($questionId);
    if (!$question) {
      return [];
    }

    $showResults = $forceShow || (bool) $question['show_results'];
    $options = $this->questionRepository->getOptions($questionId);
    $voteCounts = $this->voteRepository->getResults($questionId);
    $totalVotes = $this->voteRepository->getTotalVotes($questionId);

    $optionsWithResults = [];
    foreach ($options as $option) {
      $count = $voteCounts[(int) $option['id']] ?? 0;
      $percentage = $totalVotes > 0 ? round(($count / $totalVotes) * 100, 2) : 0;

      $optionsWithResults[] = [
        'id' => (int) $option['id'],
        'title' => $option['title'],
        'description' => $option['description'],
        'image_fid' => $option['image_fid'],
        'vote_count' => $showResults ? $count : NULL,
        'percentage' => $showResults ? $percentage : NULL,
      ];
    }

    return [
      'show_results' => $showResults,
      'total_votes' => $showResults ? $totalVotes : NULL,
      'options' => $optionsWithResults,
    ];
  }

}
