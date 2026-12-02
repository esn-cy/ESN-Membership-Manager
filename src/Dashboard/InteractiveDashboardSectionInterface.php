<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard;

use Drupal\Core\Form\FormStateInterface;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;

/**
 * Extension interface for dashboard sections that handle form validation and submission actions.
 */
interface InteractiveDashboardSectionInterface extends DashboardSectionInterface
{
    /**
     * Validates a form action dispatched from this section.
     *
     * @param array<string, mixed> $form
     */
    public function validateAction(
        string               $action,
        array                &$form,
        FormStateInterface   $form_state,
        ApplicationInterface $application,
    ): void;

    /**
     * Handles submission of a form action dispatched from this section.
     *
     * @param array<string, mixed> $form
     */
    public function submitAction(
        string               $action,
        array                &$form,
        FormStateInterface   $form_state,
        ApplicationInterface $application,
    ): void;
}
