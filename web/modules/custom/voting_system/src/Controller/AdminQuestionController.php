<?php

declare(strict_types=1);

namespace Drupal\voting_system\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\voting_system\Repository\QuestionRepository;
use Drupal\voting_system\Repository\VoteRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Admin controller for listing voting questions.
 */
class AdminQuestionController extends ControllerBase {

  public function __construct(
    private readonly QuestionRepository $questionRepository,
    private readonly VoteRepository $voteRepository,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('voting_system.question_repository'),
      $container->get('voting_system.vote_repository'),
      $container->get('date.formatter'),
    );
  }

  /**
   * Renders the admin question list page.
   */
  public function list(): array {
    $questions = $this->questionRepository->getQuestions();

    $header = [
      ['data' => $this->t('ID'), 'field' => 'id'],
      ['data' => $this->t('Title')],
      ['data' => $this->t('Voting Enabled')],
      ['data' => $this->t('Show Results')],
      ['data' => $this->t('Total Votes')],
      ['data' => $this->t('Status')],
      ['data' => $this->t('Created')],
      ['data' => $this->t('Operations')],
    ];

    $rows = [];
    foreach ($questions as $question) {
      $qId = (int) $question['id'];
      $totalVotes = $this->voteRepository->getTotalVotes($qId);

      $operations = [
        '#type' => 'operations',
        '#links' => [
          'edit' => [
            'title' => $this->t('Edit'),
            'url' => Url::fromRoute('voting_system.question_edit', ['question_id' => $qId]),
          ],
          'delete' => [
            'title' => $this->t('Delete'),
            'url' => Url::fromRoute('voting_system.question_delete', ['question_id' => $qId]),
          ],
          'vote' => [
            'title' => $this->t('View'),
            'url' => Url::fromRoute('voting_system.vote', ['question_id' => $qId]),
          ],
        ],
      ];

      $rows[] = [
        $qId,
        Link::fromTextAndUrl($question['title'], Url::fromRoute('voting_system.question_edit', ['question_id' => $qId])),
        $question['voting_enabled'] ? $this->t('Yes') : $this->t('No'),
        $question['show_results'] ? $this->t('Yes') : $this->t('No'),
        $totalVotes,
        $question['status'] ? $this->t('Published') : $this->t('Unpublished'),
        $this->dateFormatter->format((int) $question['created'], 'short'),
        ['data' => $operations],
      ];
    }

    $build['add_link'] = [
      '#type' => 'link',
      '#title' => $this->t('+ Add Question'),
      '#url' => Url::fromRoute('voting_system.question_add'),
      '#attributes' => ['class' => ['button', 'button--primary', 'button--small']],
    ];

    $build['table'] = [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No voting questions found. <a href=":url">Add one</a>.', [
        ':url' => Url::fromRoute('voting_system.question_add')->toString(),
      ]),
      '#attributes' => ['id' => 'voting-questions-list'],
    ];

    $build['#cache'] = ['max-age' => 0];

    return $build;
  }

}
