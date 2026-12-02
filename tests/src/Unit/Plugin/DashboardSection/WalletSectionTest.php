<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Plugin\DashboardSection;

use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\esn_membership_manager\Entity\Application\Application;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Plugin\DashboardSection\WalletSection;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;
use Exception;

/**
 * Unit tests for WalletSection plugin.
 *
 * @covers       \Drupal\esn_membership_manager\Plugin\DashboardSection\WalletSection
 * @uses         \Drupal\esn_membership_manager\Config\MembershipSettings
 * @uses         \Drupal\esn_membership_manager\Dashboard\DashboardSectionPluginBase
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardPanel
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder
 * @group esn_membership_manager
 * @noinspection PhpUnnecessaryFullyQualifiedNameInspection
 */
class WalletSectionTest extends MembershipManagerTestCase
{
    private const array PLUGIN_DEFINITION = [
        'id' => 'wallet',
        'label' => 'Digital Wallets',
        'icon' => 'wallet',
        'weight' => 20,
    ];

    /**
     * Tests metadata, applicability when enabled, nav item, and quick action priority.
     * @throws Exception
     */
    public function testApplicabilityAndMetadata(): void
    {
        $configFactory = $this->getConfigFactoryStub([
            MembershipSettings::getConfigName() => [
                'switch_google_wallet' => true,
                'switch_apple_wallet' => false,
            ],
        ]);
        $this->container->set('config.factory', $configFactory);

        $section = WalletSection::create($this->container, [], 'wallet', self::PLUGIN_DEFINITION);
        $section->setStringTranslation($this->container->get('string_translation'));

        $this->assertSame('wallet', $section->getID());
        $this->assertSame(20, $section->getWeight());

        $approved = $this->createMock(Application::class);
        $approved->method('isApproved')->willReturn(true);
        $this->assertTrue($section->isApplicable($approved));

        $pending = $this->createMock(Application::class);
        $pending->method('isApproved')->willReturn(false);
        $this->assertFalse($section->isApplicable($pending));

        $nav = $section->getNavItem($approved);
        $this->assertSame('wallet', $nav->icon);

        $actions = $section->getQuickActions($approved);
        $this->assertCount(1, $actions);
        $this->assertSame('#wallet', $actions[0]->getHrefString());
        $this->assertSame(100, $actions[0]->priority);
    }

    /**
     * Tests section is not applicable when both Google and Apple Wallet switches are disabled.
     */
    public function testNotApplicableWhenBothWalletsDisabled(): void
    {
        $configFactory = $this->getConfigFactoryStub([
            MembershipSettings::getConfigName() => [
                'switch_google_wallet' => false,
                'switch_apple_wallet' => false,
            ],
        ]);
        $this->container->set('config.factory', $configFactory);

        $section = WalletSection::create($this->container, [], 'wallet', self::PLUGIN_DEFINITION);
        $approved = $this->createMock(Application::class);
        $approved->method('isApproved')->willReturn(true);

        $this->assertFalse($section->isApplicable($approved));
    }

