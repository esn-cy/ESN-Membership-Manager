<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard;

use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\esn_membership_manager\Attribute\DashboardSection;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Traversable;

/**
 * Plugin manager discovering #[DashboardSection] plugins under Plugin\DashboardSection.
 */
class DashboardSectionManager extends DefaultPluginManager
{
    /** @var array<string, DashboardSectionInterface> */
    private array $instances = [];

    /**
     * @param Traversable<string, string> $namespaces
     */
    public function __construct(
        Traversable            $namespaces,
        CacheBackendInterface  $cache_backend,
        ModuleHandlerInterface $module_handler,
    )
    {
        parent::__construct(
            'Plugin/DashboardSection',
            $namespaces,
            $module_handler,
            DashboardSectionInterface::class,
            DashboardSection::class,
        );
        $this->alterInfo('membership_dashboard_section_info');
        $this->setCacheBackend($cache_backend, 'membership_dashboard_section_plugins');
    }

    /**
     * Lazily instantiates and caches a dashboard section plugin by ID.
     */
    public function getSection(string $id): ?DashboardSectionInterface
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (!$this->hasDefinition($id)) {
            return null;
        }

        try {
            $instance = $this->createInstance($id);
        } catch (PluginException) {
            return null;
        }

        if (!$instance instanceof DashboardSectionInterface) {
            return null;
        }

        $this->instances[$id] = $instance;
        return $instance;
    }

    /**
     * Discovers, instantiates, filters, and sorts all applicable dashboard section plugins.
     *
     * @return DashboardSectionInterface[]
     */
    public function getApplicableSections(ApplicationInterface $application): array
    {
        $applicable = [];

        foreach (array_keys($this->getDefinitions()) as $pluginID) {
            $section = $this->getSection((string)$pluginID);
            if ($section !== null && $section->isApplicable($application)) {
                $applicable[] = $section;
            }
        }

        usort(
            $applicable,
            static fn(DashboardSectionInterface $a, DashboardSectionInterface $b): int => ($a->getWeight() <=> $b->getWeight()) ?: strcmp($a->getID(), $b->getID()),
        );

        return $applicable;
    }

    /**
     * Aggregates Quick Actions from the given sections and returns the highest-priority one.
     *
     * @param DashboardSectionInterface[] $sections
     */
    public function getTopQuickAction(ApplicationInterface $application, array $sections): ?DashboardQuickAction
    {
        $top = null;

        foreach ($sections as $section) {
            foreach ($section->getQuickActions($application) as $action) {
                if ($top === null || $action->priority > $top->priority) {
                    $top = $action;
                }
            }
        }

        return $top;
    }
}
