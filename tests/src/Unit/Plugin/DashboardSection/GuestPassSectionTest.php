<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Plugin\DashboardSection;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\esn_membership_manager\Entity\Application\Application;
use Drupal\esn_membership_manager\Entity\GuestPass\GuestPass;
use Drupal\esn_membership_manager\Entity\GuestPass\GuestPassField;
use Drupal\esn_membership_manager\Entity\GuestPass\GuestPassStorage;
use Drupal\esn_membership_manager\Plugin\DashboardSection\GuestPassSection;
use Drupal\esn_membership_manager\Service\GuestPassService;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;
use Exception;

/**
 * Unit tests for GuestPassSection plugin.
 *
 * @covers       \Drupal\esn_membership_manager\Plugin\DashboardSection\GuestPassSection
 * @uses         \Drupal\esn_membership_manager\Config\MembershipSettings
 * @uses         \Drupal\esn_membership_manager\Dashboard\DashboardSectionPluginBase
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\BadgeVariant
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardBadge
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardPanel
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder
 * @group esn_membership_manager
 * @noinspection PhpUnnecessaryFullyQualifiedNameInspection
 */
class GuestPassSectionTest extends MembershipManagerTestCase
{
    private const array PLUGIN_DEFINITION = [
        'id' => 'guest',
        'label' => 'Guest Passes',
        'icon' => 'group_add',
        'weight' => 30,
    ];

    private GuestPassStorage $guestPassStorage;
    private GuestPassService $guestPassService;
    private MessengerInterface $messenger;
    private LoggerChannelInterface $logger;
    private GuestPassSection $section;

    /**
     * @throws InvalidPluginDefinitionException
     * @throws PluginNotFoundException
     * @throws Exception
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->guestPassStorage = $this->createMock(GuestPassStorage::class);
        $this->guestPassService = $this->createMock(GuestPassService::class);
        $this->messenger = $this->createMock(MessengerInterface::class);
        $this->logger = $this->createMock(LoggerChannelInterface::class);

        $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
        $entityTypeManager->method('getStorage')->with('membership_guest')->willReturn($this->guestPassStorage);

        $configFactory = $this->getConfigFactoryStub([
            MembershipSettings::getConfigName() => [
                'switch_guest_pass' => true,
                'guest_pass_name' => 'ESN Guest Pass',
            ],
        ]);

        $this->container->set('config.factory', $configFactory);
        $this->container->set('entity_type.manager', $entityTypeManager);
        $this->container->set('esn_membership_manager.guest_pass_service', $this->guestPassService);
        $this->container->set('messenger', $this->messenger);
        $this->container->set('logger.factory', $this->getLoggerFactoryMock($this->logger));

        $this->section = GuestPassSection::create($this->container, [], 'guest', self::PLUGIN_DEFINITION);
        $this->section->setStringTranslation($this->container->get('string_translation'));
    }

    /**
     * Tests metadata, nav item, and applicability based on application approval.
     */
    public function testMetadataAndApplicability(): void
    {
        $this->assertSame('guest', $this->section->getID());
        $this->assertSame(30, $this->section->getWeight());

        $approved = $this->createMock(Application::class);
        $approved->method('isApproved')->willReturn(true);
        $this->assertTrue($this->section->isApplicable($approved));
        $this->assertSame('group_add', $this->section->getNavItem($approved)->icon);

        $pending = $this->createMock(Application::class);
        $pending->method('isApproved')->willReturn(false);
        $this->assertFalse($this->section->isApplicable($pending));
    }

    /**
     * Tests build() with active passes covering days, single day, hours, sub-hour, and pending expiry formats.
     * @throws Exception
     */
    public function testBuildWithActivePassesCoveringExpiryFormats(): void
    {
        $application = $this->createMock(Application::class);
        $application->method('id')->willReturn('42');

        $daysPass = $this->createPassMock('Approved', new DrupalDateTime('-2 days'), 'Jane Doe', 'jane@example.com');
        $oneDayPass = $this->createPassMock('Approved', new DrupalDateTime('-5 days -20 hours'), 'One Day', 'one@example.com');
        $hoursPass = $this->createPassMock('Approved', new DrupalDateTime('-6 days -18 hours'), 'Few Hours', 'hours@example.com');
        $underHourPass = $this->createPassMock('Approved', new DrupalDateTime('-6 days -23 hours -30 minutes'), 'Soon Exp', 'soon@example.com');
        $pendingPass = $this->createPassMock('Pending', null, 'Bob Roe', 'bob@example.com');

        $this->guestPassStorage->method('getActiveByReferrerID')->with('42')->willReturn([
            $daysPass,
            $oneDayPass,
            $hoursPass,
            $underHourPass,
            $pendingPass,
        ]);

        $render = $this->section->build($application, new FormState())->toRenderArray();
        $rows = $render['active']['table']['#rows'];

        $this->assertCount(5, $rows);
        $this->assertStringContainsString('Days', $rows[0]['expires_in']);
        $this->assertSame('1 Day', $rows[1]['expires_in']);
        $this->assertStringContainsString('Hours', $rows[2]['expires_in']);
        $this->assertSame('> 1 Hour', $rows[3]['expires_in']);
        $this->assertSame('-', $rows[4]['expires_in']);

        $this->assertArrayHasKey('request', $render);
        $this->assertSame('guest', $render['request']['submit']['#dashboard_section']);
        $this->assertSame(GuestPassSection::ACTION_REQUEST_PASS, $render['request']['submit']['#dashboard_action']);
    }

