<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;

/**
 * Contract for DashboardSection plugins discovered via #[DashboardSection].
 */
interface DashboardSectionInterface extends PluginInspectionInterface
{
    /**
     * Unique machine ID and HTML anchor for this section (e.g. 'application', 'estia').
     */
    public function getID(): string;

    /**
     * Ordering weight; lower values appear higher on the dashboard and in navigation.
     */
    public function getWeight(): int;

    /**
     * Whether this section should be rendered and navigable for the given application.
     */
    public function isApplicable(ApplicationInterface $application): bool;

    /**
     * Navigation item metadata for the collapsible sidebar, or null to omit from navigation.
     */
    public function getNavItem(ApplicationInterface $application): ?DashboardNavItem;

    /**
     * Candidate overview Quick Actions; the dashboard selects the single highest-priority action.
     *
     * @return DashboardQuickAction[]
     */
    public function getQuickActions(ApplicationInterface $application): array;

    /**
     * Builds the DashboardSectionBuilder UI object for rendering.
     */
    public function build(ApplicationInterface $application, FormStateInterface $form_state): DashboardSectionBuilder;
}
