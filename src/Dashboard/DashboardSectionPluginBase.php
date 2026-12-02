<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard;

use Drupal\Component\Plugin\PluginBase;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for DashboardSection plugins.
 *
 * Reads id, weight, label, and icon automatically from the #[DashboardSection] attribute, and implements
 * ContainerFactoryPluginInterface with a default create() factory so subclasses only need to override create() when
 * injecting services.
 */
abstract class DashboardSectionPluginBase extends PluginBase implements DashboardSectionInterface, ContainerFactoryPluginInterface
{
    use StringTranslationTrait;

    /**
     * {@inheritDoc}
     */
    public static function create(
        ContainerInterface $container,
        array              $configuration, $plugin_id, $plugin_definition,
    ): static
    {
        return new static($configuration, $plugin_id, $plugin_definition);
    }

    /**
     * {@inheritDoc}
     */
    public function getID(): string
    {
        return $this->getPluginId();
    }

    /**
     * {@inheritDoc}
     */
    public function getWeight(): int
    {
        return (int)($this->pluginDefinition['weight'] ?? 50);
    }

    /**
     * {@inheritDoc}
     */
    public function getNavItem(ApplicationInterface $application): ?DashboardNavItem
    {
        $label = $this->pluginDefinition['label'] ?? null;
        $icon = $this->pluginDefinition['icon'] ?? null;

        if (empty($label) || empty($icon)) {
            return null;
        }

        return new DashboardNavItem(
            label: $label,
            icon: (string)$icon,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function getQuickActions(ApplicationInterface $application): array
    {
        return [];
    }

    /**
     * Convenience factory to start building this plugin's DashboardSectionBuilder.
     */
    protected function createSection(string|MarkupInterface $title): DashboardSectionBuilder
    {
        return new DashboardSectionBuilder($this->getID(), $title);
    }
}
