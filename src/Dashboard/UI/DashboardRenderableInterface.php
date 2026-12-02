<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard\UI;

/**
 * Interface for Dashboard UI builder objects that convert into Drupal render arrays.
 */
interface DashboardRenderableInterface
{
    /**
     * Converts this component into a Drupal render array.
     *
     * @return array<string, mixed>
     */
    public function toRenderArray(): array;
}
