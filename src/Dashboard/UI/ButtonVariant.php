<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard\UI;

/**
 * Visual CSS class variants for dashboard buttons.
 */
enum ButtonVariant: string
{
    case Primary = 'main-button';
    case Secondary = 'secondary-button';
    case Error = 'error-button';
}
