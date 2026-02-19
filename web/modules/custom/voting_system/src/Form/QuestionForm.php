<?php

declare(strict_types=1);

namespace Drupal\voting_system\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\voting_system\Repository\QuestionRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for creating and editing voting questions and their options.
 */
class QuestionForm extends FormBase {
  public function __construct(
    private readonly QuestionRepository $questionRepository,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('voting_system.question_repository'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'voting_system_question_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?int $question_id = NULL): array {
    $question = NULL;
    $existingOptions = [];

    if ($question_id) {
      $question = $this->questionRepository->getQuestion($question_id);
      if (!$question) {
        $this->messenger()->addError($this->t('Question not found.'));
        return $form;
      }
      $existingOptions = $this->questionRepository->getOptions($question_id);
    }

    $form['#tree'] = TRUE;
    $form['question_id'] = ['#type' => 'hidden', '#value' => $question_id ?? 0];

    $form['details'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Question Details'),
    ];

    $form['details']['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Question Title'),
      '#default_value' => $question['title'] ?? '',
      '#required' => TRUE,
      '#maxlength' => 512,
    ];

    $form['details']['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#default_value' => $question['description'] ?? '',
      '#rows' => 3,
    ];

    $form['details']['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Published'),
      '#default_value' => $question['status'] ?? 1,
    ];

    $form['details']['voting_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable voting for this question'),
      '#default_value' => $question['voting_enabled'] ?? 1,
      '#description' => $this->t('Uncheck to disable voting without deleting the question.'),
    ];

    $form['details']['show_results'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show vote totals after voting'),
      '#default_value' => $question['show_results'] ?? 1,
      '#description' => $this->t('If unchecked, the total vote count is hidden from users after they vote.'),
    ];

    $numOptions = $form_state->get('num_options');
    if ($numOptions === NULL) {
      $numOptions = max(2, count($existingOptions));
      $form_state->set('num_options', $numOptions);
    }

    $form['options_wrapper'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Answer Options'),
      '#prefix' => '<div id="options-wrapper">',
      '#suffix' => '</div>',
    ];

    $existingOptionsValues = array_values($existingOptions);

    for ($i = 0; $i < $numOptions; $i++) {
      $existing = $existingOptionsValues[$i] ?? [];

      $form['options_wrapper']['options'][$i] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Option @num', ['@num' => $i + 1]),
      ];

      $form['options_wrapper']['options'][$i]['title'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Title'),
        '#default_value' => $existing['title'] ?? '',
        '#maxlength' => 512,
      ];

      $form['options_wrapper']['options'][$i]['description'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Description'),
        '#default_value' => $existing['description'] ?? '',
        '#rows' => 2,
      ];

      $form['options_wrapper']['options'][$i]['image'] = [
        '#type' => 'managed_file',
        '#title' => $this->t('Image'),
        '#upload_location' => 'public://voting_options/',
        '#upload_validators' => [
          'file_validate_extensions' => ['png jpg jpeg gif webp'],
          'file_validate_size' => [5 * 1024 * 1024],
        ],
        '#default_value' => !empty($existing['image_fid']) ? [$existing['image_fid']] : [],
      ];
    }

    $form['options_wrapper']['add_option'] = [
      '#type' => 'submit',
      '#value' => $this->t('+ Add another option'),
      '#submit' => ['::addOptionCallback'],
      '#ajax' => [
        'callback' => '::ajaxOptionsCallback',
        'wrapper' => 'options-wrapper',
      ],
      '#limit_validation_errors' => [],
    ];

    if ($numOptions > 2) {
      $form['options_wrapper']['remove_option'] = [
        '#type' => 'submit',
        '#value' => $this->t('- Remove last option'),
        '#submit' => ['::removeOptionCallback'],
        '#ajax' => [
          'callback' => '::ajaxOptionsCallback',
          'wrapper' => 'options-wrapper',
        ],
        '#limit_validation_errors' => [],
      ];
    }

    $form['actions'] = ['#type' => 'actions'];    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $question_id ? $this->t('Update Question') : $this->t('Save Question'),
      '#button_type' => 'primary',
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => Url::fromRoute('voting_system.admin_questions'),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * AJAX callback for the options wrapper.
   */
  public function ajaxOptionsCallback(array &$form, FormStateInterface $form_state): array {
    return $form['options_wrapper'];
  }

  /**
   * Submit handler to add an option.
   */
  public function addOptionCallback(array &$form, FormStateInterface $form_state): void {
    $form_state->set('num_options', $form_state->get('num_options') + 1);
    $form_state->setRebuild(TRUE);
  }

  /**
   * Submit handler to remove the last option.
   */
  public function removeOptionCallback(array &$form, FormStateInterface $form_state): void {
    $current = $form_state->get('num_options');
    if ($current > 2) {
      $form_state->set('num_options', $current - 1);
    }
    $form_state->setRebuild(TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $options = $form_state->getValue(['options_wrapper', 'options']) ?? [];
    $filledOptions = array_filter($options, fn($o) => !empty(trim($o['title'] ?? '')));

    if (count($filledOptions) < 2) {
      $form_state->setError(
        $form['options_wrapper'],
        $this->t('At least 2 options with titles are required.'),
      );
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $details = $form_state->getValue('details');
    $questionId = (int) $form_state->getValue('question_id');

    $questionData = [
      'title' => trim($details['title']),
      'description' => trim($details['description'] ?? ''),
      'status' => (int) $details['status'],
      'voting_enabled' => (int) $details['voting_enabled'],
      'show_results' => (int) $details['show_results'],
    ];

    if ($questionId) {
      $questionData['id'] = $questionId;
    }

    $savedId = $this->questionRepository->saveQuestion($questionData);

    // Process options.
    $rawOptions = $form_state->getValue(['options_wrapper', 'options']) ?? [];
    $options = [];
    foreach ($rawOptions as $option) {
      if (empty(trim($option['title'] ?? ''))) {
        continue;
      }
      $imageFid = NULL;      if (!empty($option['image'][0])) {
        $imageFid = (int) $option['image'][0];
        // Make the file permanent.
        $file = $this->entityTypeManager->getStorage('file')->load($imageFid);
        if ($file) {
          $file->setPermanent();
          $file->save();
        }
      }
      $options[] = [
        'title' => trim($option['title']),
        'description' => trim($option['description'] ?? ''),
        'image_fid' => $imageFid,
      ];
    }

    $this->questionRepository->saveOptions($savedId, $options);

    $this->messenger()->addStatus($this->t('Question "@title" has been saved.', [
      '@title' => $questionData['title'],
    ]));

    $form_state->setRedirectUrl(Url::fromRoute('voting_system.admin_questions'));
  }

}