    /**
     * Tests validateAction() for empty fields, filled fields, and unknown action names.
     */
    public function testValidateActionAllEmptyAllFilledAndUnknownAction(): void
    {
        $form = [];
        $application = $this->createMock(Application::class);

        $unknownActionState = new FormState();
        $this->section->validateAction('unknown_action', $form, $unknownActionState, $application);
        $this->assertFalse($unknownActionState->hasAnyErrors());

        $emptyState = new FormState();
        $this->section->validateAction(GuestPassSection::ACTION_REQUEST_PASS, $form, $emptyState, $application);
        $this->assertTrue($emptyState->hasAnyErrors());
        $this->assertArrayHasKey('guest_name', $emptyState->getErrors());
        $this->assertArrayHasKey('checkbox_conduct', $emptyState->getErrors());

        $filledState = new FormState();
        $filledState->setValues([
            'guest_name' => 'John',
            'guest_surname' => 'Doe',
            'guest_email' => 'john@example.com',
            'reason' => 'Visiting',
            'checkbox_id' => 1,
            'checkbox_conduct' => 1,
        ]);
        $this->section->validateAction(GuestPassSection::ACTION_REQUEST_PASS, $form, $filledState, $application);
        $this->assertEmpty($filledState->getErrors());
    }

    /**
     * Tests submitAction() ignores unknown actions and incomplete field submissions.
     */
    public function testSubmitActionUnknownActionAndMissingFields(): void
    {
        $form = [];
        $application = $this->createMock(Application::class);

        $this->guestPassService->expects($this->never())->method('requestGuestPass');

        $unknownState = new FormState();
        $this->section->submitAction('unknown_action', $form, $unknownState, $application);

        $incompleteState = new FormState();
        $incompleteState->setValues([
            'guest_name' => 'John',
            'guest_surname' => '',
        ]);
        $this->section->submitAction(GuestPassSection::ACTION_REQUEST_PASS, $form, $incompleteState, $application);
    }

    /**
     * Tests submitAction() success and exception error reporting.
     *
     * @throws InvalidPluginDefinitionException
     * @throws PluginNotFoundException
     * @throws Exception
     */
    public function testSubmitActionSuccessAndException(): void
    {
        $form = [];
        $application = $this->createMock(Application::class);

        $formState = new FormState();
        $formState->setValues([
            'guest_name' => 'John',
            'guest_surname' => 'Doe',
            'guest_email' => 'john@example.com',
            'reason' => 'Visiting friend',
            'checkbox_id' => 1,
            'checkbox_conduct' => 1,
        ]);

        $this->guestPassService->expects($this->once())
            ->method('requestGuestPass')
            ->with($application, 'John', 'Doe', 'john@example.com', 'Visiting friend');

        $this->section->submitAction(GuestPassSection::ACTION_REQUEST_PASS, $form, $formState, $application);

        $failingService = $this->createMock(GuestPassService::class);
        $failingService->expects($this->once())
            ->method('requestGuestPass')
            ->willThrowException(new Exception('Limit exceeded'));

        $this->logger->expects($this->once())
            ->method('warning')
            ->with('Could not request a Guest Pass. Limit exceeded');
        $this->messenger->expects($this->once())
            ->method('addError')
            ->with($this->matchesString('Could not request a Guest Pass. Please try again later.'));

        $this->container->set('esn_membership_manager.guest_pass_service', $failingService);
        $failingSection = GuestPassSection::create($this->container, [], 'guest', self::PLUGIN_DEFINITION);
        $failingSection->setStringTranslation($this->container->get('string_translation'));
        $failingSection->submitAction(GuestPassSection::ACTION_REQUEST_PASS, $form, $formState, $application);
    }

    private function createPassMock(string $status, ?DrupalDateTime $dateApproved, string $fullName, string $email): GuestPass
    {
        $pass = $this->createMock(GuestPass::class);
        $pass->method('getApprovalStatus')->willReturn($status);
        $pass->method('getDateApproved')->willReturn($dateApproved);
        $pass->method('getFullName')->willReturn($fullName);
        $pass->method('getValue')->with(GuestPassField::Email)->willReturn($email);
        return $pass;
    }
}
