<?php

declare(strict_types=1);

namespace Drupal\voting_system\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Url;
use Drupal\voting_system\Repository\QuestionRepository;
use Drupal\voting_system\Service\VotingService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for casting a vote on a question.
 */
class VoteForm extends FormBase {

  public function __construct(
    private readonly QuestionRepository $questionRepository,
    private readonly VotingService $votingService,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('voting_system.question_repository'),
      $container->get('voting_system.voting_service'),
      $container->get('file_url_generator'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'voting_system_vote_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?int $question_id = NULL): array {
    $question = $question_id ? $this->questionRepository->getQuestion($question_id) : NULL;
    if (!$question) {
      return $form;
    }

    $options = $this->questionRepository->getOptions($question_id);

    $form['question_id'] = ['#type' => 'hidden', '#value' => $question_id];

    $radioOptions = [];
    foreach ($options as $option) {
      $label = $option['title'];
      $radioOptions[(int) $option['id']] = $label;
    }

    $form['option_id'] = [
      '#type' => 'radios',
      '#title' => $this->t('Select your answer'),
      '#options' => $radioOptions,
      '#required' => TRUE,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Submit Vote'),
      '#button_type' => 'primary',
    ];

    $form['#cache'] = [
      'contexts' => ['user'],
      'max-age' => 0,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $questionId = (int) $form_state->getValue('question_id');
    $optionId = (int) $form_state->getValue('option_id');

    if (!$questionId || !$optionId) {
      $form_state->setErrorByName('option_id', $this->t('Please select an option.'));
      return;
    }

    if (!$this->votingService->isVotingGloballyEnabled()) {
      $form_state->setErrorByName('', $this->t('Voting is currently disabled.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $questionId = (int) $form_state->getValue('question_id');
    $optionId = (int) $form_state->getValue('option_id');

    $request = $this->getRequest();

    $result = $this->votingService->castVote(
      questionId: $questionId,
      optionId: $optionId,
      voterToken: NULL,
      ipAddress: $request?->getClientIp(),
    );

    if ($result['success']) {
      $this->messenger()->addStatus($this->t('Your vote has been recorded!'));
      $form_state->setRedirectUrl(Url::fromRoute('voting_system.results', ['question_id' => $questionId]));
    } else {
      if ($result['code'] === 'ALREADY_VOTED') {
        $this->messenger()->addWarning($this->t('You have already voted on this question.'));
        $form_state->setRedirectUrl(Url::fromRoute('voting_system.results', ['question_id' => $questionId]));
      } else {
        $this->messenger()->addError($this->t('@message', ['@message' => $result['message']]));
      }
    }
  }

}
