<?php

declare(strict_types=1);

namespace Drupal\voting_system\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\voting_system\Repository\QuestionRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirmation form for deleting a voting question.
 */
class QuestionDeleteForm extends ConfirmFormBase {

  private ?array $question = NULL;

  public function __construct(
    private readonly QuestionRepository $questionRepository,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('voting_system.question_repository'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'voting_system_question_delete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?int $question_id = NULL): array {
    $this->question = $question_id ? $this->questionRepository->getQuestion($question_id) : NULL;

    if (!$this->question) {
      $this->messenger()->addError($this->t('Question not found.'));
      return $form;
    }

    $form['question_id'] = ['#type' => 'hidden', '#value' => $question_id];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): \Drupal\Core\StringTranslation\TranslatableMarkup {
    return $this->t('Are you sure you want to delete the question "@title"?', [
      '@title' => $this->question['title'] ?? '',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): \Drupal\Core\StringTranslation\TranslatableMarkup {
    return $this->t('This will permanently delete the question, all its options, and all recorded votes. This action cannot be undone.');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('voting_system.admin_questions');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $questionId = (int) $form_state->getValue('question_id');
    $this->questionRepository->deleteQuestion($questionId);

    $this->messenger()->addStatus($this->t('The voting question and all its data have been deleted.'));
    $form_state->setRedirectUrl(Url::fromRoute('voting_system.admin_questions'));
  }

}
