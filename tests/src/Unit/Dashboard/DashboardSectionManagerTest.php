<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Dashboard;

use ArrayObject;
use Drupal\Component\FileCache\FileCacheFactory;
use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\Cache\NullBackend;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionInterface;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionManager;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionPluginBase;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;
use stdClass;

/**
 * Unit tests for DashboardSectionManager, DashboardSectionPluginBase, and DashboardSection attribute.
 *
 * @covers       \Drupal\esn_membership_manager\Attribute\DashboardSection
 * @covers       \Drupal\esn_membership_manager\Dashboard\DashboardSectionManager
 * @covers       \Drupal\esn_membership_manager\Dashboard\DashboardSectionPluginBase
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder
 * @group esn_membership_manager
 * @noinspection PhpUnnecessaryFullyQualifiedNameInspection
 */
class DashboardSectionManagerTest extends MembershipManagerTestCase
{
    /**
     * Tests real PHP Attribute discovery for EMM's built-in dashboard section plugins.
     */
    public function testDiscoversBuiltInSectionsViaPhpAttributes(): void
    {
        FileCacheFactory::setPrefix('test');
        $moduleRoot = dirname(__DIR__, 4);
        $namespaces = new ArrayObject([
            'Drupal\\esn_membership_manager' => $moduleRoot . '/src',
        ]);

        $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
        $moduleHandler->method('moduleExists')->with('esn_membership_manager')->willReturn(true);
        $moduleHandler->method('getModule')->with('esn_membership_manager')->willReturn($this->createMock(Extension::class));

        $manager = new DashboardSectionManager($namespaces, new NullBackend('test'), $moduleHandler);
        $definitions = $manager->getDefinitions();

        $this->assertArrayHasKey('application', $definitions);
        $this->assertArrayHasKey('wallet', $definitions);
        $this->assertArrayHasKey('guest', $definitions);

        $this->assertSame(10, $definitions['application']['weight']);
        $this->assertSame('assignment_ind', $definitions['application']['icon']);
        $this->assertSame(20, $definitions['wallet']['weight']);
        $this->assertSame('wallet', $definitions['wallet']['icon']);
        $this->assertSame(30, $definitions['guest']['weight']);
        $this->assertSame('group_add', $definitions['guest']['icon']);
    }

    /**
     * Tests lazy caching, filtering, weight/ID sorting, and top quick-action selection.
     */
    public function testGetSectionApplicableSortingAndTopQuickAction(): void
    {
        $application = $this->createMock(ApplicationInterface::class);

        $low = new DashboardQuickAction('Browse', '/browse', 10);
        $high = new DashboardQuickAction('Wallet', '#wallet', 100);
        $mid = new DashboardQuickAction('Pay', '/pay', 80);

        $instances = [
            'zeta' => $this->createFakePlugin('zeta', 20, true, [$low]),
            'hidden' => $this->createFakePlugin('hidden', 5, false, []),
            'beta' => $this->createFakePlugin('beta', 20, true, [$high, $mid]),
            'alpha' => $this->createFakePlugin('alpha', 10, true, []),
        ];

        $manager = $this->getMockBuilder(DashboardSectionManager::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getDefinitions', 'hasDefinition', 'createInstance'])
            ->getMock();

        $manager->method('getDefinitions')->willReturn(array_fill_keys(array_keys($instances), []));
        $manager->method('hasDefinition')->willReturnCallback(static fn(string $id) => isset($instances[$id]));
        $manager->method('createInstance')->willReturnCallback(static fn(string $id) => $instances[$id]);

        $this->assertSame($instances['alpha'], $manager->getSection('alpha'));
        $this->assertSame($instances['alpha'], $manager->getSection('alpha'));
        $this->assertNull($manager->getSection('missing'));

        $applicable = $manager->getApplicableSections($application);
        $ids = array_map(static fn(DashboardSectionInterface $s) => $s->getID(), $applicable);
        $this->assertSame(['alpha', 'beta', 'zeta'], $ids);

        $this->assertSame($high, $manager->getTopQuickAction($application, $applicable));
        $this->assertNull($manager->getTopQuickAction($application, [$instances['alpha']]));

        $this->assertSame('Alpha', (string)$instances['alpha']->getNavItem($application)->label);
        $this->assertSame('star', $instances['alpha']->getNavItem($application)->icon);
        $this->assertSame('alpha', $instances['alpha']->build($application, $this->createMock(FormStateInterface::class))->getID());
    }

    /**
     * Tests getSection() returns null when plugin instantiation throws PluginException.
     */
    public function testGetSectionReturnsNullOnPluginException(): void
    {
        $manager = $this->getMockBuilder(DashboardSectionManager::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['hasDefinition', 'createInstance'])
            ->getMock();

        $manager->method('hasDefinition')->with('broken')->willReturn(true);
        $manager->method('createInstance')->with('broken')->willThrowException(new PluginException('Failed'));

        $this->assertNull($manager->getSection('broken'));
    }

    /**
     * Tests getSection() returns null when created instance does not implement DashboardSectionInterface.
     */
    public function testGetSectionReturnsNullForInvalidPluginInstance(): void
    {
        $manager = $this->getMockBuilder(DashboardSectionManager::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['hasDefinition', 'createInstance'])
            ->getMock();

        $manager->method('hasDefinition')->with('invalid')->willReturn(true);
        $manager->method('createInstance')->with('invalid')->willReturn(new stdClass());

        $this->assertNull($manager->getSection('invalid'));
    }

    /**
     * Tests DashboardSectionPluginBase default create(), missing nav metadata, and default getQuickActions().
     */
    public function testPluginBaseDefaults(): void
    {
        $application = $this->createMock(ApplicationInterface::class);

        $pluginClass = new class ([], 'minimal', []) extends DashboardSectionPluginBase {
            public function isApplicable(ApplicationInterface $application): bool
            {
                return true;
            }

            public function build(ApplicationInterface $application, FormStateInterface $form_state): DashboardSectionBuilder
            {
                return $this->createSection('Minimal');
            }
        };

        $created = $pluginClass::create($this->container, [], 'minimal', []);

        $this->assertInstanceOf(DashboardSectionPluginBase::class, $created);
        $this->assertSame('minimal', $created->getID());
        $this->assertSame(50, $created->getWeight());
        $this->assertNull($created->getNavItem($application));
        $this->assertSame([], $created->getQuickActions($application));
    }

    /**
     * @param DashboardQuickAction[] $quickActions
     */
    private function createFakePlugin(
        string $id,
        int    $weight,
        bool   $applicable,
        array  $quickActions,
    ): DashboardSectionPluginBase
    {
        $definition = [
            'id' => $id,
            'label' => ucfirst($id),
            'icon' => 'star',
            'weight' => $weight,
        ];

        return new class ([], $id, $definition, $applicable, $quickActions) extends DashboardSectionPluginBase {
            /** @param DashboardQuickAction[] $quickActions */
            public function __construct(
                array                  $configuration,
                string                 $plugin_id,
                array                  $plugin_definition,
                private readonly bool  $applicable,
                private readonly array $quickActions,
            )
            {
                parent::__construct($configuration, $plugin_id, $plugin_definition);
            }

            public function isApplicable(ApplicationInterface $application): bool
            {
                return $this->applicable;
            }

            public function getQuickActions(ApplicationInterface $application): array
            {
                return $this->quickActions;
            }

            public function build(ApplicationInterface $application, FormStateInterface $form_state): DashboardSectionBuilder
            {
                return $this->createSection($this->getID());
            }
        };
    }
}
