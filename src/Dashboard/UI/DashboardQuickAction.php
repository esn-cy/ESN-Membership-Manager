<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard\UI;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Url;

/**
 * Value object describing a candidate Quick Action button for the dashboard overview.
 */
readonly class DashboardQuickAction
{
    /**
     * Constructs a DashboardQuickAction.
     *
     * @param string|MarkupInterface $label Button label displayed in the Overview Quick Actions card.
     * @param Url|string $href Target URL or in-page anchor (e.g. '#wallet').
     * @param int $priority Selection priority; the dashboard displays the single action with the highest value.
     * @param string|null $icon Optional Material Symbols Outlined icon ligature name.
     * @param bool $external Whether the link should open in a new tab with rel="noopener noreferrer".
     */
    public function __construct(
        public string|MarkupInterface $label,
        public Url|string             $href,
        public int                    $priority = 0,
        public ?string                $icon = null,
        public bool                   $external = false,
    )
    {
    }

    /**
     * Resolves the action's target URL as a string.
     */
    public function getHrefString(): string
    {
        return $this->href instanceof Url ? $this->href->toString() : $this->href;
    }
}
