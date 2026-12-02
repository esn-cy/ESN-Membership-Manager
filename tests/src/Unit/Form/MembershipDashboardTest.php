<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Form;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Site\Settings;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionInterface;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionManager;
use Drupal\esn_membership_manager\Dashboard\InteractiveDashboardSectionInterface;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder;
use Drupal\esn_membership_manager\Entity\Application\Application;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Entity\Application\ApplicationStorage;
use Drupal\esn_membership_manager\Form\AuthenticatedFormBase;
use Drupal\esn_membership_manager\Form\MembershipDashboard;
use Drupal\esn_membership_manager\Object\Status;
use Drupal\esn_membership_manager\Service\AppleService;
use Drupal\esn_membership_manager\Service\GoogleService;
use Drupal\esn_membership_manager\Utility\ApprovalStatuses;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;
use Exception;
use GuzzleHttp\Client;
use Random\RandomException;
use ReflectionException;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Unit tests for MembershipDashboard.
 *
 * @covers       \Drupal\esn_membership_manager\Form\MembershipDashboard
 * @uses         \Drupal\esn_membership_manager\Form\AuthenticatedFormBase
 * @uses         \Drupal\esn_membership_manager\Config\MembershipSettings
 * @uses         \Drupal\esn_membership_manager\Dashboard\DashboardSectionManager
 * @uses         \Drupal\esn_membership_manager\Plugin\DashboardSection\ApplicationSection
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction
 * @uses         \Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder
 * @uses         \Drupal\esn_membership_manager\Object\Status
 * @group esn_membership_manager
 * @noinspection PhpUnnecessaryFullyQualifiedNameInspection
 */
class MembershipDashboardTest extends MembershipManagerTestCase
{
    private ApplicationStorage $applicationStorage;
    private LoggerChannelInterface $logger;
    private MessengerInterface $messenger;
    private Session $session;
    /** @var array<string, DashboardSectionInterface> */
    private array $registeredSections = [];
    private MembershipDashboard $form;

