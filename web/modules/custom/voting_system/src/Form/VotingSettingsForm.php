<?php

declare(strict_types=1);

namespace Drupal\voting_system\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Global settings form for the Voting System.
 */
class VotingSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['voting_system.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'voting_system_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('voting_system.settings');

    $form['voting_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable voting globally'),
      '#description' => $this->t('Uncheck to disable ALL voting system functionality, both CMS interface and external API.'),
      '#default_value' => $config->get('voting_enabled'),
    ];

    $form['api_settings'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('External API Settings'),
    ];

    $form['api_settings']['api_key_required'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Require API key for external API access'),
      '#default_value' => $config->get('api_key_required'),
      '#description' => $this->t('If enabled, all external API requests must include a valid API key via the <code>X-API-Key</code> header or <code>Authorization: Bearer &lt;key&gt;</code>.'),
    ];

    $form['api_settings']['api_key'] = [
      '#type' => 'textfield',
      '#title' => $this->t('API Key'),
      '#default_value' => $config->get('api_key'),
      '#description' => $this->t('The secret key for external API authentication. Leave empty to auto-generate.'),
      '#states' => [
        'visible' => [
          ':input[name="api_key_required"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['api_settings']['generate_key'] = [
      '#type' => 'submit',
      '#value' => $this->t('Generate new API key'),
      '#submit' => ['::generateApiKey'],
      '#limit_validation_errors' => [],
      '#states' => [
        'visible' => [
          ':input[name="api_key_required"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['votes_per_page'] = [
      '#type' => 'number',
      '#title' => $this->t('Results per page (admin)'),
      '#default_value' => $config->get('votes_per_page') ?? 25,
      '#min' => 5,
      '#max' => 200,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Submit handler to generate a new API key.
   */
  public function generateApiKey(array &$form, FormStateInterface $form_state): void {
    $newKey = bin2hex(random_bytes(32));
    $this->config('voting_system.settings')
      ->set('api_key', $newKey)
      ->save();
    $this->messenger()->addStatus($this->t('New API key generated: <code>@key</code>', ['@key' => $newKey]));
    $form_state->setRebuild(TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('voting_system.settings')
      ->set('voting_enabled', (bool) $form_state->getValue('voting_enabled'))
      ->set('api_key_required', (bool) $form_state->getValue('api_key_required'))
      ->set('api_key', trim($form_state->getValue('api_key') ?? ''))
      ->set('votes_per_page', (int) $form_state->getValue('votes_per_page'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
