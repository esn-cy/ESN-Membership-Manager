<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard\UI;

/**
 * Visual variants for DashboardBadge components.
 */
enum BadgeVariant: string
{
    case Success = 'success';
    case Warning = 'warning';
    case Error = 'error';
    case Info = 'info';

    /**
     * Returns the default Material Symbols Outlined icon for this variant.
     */
    public function defaultIcon(): string
    {
        return match ($this) {
            self::Success => 'check_circle',
            self::Warning => 'warning_amber',
            self::Error => 'cancel',
            self::Info => 'info',
        };
    }
}