    /**
     * @throws InvalidPluginDefinitionException
     * @throws PluginNotFoundException
     * @throws Exception
     */
    protected function setUp(): void
    {
        parent::setUp();

        $database = $this->createMock(Connection::class);
        $this->applicationStorage = $this->createMock(ApplicationStorage::class);
        $httpClient = $this->createMock(Client::class);
        $this->logger = $this->createMock(LoggerChannelInterface::class);
        $moduleExtension = $this->createMock(Extension::class);
        $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
        $moduleHandler->method('getModule')->with('esn_membership_manager')->willReturn($moduleExtension);
        $this->messenger = $this->createMock(MessengerInterface::class);

        $this->registeredSections = [];
        $dashboardManager = $this->getMockBuilder(DashboardSectionManager::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getDefinitions', 'hasDefinition', 'createInstance'])
            ->getMock();
        $dashboardManager->method('getDefinitions')->willReturnCallback(
            fn() => array_fill_keys(array_keys($this->registeredSections), [])
        );
        $dashboardManager->method('hasDefinition')->willReturnCallback(
            fn(string $id) => isset($this->registeredSections[$id])
        );
        $dashboardManager->method('createInstance')->willReturnCallback(
            fn(string $id) => $this->registeredSections[$id]
        );

        $configFactory = $this->getConfigFactoryStub([
            MembershipSettings::getConfigName() => [],
        ]);

        $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
        $entityTypeManager->method('getStorage')->willReturnCallback(function ($type) {
            return match ($type) {
                'membership_application' => $this->applicationStorage,
                default => null,
            };
        });

        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $settings = new Settings([]);
        $googleService = $this->createMock(GoogleService::class);
        $appleService = $this->createMock(AppleService::class);

        $this->container->set('database', $database);
        $this->container->set('entity_type.manager', $entityTypeManager);
        $this->container->set('http_client', $httpClient);
        $this->container->set('logger.factory', $this->getLoggerFactoryMock($this->logger));
        $this->container->set('config.factory', $configFactory);
        $this->container->set('settings', $settings);
        $this->container->set('module_handler', $moduleHandler);
        $this->container->set('messenger', $this->messenger);
        $this->container->set('request_stack', $requestStack);
        $this->container->set('esn_membership_manager.google_service', $googleService);
        $this->container->set('esn_membership_manager.apple_wallet_service', $appleService);
        $this->container->set('plugin.manager.membership_dashboard_section', $dashboardManager);

        $this->form = new MembershipDashboard(
            $dashboardManager,
            $database,
            $entityTypeManager,
            $httpClient,
            $this->getLoggerFactoryMock($this->logger),
            $configFactory,
            $settings,
            $moduleHandler,
            $googleService,
            $appleService,
        );
        $this->form->setMessenger($this->messenger);
        $this->form->setStringTranslation($this->container->get('string_translation'));
        $this->form->setRequestStack($requestStack);
    }

    private function registerSection(DashboardSectionInterface $section): void
    {
        $this->registeredSections[$section->getID()] = $section;
    }

    private function setAuthenticatedEmail(string $email): void
    {
        $prop = new ReflectionProperty(AuthenticatedFormBase::class, 'authenticatedEmail');
        $prop->setValue($this->form, $email);
    }

    /**
     * Tests getFormId().
     */
    public function testGetFormId(): void
    {
        $this->assertEquals('esn_membership_manager_dashboard', $this->form->getFormId());
    }

    /**
     * Tests static create() factory resolves all services from the container.
     *
     * @throws InvalidPluginDefinitionException
     * @throws PluginNotFoundException
     */
    public function testCreate(): void
    {
        $form = MembershipDashboard::create($this->container);
        $this->assertInstanceOf(MembershipDashboard::class, $form);
    }

    /**
     * Tests protected authentication metadata getters.
     *
     * @throws ReflectionException
     */
    public function testProtectedGetters(): void
    {
        $getAuthType = new ReflectionMethod(MembershipDashboard::class, 'getAuthenticationType');
        $this->assertEquals('login', $getAuthType->invoke($this->form));

        $isAuthReq = new ReflectionMethod(MembershipDashboard::class, 'isAuthenticationRequired');
        $this->assertTrue($isAuthReq->invoke($this->form));

        $headerMarkup = new ReflectionMethod(MembershipDashboard::class, 'headerMarkup');
        $this->assertStringContainsString('Manage your Application', (string)$headerMarkup->invoke($this->form));
    }

    /**
     * Tests submitForm() is a safe no-op.
     */
    public function testSubmitForm(): void
    {
        $form = [];
        $formState = new FormState();
        $this->form->submitForm($form, $formState);
        $this->assertEmpty($formState->getErrors());
    }

    /**
     * Tests buildForm() returns the login dialog immediately when unauthenticated.
     * @throws RandomException
     */
    public function testBuildFormReturnsAuthDialogWhenUnauthenticated(): void
    {
        $form = $this->form->buildForm([], new FormState());

        $this->assertArrayHasKey('auth', $form);
        $this->assertArrayNotHasKey('dashboard_layout', $form);
    }

    /**
     * Tests buildForm() handles missing application cleanly by reporting an error.
     * @throws RandomException
     */
    public function testBuildFormHandlesMissingApplication(): void
    {
        $this->session->set('login_email_authentication_data', [
            'auth_success' => true,
            'email' => 'missing@example.com',
        ]);

        $this->applicationStorage->method('getByEmailAddress')
            ->with('missing@example.com')
            ->willReturn(null);

        $this->messenger->expects($this->atLeastOnce())->method('addError');

        $form = $this->form->buildForm([], new FormState());

        $this->assertArrayNotHasKey('dashboard_layout', $form);
    }

    /**
     * Tests buildForm() renders sidebar, validity dates, highest-priority quick action, and isolates section errors.
     * @throws RandomException
     */
    public function testBuildFormRendersSidebarHighestPriorityQuickActionAndSections(): void
    {
        $this->session->set('login_email_authentication_data', [
            'auth_success' => true,
            'email' => 'john@example.com',
        ]);

        $application = $this->createMock(Application::class);
        $application->method('isRejected')->willReturn(false);
        $application->method('isApproved')->willReturn(true);
        $application->method('getApprovalStatus')->willReturn('Approved');
        $application->method('getDateApproved')->willReturn(new DrupalDateTime('2026-07-12T10:00:00'));
        $application->method('getDatePaid')->willReturn(new DrupalDateTime('2026-01-07T10:00:00'));
        $application->method('getValue')->willReturnMap([
            [ApplicationField::Name, 'John'],
            [ApplicationField::HasESNcard, true],
        ]);

        $this->applicationStorage->method('getByEmailAddress')->with('john@example.com')->willReturn($application);

        $walletSection = $this->createMock(DashboardSectionInterface::class);
        $walletSection->method('getID')->willReturn('wallet');
        $walletSection->method('getWeight')->willReturn(20);
        $walletSection->method('isApplicable')->willReturn(true);
        $walletSection->method('getNavItem')->willReturn(new DashboardNavItem('Digital Wallets', 'wallet'));
        $walletSection->method('getQuickActions')->willReturn([new DashboardQuickAction('Add to Wallet', '#wallet', 100)]);
        $walletSection->method('build')->willReturn(new DashboardSectionBuilder('wallet', 'Digital Wallets'));

        $estiaSection = $this->createMock(DashboardSectionInterface::class);
        $estiaSection->method('getID')->willReturn('estia');
        $estiaSection->method('getWeight')->willReturn(40);
        $estiaSection->method('isApplicable')->willReturn(true);
        $estiaSection->method('getNavItem')->willReturn(new DashboardNavItem('Housing', 'home'));
        $estiaSection->method('getQuickActions')->willReturn([new DashboardQuickAction('Browse Properties', '/properties', 10)]);
        $estiaSection->method('build')->willReturn(new DashboardSectionBuilder('estia', 'Housing Contact Requests'));

        $brokenSection = $this->createMock(DashboardSectionInterface::class);
        $brokenSection->method('getID')->willReturn('broken');
        $brokenSection->method('getWeight')->willReturn(50);
        $brokenSection->method('isApplicable')->willReturn(true);
        $brokenSection->method('getNavItem')->willReturn(null);
        $brokenSection->method('getQuickActions')->willReturn([]);
        $brokenSection->method('build')->willThrowException(new RuntimeException('Boom'));

        $this->logger->expects($this->once())->method('error');

        $this->registerSection($estiaSection);
        $this->registerSection($walletSection);
        $this->registerSection($brokenSection);

        $form = $this->form->buildForm([], new FormState());

        $navItems = $form['dashboard_layout']['sidebar']['#context']['items'];
        $this->assertSame(['overview', 'wallet', 'estia'], array_column($navItems, 'id'));

        $statsContext = $form['dashboard_layout']['main']['overview']['stats_grid']['#context'];
        $this->assertSame('12/07/2027', $statsContext['date_approved']);
        $this->assertSame('07/01/2027', $statsContext['date_paid']);
        $this->assertSame('Add to Wallet', $statsContext['button_text']);
        $this->assertSame('#wallet', $statsContext['button_href']);

        $sections = $form['dashboard_layout']['main']['sections'];
        $this->assertArrayHasKey('wallet', $sections);
        $this->assertArrayHasKey('estia', $sections);
        $this->assertArrayNotHasKey('broken', $sections);
    }

    /**
     * Tests buildForm() alert for a non-fixable local-student rejection.
     * @throws RandomException
     */
    public function testBuildFormWithRejectedApplicationEligibilityLocal(): void
    {
        $this->session->set('login_email_authentication_data', [
            'auth_success' => true,
            'email' => 'john@example.com',
        ]);

        $reason = new Status(ApprovalStatuses::Rejected, 'Eligibility', 'Local');

        $application = $this->createMock(Application::class);
        $application->method('isRejected')->willReturn(true);
        $application->method('isApproved')->willReturn(false);
        $application->method('getApprovalStatus')->willReturn('Rejected');
        $application->method('getDateApproved')->willReturn(null);
        $application->method('getDatePaid')->willReturn(null);
        $application->method('getValue')->willReturnMap([
            [ApplicationField::Name, 'John'],
            [ApplicationField::HasESNcard, false],
        ]);
        $application->method('getRejectionReasons')->willReturn([$reason]);

        $this->applicationStorage->method('getByEmailAddress')->with('john@example.com')->willReturn($application);

        $form = $this->form->buildForm([], new FormState());

        $overview = $form['dashboard_layout']['main']['overview'];
        $this->assertArrayHasKey('alert', $overview);
        $this->assertStringContainsString(
            'Your application has been rejected as you are a local student.',
            (string)$overview['alert']['content']['#context']['alert_text'],
        );
        $this->assertArrayNotHasKey('action', $overview['alert']);
    }

    /**
     * Tests buildForm() alert and Review Details button for a fixable eligibility rejection.
     * @throws RandomException
     */
    public function testBuildFormWithRejectedApplicationEligibilityNonLocal(): void
    {
        $this->session->set('login_email_authentication_data', [
            'auth_success' => true,
            'email' => 'john@example.com',
        ]);

        $reason = new Status(ApprovalStatuses::Rejected, 'Eligibility', 'NotEnrolled');

        $application = $this->createMock(Application::class);
        $application->method('isRejected')->willReturn(true);
        $application->method('isApproved')->willReturn(false);
        $application->method('getApprovalStatus')->willReturn('Rejected');
        $application->method('getDateApproved')->willReturn(null);
        $application->method('getDatePaid')->willReturn(null);
        $application->method('getValue')->willReturnMap([
            [ApplicationField::Name, 'John'],
            [ApplicationField::HasESNcard, false],
        ]);
        $application->method('getRejectionReasons')->willReturn([$reason]);

        $this->applicationStorage->method('getByEmailAddress')->with('john@example.com')->willReturn($application);

        $form = $this->form->buildForm([], new FormState());

        $overview = $form['dashboard_layout']['main']['overview'];
        $this->assertArrayHasKey('alert', $overview);
        $this->assertStringContainsString(
            'Your application has been rejected as you do not match any eligible categories.',
            (string)$overview['alert']['content']['#context']['alert_text'],
        );
        $this->assertArrayHasKey('action', $overview['alert']);
        $this->assertEquals('Review Details', (string)$overview['alert']['action']['#title']);
    }

    /**
     * Tests central action dispatcher forwards validation and submission to interactive sections.
     */
    public function testCentralActionDispatchValidatesAndSubmitsInteractiveSection(): void
    {
        $this->setAuthenticatedEmail(self::TEST_SECONDARY_EMAIL);
        $application = $this->createMock(Application::class);
        $this->applicationStorage->method('getByEmailAddress')
            ->with(self::TEST_SECONDARY_EMAIL)
            ->willReturn($application);

        $interactive = $this->createMock(InteractiveDashboardSectionInterface::class);
        $interactive->method('getID')->willReturn('guest');
        $interactive->method('isApplicable')->with($application)->willReturn(true);
        $interactive->expects($this->once())
            ->method('validateAction')
            ->with('request_pass', $this->callback('is_array'), $this->isInstanceOf(FormState::class), $application);
        $interactive->expects($this->once())
            ->method('submitAction')
            ->with('request_pass', $this->callback('is_array'), $this->isInstanceOf(FormState::class), $application);

        $this->registerSection($interactive);

        $form = [];
        $formState = new FormState();
        $formState->setTriggeringElement([
            '#dashboard_section' => 'guest',
            '#dashboard_action' => 'request_pass',
        ]);

        $this->form->handleSectionValidate($form, $formState);
        $this->form->handleSectionSubmit($form, $formState);
    }

    /**
     * Tests central action dispatcher safely ignores missing metadata, non-interactive, or inapplicable triggers.
     */
    public function testCentralActionDispatchIgnoresInvalidNonInteractiveAndInapplicableTriggers(): void
    {
        $this->setAuthenticatedEmail(self::TEST_SECONDARY_EMAIL);
        $application = $this->createMock(Application::class);
        $this->applicationStorage->method('getByEmailAddress')->willReturn($application);

        $readOnly = $this->createMock(DashboardSectionInterface::class);
        $readOnly->method('getID')->willReturn('wallet');
        $this->registerSection($readOnly);

        $inapplicable = $this->createMock(InteractiveDashboardSectionInterface::class);
        $inapplicable->method('getID')->willReturn('guest');
        $inapplicable->method('isApplicable')->with($application)->willReturn(false);
        $inapplicable->expects($this->never())->method('submitAction');
        $this->registerSection($inapplicable);

        $form = [];

        // No triggering element
        $noTriggerState = new FormState();
        $this->form->handleSectionSubmit($form, $noTriggerState);

        // Trigger missing action metadata
        $emptyMetaState = new FormState();
        $emptyMetaState->setTriggeringElement(['#dashboard_section' => '', '#dashboard_action' => '']);
        $this->form->handleSectionSubmit($form, $emptyMetaState);

        // Non-interactive section
        $readOnlyState = new FormState();
        $readOnlyState->setTriggeringElement([
            '#dashboard_section' => 'wallet',
            '#dashboard_action' => 'noop',
        ]);
        $this->form->handleSectionSubmit($form, $readOnlyState);
        $this->form->handleSectionValidate($form, $readOnlyState);

        // Applicable check returns false
        $inapplicableState = new FormState();
        $inapplicableState->setTriggeringElement([
            '#dashboard_section' => 'guest',
            '#dashboard_action' => 'request_pass',
        ]);
        $this->form->handleSectionSubmit($form, $inapplicableState);

        $this->assertEmpty($readOnlyState->getErrors());
    }
}
