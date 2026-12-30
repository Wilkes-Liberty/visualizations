<?php

declare(strict_types=1);

namespace Drupal\visualizations_app\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\visualizations_app\Runtime;

/**
 * Controls the public launch switch separately from host provisioning.
 */
final class Settings extends ConfigFormBase {

  /**
   * Provides roles for the optional application gate.
   */
  protected EntityTypeManagerInterface $manager;

  /**
   * Whether role checks are available.
   */
  protected bool $available;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $form = new static($container->get('config.factory'), $container->get('config.typed'));
    $form->manager = $container->get('entity_type.manager');
    $form->available = $container->has('plugin.manager.file_gate.gate_method');
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'visualizations_app_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['visualizations_app.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $active = $this->configFactory()->get('visualizations_app.settings');
    $options = Runtime::configuration();
    $form['host'] = [
      '#type' => 'item',
      '#title' => $this->t('Isolated application host'),
      '#plain_text' => $options
        ? $this->t('Configured for @origin. Preview a package to check browser access.', ['@origin' => $options['origin']])
        : $this->t('Ask your deployment team to configure a separate host and private application storage before opening a preview.'),
    ];
    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Allow new launches of published applications'),
      '#description' => $this->t('Grant review permission only to trusted publishers. An application can run its own JavaScript. Pausing new launches leaves summaries visible. Changing launch access ends existing file sessions.'),
      '#default_value' => $active->get('enabled'),
    ];
    $form['protected'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Protect each application file request'),
      '#description' => $this->t('Require sign-in and the Open protected interactive applications permission. Each file request checks the session and current access in Drupal. Requires database sessions and browser support for secure cookies in frames. Public summaries follow Media access.'),
      '#default_value' => $active->get('protected'),
    ];
    $roles = [];
    foreach ($this->manager->getStorage('user_role')->loadMultiple() as $role) {
      if ($role->id() !== 'anonymous') {
        $roles[$role->id()] = $role->label();
      }
    }
    $selected = $active->get('gate_roles') ?? [];
    foreach ($selected as $role) {
      $roles[$role] ??= $this->t('Missing role (@role)', ['@role' => $role]);
    }
    $available = $this->available;
    $form['gate_roles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Additional role restrictions with File Gate'),
      '#description' => $available
        ? $this->t('Select any roles that may open the application. Choosing a role also requires sign-in, the Open protected interactive applications permission for visitors and a live check on every file request. Reviewers must also have a listed role. Leave all roles unchecked to use Drupal permissions alone.')
        : $this->t('Enable File Gate to add a role check. If saved roles exist, visitor launches are blocked until File Gate is available or you clear those roles.'),
      '#options' => $roles,
      '#disabled' => !$available && !$selected,
      '#default_value' => $selected,
    ];
    $form['minutes'] = [
      '#type' => 'number',
      '#title' => $this->t('Minutes to allow file requests after opening'),
      '#description' => $this->t('After this time, reopen the application to request more files. This cannot recall data already downloaded.'),
      '#default_value' => $active->get('minutes'),
      '#min' => 1,
      '#max' => 60,
      '#required' => TRUE,
    ];
    foreach (['enabled', 'minutes', 'protected', 'gate_roles'] as $key) {
      if ($active->hasOverrides($key)) {
        $form[$key]['#disabled'] = TRUE;
        $form[$key]['#description'] = $this->t('Your deployment manages this setting.');
      }
    }
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config('visualizations_app.settings');
    $active = $this->configFactory()->get('visualizations_app.settings');
    foreach (['enabled', 'minutes', 'protected', 'gate_roles'] as $key) {
      if (!$active->hasOverrides($key)) {
        $value = $form_state->getValue($key);
        $config->set($key, match ($key) {
          'gate_roles' => array_values(array_filter((array) $value)),
          'minutes' => (int) $value,
          default => (bool) $value,
        });
      }
    }
    $config->save();
    parent::submitForm($form, $form_state);
  }

}
