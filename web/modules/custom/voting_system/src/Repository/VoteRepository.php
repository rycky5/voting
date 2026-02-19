<?php

declare(strict_types=1);

namespace Drupal\voting_system\Repository;

use Drupal\Core\Database\Connection;
use Drupal\Component\Datetime\TimeInterface;
use Psr\Log\LoggerInterface;

/**
 * Repository for votes.
 */
class VoteRepository {

  public function __construct(
    private readonly Connection $database,
    private readonly LoggerInterface $logger,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Checks if a user has already voted on a question.
   */
  public function hasVoted(int $questionId, int $uid, ?string $voterToken = NULL): bool {
    $query = $this->database->select('voting_vote', 'v')
      ->fields('v', ['id'])
      ->condition('v.question_id', $questionId);

    if ($uid > 0) {
      $query->condition('v.uid', $uid);
    } elseif ($voterToken) {
      $query->condition('v.voter_token', $voterToken);    } else {
      return FALSE;
    }

    return (bool) $query->execute()->fetchField();
  }

  /**
   * Records a vote. Returns FALSE if already voted (concurrency-safe).
   */
  public function recordVote(
    int $questionId,
    int $optionId,
    int $uid,
    ?string $voterToken,
    ?string $ipAddress,
  ): bool {
    try {
      $now = $this->time->getRequestTime();

      if ($uid > 0) {
        $stmt = $this->database->query(
          'INSERT INTO {voting_vote}
            (question_id, option_id, uid, voter_token, ip_address, created)
           SELECT :question_id, :option_id, :uid, NULL, :ip_address, :created
           WHERE NOT EXISTS (
             SELECT 1 FROM {voting_vote}
             WHERE uid = :uid2 AND question_id = :question_id2
           )',
          [
            ':question_id'  => $questionId,
            ':option_id'    => $optionId,
            ':uid'          => $uid,
            ':ip_address'   => $ipAddress,
            ':created'      => $now,
            ':uid2'         => $uid,
            ':question_id2' => $questionId,
          ]
        );
      }
      else {
        $stmt = $this->database->query(
          'INSERT IGNORE INTO {voting_vote}
            (question_id, option_id, uid, voter_token, ip_address, created)
           VALUES (:question_id, :option_id, 0, :voter_token, :ip_address, :created)',
          [
            ':question_id' => $questionId,
            ':option_id'   => $optionId,
            ':voter_token' => $voterToken,
            ':ip_address'  => $ipAddress,
            ':created'     => $now,
          ]
        );
      }

      $rowsAffected = $stmt->rowCount();

      if ($rowsAffected === 0) {
        $this->logger->warning(
          'Duplicate vote blocked: question @q, user @u, token @t.',
          ['@q' => $questionId, '@u' => $uid, '@t' => $voterToken ?? 'n/a']
        );
        return FALSE;
      }

      $this->logger->info('Vote recorded: question @q, option @o, user @u.', [
        '@q' => $questionId,
        '@o' => $optionId,
        '@u' => $uid,
      ]);

      return TRUE;
    }
    catch (\Exception $e) {
      $this->logger->error('Failed to record vote: @message', ['@message' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Returns vote counts per option keyed by option_id.
   */
  public function getResults(int $questionId): array {
    $query = $this->database->select('voting_vote', 'v')
      ->condition('v.question_id', $questionId);
    $query->addField('v', 'option_id');
    $query->addExpression('COUNT(v.id)', 'vote_count');
    $query->groupBy('v.option_id');

    $counts = [];
    foreach ($query->execute()->fetchAll(\PDO::FETCH_ASSOC) as $row) {
      $counts[(int) $row['option_id']] = (int) $row['vote_count'];
    }
    return $counts;
  }

  /**
   * Returns total vote count for a question.
   */
  public function getTotalVotes(int $questionId): int {
    return (int) $this->database->select('voting_vote', 'v')
      ->condition('v.question_id', $questionId)
      ->countQuery()
      ->execute()
      ->fetchField();
  }

  /**
   * Returns the option voted by a specific user.
   *
   * @param int $questionId
   *   The question ID.
   * @param int $uid
   *   The user ID.
   * @param string|null $voterToken
   *   Anonymous voter token.
   *
   * @return int|null
   *   The voted option ID or NULL.
   */
  public function getUserVote(int $questionId, int $uid, ?string $voterToken = NULL): ?int {
    $query = $this->database->select('voting_vote', 'v')
      ->fields('v', ['option_id'])
      ->condition('v.question_id', $questionId);

    if ($uid > 0) {
      $query->condition('v.uid', $uid);
    } elseif ($voterToken) {
      $query->condition('v.voter_token', $voterToken);
    } else {
      return NULL;
    }

    $result = $query->execute()->fetchField();
    return $result !== FALSE ? (int) $result : NULL;
  }

}
