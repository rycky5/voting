<?php

declare(strict_types=1);

namespace Drupal\voting_system\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\voting_system\Repository\QuestionRepository;
use Drupal\voting_system\Repository\VoteRepository;
use Drupal\voting_system\Service\VotingService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for public-facing voting pages.
 */
class VotingController extends ControllerBase {

  public function __construct(
    private readonly QuestionRepository $questionRepository,
    private readonly VoteRepository $voteRepository,
    private readonly VotingService $votingService,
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
      $container->get('file_url_generator'),
    );
  }

  /**
   * Displays a question and its voting form, or results if already voted.
   */
  public function vote(int $question_id, Request $request): array|RedirectResponse {
    if (!$this->votingService->isVotingGloballyEnabled()) {
      $this->messenger()->addWarning($this->t('Voting is currently disabled.'));
      return $this->redirect('<front>');
    }

    $question = $this->questionRepository->getQuestion($question_id);
    if (!$question || !(bool) $question['status']) {
      $this->messenger()->addError($this->t('Question not found.'));
      return $this->redirect('<front>');
    }

    $uid = (int) $this->currentUser()->id();
    $hasVoted = $this->voteRepository->hasVoted($question_id, $uid);

    if ($hasVoted) {
      return $this->redirect('voting_system.results', ['question_id' => $question_id]);
    }

    $form = $this->formBuilder()->getForm(
      '\Drupal\voting_system\Form\VoteForm',
      $question_id,
    );    return [
      '#theme'    => 'voting_question',
      '#question' => $question,
      '#options'  => $this->getOptionsWithImages($question_id),
      '#voted'    => FALSE,
      '#form'     => $form,
      '#attached' => ['library' => ['voting_system/voting_ui']],
      '#cache'    => ['max-age' => 0],
    ];
  }

  /**
   * Displays voting results for a question.
   */
  public function results(int $question_id): array|RedirectResponse {
    $question = $this->questionRepository->getQuestion($question_id);
    if (!$question || !(bool) $question['status']) {
      $this->messenger()->addError($this->t('Question not found.'));
      return $this->redirect('<front>');
    }

    $uid = (int) $this->currentUser()->id();
    $hasVoted = $this->voteRepository->hasVoted($question_id, $uid);

    if (!$hasVoted && !(bool) $question['show_results']) {
      $this->messenger()->addWarning($this->t('You must vote to see results.'));
      return $this->redirect('voting_system.vote', ['question_id' => $question_id]);
    }

    $results = $this->votingService->getResults($question_id);

    return [
      '#theme' => 'voting_results',
      '#question' => $question,
      '#results' => $results,
      '#total_votes' => $results['total_votes'] ?? 0,
      '#show_results' => $results['show_results'],
      '#attached' => ['library' => ['voting_system/voting_ui']],
      '#cache' => [
        'max-age' => 0,
      ],
    ];
  }

  /**
   * Returns options enriched with image URLs.
   */
  private function getOptionsWithImages(int $questionId): array {
    $options = $this->questionRepository->getOptions($questionId);
    foreach ($options as &$option) {
      if (!empty($option['image_fid'])) {
        $file = $this->entityTypeManager()->getStorage('file')->load($option['image_fid']);
        if ($file) {
          $option['image_url'] = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
        }
      }
    }
    return $options;
  }

}
