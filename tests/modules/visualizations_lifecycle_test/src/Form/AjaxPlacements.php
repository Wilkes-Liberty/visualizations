<?php

declare(strict_types=1);

namespace Drupal\visualizations_lifecycle_test\Form;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Replaces, removes and restores example placements through Drupal AJAX.
 */
final class AjaxPlacements extends FormBase {

  /**
   * Constructs the AJAX fixture form.
   */
  public function __construct(protected BlockManagerInterface $blocks) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('plugin.manager.block'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'visualizations_lifecycle_test_ajax';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $alpha = $form_state->get('alpha') ?? 'original';
    $beta = $form_state->get('beta') ?? 'present';
    $form['alpha'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'lifecycle-alpha-slot'],
    ];
    if ($alpha !== 'removed') {
      $form['alpha']['item'] = $this->placement(
        'alpha',
        $alpha === 'replaced' ? 'Replaced alpha summary.' : 'Original alpha summary.',
      );
    }
    $form['beta'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'lifecycle-beta-slot'],
    ];
    if ($beta !== 'removed') {
      $form['beta']['item'] = $this->placement('beta', 'Original beta summary.');
    }
    $form['replace_alpha'] = [
      '#type' => 'submit',
      '#value' => $this->t('Replace alpha'),
      '#ajax' => [
        'callback' => '::alphaSlot',
        'wrapper' => 'lifecycle-alpha-slot',
      ],
      '#submit' => ['::replaceAlpha'],
    ];
    $form['remove_beta'] = [
      '#type' => 'submit',
      '#value' => $this->t('Remove beta'),
      '#ajax' => [
        'callback' => '::betaSlot',
        'wrapper' => 'lifecycle-beta-slot',
      ],
      '#submit' => ['::removeBeta'],
    ];
    $form['reattach_beta'] = [
      '#type' => 'submit',
      '#value' => $this->t('Reattach beta'),
      '#ajax' => [
        'callback' => '::betaSlot',
        'wrapper' => 'lifecycle-beta-slot',
      ],
      '#submit' => ['::reattachBeta'],
    ];
    return $form;
  }

  /**
   * Returns the Alpha wrapper after an AJAX rebuild.
   */
  public function alphaSlot(array &$form, FormStateInterface $form_state): array {
    return $form['alpha'];
  }

  /**
   * Returns the Beta wrapper after an AJAX rebuild.
   */
  public function betaSlot(array &$form, FormStateInterface $form_state): array {
    return $form['beta'];
  }

  /**
   * Replaces the Alpha placement with a new instance of the same provider.
   */
  public function replaceAlpha(array &$form, FormStateInterface $form_state): void {
    $form_state->set('alpha', 'replaced')->setRebuild();
  }

  /**
   * Removes the Beta placement so detach can release its resources.
   */
  public function removeBeta(array &$form, FormStateInterface $form_state): void {
    $form_state->set('beta', 'removed')->setRebuild();
  }

  /**
   * Restores the Beta placement after a removal.
   */
  public function reattachBeta(array &$form, FormStateInterface $form_state): void {
    $form_state->set('beta', 'present')->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Dedicated AJAX submit handlers rebuild the placement slots.
  }

  /**
   * Builds one example placement for the selected provider.
   */
  private function placement(string $kind, string $alternative): array {
    return $this->blocks->createInstance('lifecycle_' . $kind, [
      'alternative' => $alternative,
      'loading' => 'request',
    ])->build();
  }

}
