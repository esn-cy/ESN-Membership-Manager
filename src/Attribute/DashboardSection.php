<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Attribute;

use Attribute;
use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a DashboardSection plugin attribute for the Membership Dashboard.
 *
 * Plugin namespace: Plugin\DashboardSection
 */
#[Attribute(Attribute::TARGET_CLASS)]
class DashboardSection extends Plugin
{
    public readonly ?TranslatableMarkup $label;
    public readonly ?string $icon;
    public readonly int $weight;

    /**
     * Constructs a DashboardSection plugin attribute.
     *
     * @param string $id Unique machine ID and HTML anchor for this section (e.g. 'application', 'estia').
     * @param TranslatableMarkup|null $label Display label shown in the dashboard sidebar navbar.
     * @param string|null $icon Material Symbols Outlined icon ligature name (e.g. 'home', 'wallet').
     * @param int $weight Ordering weight; lower values appear higher in the page and navbar.
     * @param class-string|null $deriver Optional deriver class name.
     */
    public function __construct(
        string              $id,
        ?TranslatableMarkup $label = null,
        ?string             $icon = null,
        int                 $weight = 50,
        ?string             $deriver = null,
    )
    {
        parent::__construct($id, $deriver);
        $this->label = $label;
        $this->icon = $icon;
        $this->weight = $weight;
    }
}
