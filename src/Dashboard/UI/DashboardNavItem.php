<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard\UI;

use Drupal\Component\Render\MarkupInterface;

/**
 * Value object describing a section's entry in the dashboard sidebar navbar.
 */
readonly class DashboardNavItem
{
    public string|MarkupInterface $label;
    public string $icon;
    public ?int $badgeCount;
    public bool $hasAlert;


    /**
     * Constructs a DashboardNavItem.
     *
     * @param string|MarkupInterface $label Display label shown in the sidebar navigation.
     * @param string $icon Material Symbols Outlined icon ligature name.
     * @param int|null $badgeCount Optional positive count displayed as a pill badge next to the label.
     * @param bool $hasAlert Whether to display an attention indicator dot instead of a count badge.
     */
    public function __construct(
        string|MarkupInterface $label,
        string                 $icon,
        ?int                   $badgeCount = null,
        bool                   $hasAlert = false,
    )
    {
        $this->label = $label;
        $this->icon = $icon;
        $this->badgeCount = $badgeCount;
        $this->hasAlert = $hasAlert;
    }
}
