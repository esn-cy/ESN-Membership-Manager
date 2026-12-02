<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard\UI;

use Drupal\Component\Render\MarkupInterface;

/**
 * Renderable status badge for dashboard panels and tables.
 */
class DashboardBadge implements DashboardRenderableInterface
{
    private string|MarkupInterface $label;
    private BadgeVariant $variant;
    private string $icon;

    /**
     * Constructs a DashboardBadge.
     *
     * @param string|MarkupInterface $label Badge text label.
     * @param BadgeVariant $variant Visual badge variant.
     * @param string|null $icon Material Symbols Outlined icon name; null uses $variant->defaultIcon(), empty string
     *                          omits the icon.
     */
    public function __construct(
        string|MarkupInterface $label,
        BadgeVariant           $variant,
        ?string                $icon = null,
    )
    {
        $this->label = $label;
        $this->variant = $variant;
        $this->icon = $icon ?? $variant->defaultIcon();
    }

    /**
     * {@inheritDoc}
     */
    public function toRenderArray(): array
    {
        return [
            '#type' => 'inline_template',
            '#template' => '<span class="badge badge-{{ variant }}">{% if icon %}<span class="material-symbols-outlined">{{ icon }}</span> {% endif %}{{ label }}</span>',
            '#context' => [
                'variant' => $this->variant->value,
                'icon' => $this->icon,
                'label' => $this->label,
            ],
        ];
    }
}
