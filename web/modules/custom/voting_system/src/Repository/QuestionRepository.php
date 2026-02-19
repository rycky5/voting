<?php

declare(strict_types=1);

namespace Drupal\voting_system\Repository;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Database\Connection;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Component\Datetime\TimeInterface;
use Psr\Log\LoggerInterface;

/**
 * Repository for voting questions and options.
 */
class QuestionRepository {
  /**
   * Cache tag for questions.
   */
  const CACHE_TAG = 'voting_system_questions';

  public function __construct(
    private readonly Connection $database,
    private readonly UuidInterface $uuid,
    private readonly AccountInterface $currentUser,
    private readonly LoggerInterface $logger,
    private readonly CacheBackendInterface $cache,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Returns all published questions, optionally filtered to voting-enabled only.
   */
  public function getQuestions(bool $onlyEnabled = FALSE): array {
    $cacheId = 'voting_system:questions:' . ($onlyEnabled ? 'enabled' : 'all');
    $cached = $this->cache->get($cacheId);
    if ($cached) {
      return $cached->data;
    }

    $query = $this->database->select('voting_question', 'q')
      ->fields('q')
      ->condition('q.status', 1)
      ->orderBy('q.created', 'DESC');

    if ($onlyEnabled) {
      $query->condition('q.voting_enabled', 1);
    }

    $questions = $query->execute()->fetchAllAssoc('id', \PDO::FETCH_ASSOC);

    $this->cache->set($cacheId, $questions, CacheBackendInterface::CACHE_PERMANENT, [self::CACHE_TAG]);

    return $questions ?: [];
  }

  /**
   * Returns a single question by ID, or NULL if not found.
   */
  public function getQuestion(int $questionId): ?array {
    $cacheId = 'voting_system:question:' . $questionId;
    $cached = $this->cache->get($cacheId);
    if ($cached) {
      return $cached->data;
    }

    $question = $this->database->select('voting_question', 'q')
      ->fields('q')
      ->condition('q.id', $questionId)
      ->execute()
      ->fetchAssoc();

    if ($question) {
      $this->cache->set($cacheId, $question, CacheBackendInterface::CACHE_PERMANENT, [self::CACHE_TAG]);
    }

    return $question ?: NULL;
  }

  /**
   * Returns answer options for a question, ordered by weight.
   */
  public function getOptions(int $questionId): array {
    $cacheId = 'voting_system:options:' . $questionId;
    $cached = $this->cache->get($cacheId);
    if ($cached) {
      return $cached->data;
    }

    $options = $this->database->select('voting_option', 'o')
      ->fields('o')
      ->condition('o.question_id', $questionId)
      ->orderBy('o.weight', 'ASC')
      ->execute()
      ->fetchAllAssoc('id', \PDO::FETCH_ASSOC);

    $this->cache->set($cacheId, $options, CacheBackendInterface::CACHE_PERMANENT, [self::CACHE_TAG]);

    return $options ?: [];
  }
  /**
   * Inserts or updates a question. Returns the question ID.
   */
  public function saveQuestion(array $data): int {
    $now = $this->time->getRequestTime();

    if (empty($data['id'])) {
      $data['uuid'] = $this->uuid->generate();
      $data['created'] = $now;
      $data['changed'] = $now;
      $data['uid'] = $this->currentUser->id();

      $id = $this->database->insert('voting_question')
        ->fields($data)
        ->execute();

      $this->logger->info('Created voting question @id: @title', [
        '@id' => $id,
        '@title' => $data['title'],
      ]);
    } else {
      $id = (int) $data['id'];
      $data['changed'] = $now;
      unset($data['id'], $data['uuid'], $data['created'], $data['uid']);

      $this->database->update('voting_question')
        ->fields($data)
        ->condition('id', $id)
        ->execute();

      $this->logger->info('Updated voting question @id.', ['@id' => $id]);
    }

    $this->invalidateCache();
    return (int) $id;
  }

  /**
   * Deletes a question and all its related options and votes.
   */
  public function deleteQuestion(int $questionId): void {
    $this->database->delete('voting_option')
      ->condition('question_id', $questionId)
      ->execute();

    $this->database->delete('voting_vote')
      ->condition('question_id', $questionId)
      ->execute();

    $this->database->delete('voting_question')
      ->condition('id', $questionId)
      ->execute();

    $this->logger->info('Deleted voting question @id and all related data.', ['@id' => $questionId]);
    $this->invalidateCache();
  }

  /**
   * Replaces all options for a question.
   */
  public function saveOptions(int $questionId, array $options): void {
    $this->database->delete('voting_option')
      ->condition('question_id', $questionId)
      ->execute();

    foreach ($options as $weight => $option) {
      if (empty(trim($option['title'] ?? ''))) {
        continue;
      }

      $this->database->insert('voting_option')
        ->fields([
          'question_id' => $questionId,
          'title' => $option['title'],
          'description' => $option['description'] ?? NULL,
          'image_fid' => !empty($option['image_fid']) ? (int) $option['image_fid'] : NULL,
          'weight' => (int) $weight,
        ])
        ->execute();
    }

    $this->logger->info('Saved @count options for question @id.', [
      '@count' => count($options),
      '@id' => $questionId,
    ]);

    $this->invalidateCache();
  }

  /**
   * Invalidates all question-related cache entries.
   */
  public function invalidateCache(): void {
    Cache::invalidateTags([self::CACHE_TAG]);
  }

}