    /**
     * Tests build() renders both pass and ESNcard columns when paid, and pass-only when unpaid.
     * @throws Exception
     */
    public function testBuildIncludesCardColumnOnlyWhenPaid(): void
    {
        $this->registerUrlGeneratorStub();

        $configFactory = $this->getConfigFactoryStub([
            MembershipSettings::getConfigName() => [
                'switch_google_wallet' => true,
                'switch_apple_wallet' => true,
                'pass_name' => 'ESN Pass',
            ],
        ]);
        $this->container->set('config.factory', $configFactory);

        $section = WalletSection::create($this->container, [], 'wallet', self::PLUGIN_DEFINITION);
        $section->setStringTranslation($this->container->get('string_translation'));

        $paidApp = $this->createMock(Application::class);
        $paidApp->method('isPaid')->willReturn(true);
        $paidApp->method('getValue')->willReturnMap([
            [ApplicationField::PassToken, 'PASS123'],
            [ApplicationField::ESNcardNumber, 'CARD456'],
        ]);

        $render = $section->build($paidApp, new FormState())->toRenderArray();
        $this->assertArrayHasKey('pass', $render['add_to_wallet']['divided_body']);
        $this->assertArrayHasKey('card', $render['add_to_wallet']['divided_body']);
        $this->assertArrayHasKey('divider_1', $render['add_to_wallet']['divided_body']);

        $unpaidApp = $this->createMock(Application::class);
        $unpaidApp->method('isPaid')->willReturn(false);
        $unpaidApp->method('getValue')->willReturnMap([
            [ApplicationField::PassToken, 'PASS123'],
        ]);

        $unpaidRender = $section->build($unpaidApp, new FormState())->toRenderArray();
        $this->assertArrayHasKey('pass', $unpaidRender['add_to_wallet']['divided_body']);
        $this->assertArrayNotHasKey('card', $unpaidRender['add_to_wallet']['divided_body']);
    }

    /**
     * Tests build() with only Google Wallet enabled and only Apple Wallet enabled.
     * @throws Exception
     */
    public function testBuildWithSingleWalletProviderEnabled(): void
    {
        $this->registerUrlGeneratorStub();

        $paidApp = $this->createMock(Application::class);
        $paidApp->method('isPaid')->willReturn(true);
        $paidApp->method('getValue')->willReturnMap([
            [ApplicationField::PassToken, 'PASS123'],
            [ApplicationField::ESNcardNumber, 'CARD456'],
        ]);

        // Google only
        $this->container->set('config.factory', $this->getConfigFactoryStub([
            MembershipSettings::getConfigName() => [
                'switch_google_wallet' => true,
                'switch_apple_wallet' => false,
                'pass_name' => 'ESN Pass',
            ],
        ]));
        $googleOnly = WalletSection::create($this->container, [], 'wallet', self::PLUGIN_DEFINITION);
        $googleOnly->setStringTranslation($this->container->get('string_translation'));
        $googleRender = $googleOnly->build($paidApp, new FormState())->toRenderArray();

        $this->assertNotNull($googleRender['add_to_wallet']['divided_body']['pass']['#context']['google_url']);
        $this->assertNull($googleRender['add_to_wallet']['divided_body']['pass']['#context']['apple_url']);
        $this->assertNotNull($googleRender['add_to_wallet']['divided_body']['card']['#context']['google_url']);
        $this->assertNull($googleRender['add_to_wallet']['divided_body']['card']['#context']['apple_url']);

        // Apple only
        $this->container->set('config.factory', $this->getConfigFactoryStub([
            MembershipSettings::getConfigName() => [
                'switch_google_wallet' => false,
                'switch_apple_wallet' => true,
                'pass_name' => 'ESN Pass',
            ],
        ]));
        $appleOnly = WalletSection::create($this->container, [], 'wallet', self::PLUGIN_DEFINITION);
        $appleOnly->setStringTranslation($this->container->get('string_translation'));
        $appleRender = $appleOnly->build($paidApp, new FormState())->toRenderArray();

        $this->assertNull($appleRender['add_to_wallet']['divided_body']['pass']['#context']['google_url']);
        $this->assertNotNull($appleRender['add_to_wallet']['divided_body']['pass']['#context']['apple_url']);
        $this->assertNull($appleRender['add_to_wallet']['divided_body']['card']['#context']['google_url']);
        $this->assertNotNull($appleRender['add_to_wallet']['divided_body']['card']['#context']['apple_url']);
    }

    private function registerUrlGeneratorStub(): void
    {
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generateFromRoute')->willReturnCallback(
            static fn(string $name, array $params) => 'https://esncy.org/' . $name . '/' . ($params['identifier'] ?? '')
        );
        $this->container->set('url_generator', $urlGenerator);
    }
}
