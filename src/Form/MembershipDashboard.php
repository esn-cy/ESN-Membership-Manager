<?php /** @noinspection PhpUnused */

namespace Drupal\esn_membership_manager\Form;

use DateInterval;
use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionInterface;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionManager;
use Drupal\esn_membership_manager\Dashboard\InteractiveDashboardSectionInterface;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Drupal\esn_membership_manager\Plugin\DashboardSection\ApplicationSection;
use Drupal\esn_membership_manager\Service\AppleService;
use Drupal\esn_membership_manager\Service\GoogleService;
use Exception;
use GuzzleHttp\ClientInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Authenticated member dashboard aggregating pluggable #[DashboardSection] plugins.
 */
class MembershipDashboard extends AuthenticatedFormBase
{
    protected DashboardSectionManager $dashboardManager;

    /**
     * @throws InvalidPluginDefinitionException
     * @throws PluginNotFoundException
     */
    public function __construct(
        DashboardSectionManager       $dashboardManager,
        Connection                    $database,
        EntityTypeManagerInterface    $entityTypeManager,
        ClientInterface               $httpClient,
        LoggerChannelFactoryInterface $loggerFactory,
        ConfigFactoryInterface        $configFactory,
        Settings                      $settings,
        ModuleHandlerInterface        $moduleHandler,
        GoogleService                 $googleService,
        AppleService                  $appleService,
    )
    {
        parent::__construct(
            $database,
            $entityTypeManager,
            $httpClient,
            $configFactory,
            $settings,
            $moduleHandler,
            $googleService,
            $appleService,
            $loggerFactory,
        );

        $this->dashboardManager = $dashboardManager;
    }

    /**
     * @throws InvalidPluginDefinitionException
     * @throws PluginNotFoundException
     */
    public static function create(ContainerInterface $container): self
    {
        /** @var DashboardSectionManager $dashboardManager */
        $dashboardManager = $container->get('plugin.manager.membership_dashboard_section');

        /** @var Connection $database */
        $database = $container->get('database');

        /** @var EntityTypeManagerInterface $entityTypeManager */
        $entityTypeManager = $container->get('entity_type.manager');

        /** @var ClientInterface $httpClient */
        $httpClient = $container->get('http_client');

        /** @var LoggerChannelFactoryInterface $loggerFactory */
        $loggerFactory = $container->get('logger.factory');

        /** @var ConfigFactoryInterface $configFactory */
        $configFactory = $container->get('config.factory');

        /** @var Settings $settings */
        $settings = $container->get('settings');

        /** @var ModuleHandlerInterface $moduleHandler */
        $moduleHandler = $container->get('module_handler');

        /** @var GoogleService $googleService */
        $googleService = $container->get('esn_membership_manager.google_service');

        /** @var AppleService $appleService */
        $appleService = $container->get('esn_membership_manager.apple_wallet_service');

        return new static(
            $dashboardManager,
            $database,
            $entityTypeManager,
            $httpClient,
            $loggerFactory,
            $configFactory,
            $settings,
            $moduleHandler,
            $googleService,
            $appleService,
        );
    }

    /**
     * @inheritDoc
     */
    public function getFormId(): string
    {
        return 'esn_membership_manager_dashboard';
    }

    /**
     * {@inheritDoc}
     */
    protected function getAuthenticationType(): string
    {
        return 'login';
    }

    /**
     * {@inheritDoc}
     */
    protected function isAuthenticationRequired(): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    protected function headerMarkup(): MarkupInterface|string
    {
        return Markup::create('<h2>' . $this->t('Manage your Application') . '</h2>');
    }

    /**
     * @inheritDoc
     * @noinspection HtmlUnknownTarget
     */
    public function buildForm(array $form, FormStateInterface $form_state): array
    {
        $form = parent::buildForm($form, $form_state);
        if ($this->isDialogAdded) {
            return $form;
        }

        $form['#attributes']['class'][] = 'esn-membership-manager-dashboard';
        $form['#attached']['library'][] = 'esn_membership_manager/membership_dashboard';

        try {
            $application = $this->getApplication(true);
        } catch (Exception) {
            $this->messenger()->addError($this->t('Could not retrieve your application. Please try again later.'));
            return $form;
        }

        $sections = $this->dashboardManager->getApplicableSections($application);
        $topAction = $this->dashboardManager->getTopQuickAction($application, $sections);

        $form['dashboard_layout'] = [
            '#type' => 'container',
            '#attributes' => [
                'class' => ['dashboard-layout'],
            ],
        ];

        $form['dashboard_layout']['sidebar'] = $this->buildSidebar($application, $sections);

        $form['dashboard_layout']['main'] = [
            '#type' => 'container',
            '#attributes' => [
                'class' => ['dashboard-main'],
            ],
        ];

        $form['dashboard_layout']['main']['overview'] = $this->buildOverview($application, $topAction);

        $form['dashboard_layout']['main']['sections'] = [
            '#type' => 'container',
            '#attributes' => [
                'class' => ['dashboard-sections'],
            ],
        ];

        foreach ($sections as $section) {
            try {
                $built = $section->build($application, $form_state);
                $built->weight($section->getWeight());
                $form['dashboard_layout']['main']['sections'][$section->getID()] = $built->toRenderArray();
            } catch (Throwable $e) {
                $this->logger->error('Failed to build dashboard section "@section": @message', [
                    '@section' => $section->getID(),
                    '@message' => $e->getMessage(),
                ]);
            }
        }

        return $form;
    }

    /**
     * {@inheritDoc}
     */
    public function submitForm(array &$form, FormStateInterface $form_state)
    {
    }

    /**
     * Central validation dispatcher for interactive dashboard sections.
     *
     * @param array<string, mixed> $form
     */
    public function handleSectionValidate(array &$form, FormStateInterface $form_state): void
    {
        $resolved = $this->resolveInteractiveAction($form_state);
        if ($resolved === null) {
            return;
        }

        [$section, $action, $application] = $resolved;
        $section->validateAction($action, $form, $form_state, $application);
    }

    /**
     * Central submission dispatcher for interactive dashboard sections.
     *
     * @param array<string, mixed> $form
     */
    public function handleSectionSubmit(array &$form, FormStateInterface $form_state): void
    {
        $resolved = $this->resolveInteractiveAction($form_state);
        if ($resolved === null) {
            return;
        }

        [$section, $action, $application] = $resolved;
        $section->submitAction($action, $form, $form_state, $application);
    }

    /**
     * Builds the collapsible sidebar navigation bar (Material Symbols icons).
     *
     * @param DashboardSectionInterface[] $sections
     * @return array<string, mixed>
     */
    private function buildSidebar(ApplicationInterface $application, array $sections): array
    {
        $navItems = [
            [
                'id' => 'overview',
                'label' => $this->t('Overview'),
                'icon' => 'dashboard',
                'badge_count' => null,
                'has_alert' => false,
            ],
        ];

        foreach ($sections as $section) {
            $item = $section->getNavItem($application);
            if ($item === null) {
                continue;
            }
            $navItems[] = [
                'id' => $section->getID(),
                'label' => $item->label,
                'icon' => $item->icon,
                'badge_count' => $item->badgeCount,
                'has_alert' => $item->hasAlert,
            ];
        }

        return [
            '#type' => 'inline_template',
            '#template' => '
                <aside class="dashboard-sidebar" aria-label="{{ nav_label }}">
                    <div class="dashboard-sidebar-header">
                        <span class="dashboard-sidebar-title">{{ nav_title }}</span>
                        <button type="button"
                                class="dashboard-sidebar-toggle"
                                aria-expanded="true"
                                aria-label="{{ toggle_label }}"
                                title="{{ toggle_label }}">
                            <span class="material-symbols-outlined" aria-hidden="true">menu_open</span>
                        </button>
                    </div>
                    <nav class="dashboard-nav">
                        <ul class="dashboard-nav-list">
                            {% for item in items %}
                            <li>
                                <a href="#{{ item.id }}"
                                   class="dashboard-nav-link{% if loop.first %} is-active{% endif %}"
                                   data-section-target="{{ item.id }}"
                                   title="{{ item.label }}">
                                    <span class="material-symbols-outlined dashboard-nav-icon" aria-hidden="true">{{ item.icon }}</span>
                                    <span class="dashboard-nav-label">{{ item.label }}</span>
                                    {% if item.has_alert %}
                                    <span class="dashboard-nav-alert" aria-label="{{ alert_label }}"></span>
                                    {% elseif item.badge_count is not null and item.badge_count > 0 %}
                                    <span class="dashboard-nav-badge">{{ item.badge_count }}</span>
                                    {% endif %}
                                </a>
                            </li>
                            {% endfor %}
                        </ul>
                    </nav>
                </aside>',
            '#context' => [
                'nav_label' => $this->t('Dashboard navigation'),
                'nav_title' => $this->t('Dashboard'),
                'toggle_label' => $this->t('Toggle navigation'),
                'alert_label' => $this->t('Needs attention'),
                'items' => $navItems,
            ],
        ];
    }

    /**
     * Builds the Overview header, rejection alert (if any), and stats grid with highest-priority Quick Action.
     *
     * @return array<string, mixed>
     */
    private function buildOverview(ApplicationInterface $application, ?DashboardQuickAction $topAction): array
    {
        $overview = [
            '#type' => 'container',
            '#attributes' => [
                'id' => 'overview',
                'class' => ['dashboard-overview'],
            ],
        ];

        $overview['header'] = [
            '#type' => 'inline_template',
            '#template' => '
                <div class="header">
                    <div>
                        <h2>{{ greeting }}</h2>
                        <p>{{ subtitle }}</p>
                    </div>
                </div>',
            '#context' => [
                'greeting' => $this->t('Welcome back, @name!', ['@name' => $application->getValue(ApplicationField::Name)]),
                'subtitle' => $this->t('Manage your ESN membership and application status here.'),
            ],
        ];

        if ($application->isRejected()) {
            $rejection = ApplicationSection::analyzeRejection($application);

            $overview['alert'] = [
                '#type' => 'container',
                '#attributes' => [
                    'class' => ['alert', 'alert-error'],
                ],
                'content' => [
                    '#type' => 'inline_template',
                    '#template' => '
                        <div>
                            <div>
                                <span class="material-symbols-outlined" style="font-variation-settings: \'FILL\' 1;">error</span>
                                <h3>{{ heading }}</h3>
                            </div>
                            <p>{{ alert_text }}</p>
                        </div>',
                    '#context' => [
                        'heading' => $this->t('Application Needs Attention'),
                        'alert_text' => $rejection['alert_text'],
                    ],
                ],
            ];

            if ($rejection['is_fixable']) {
                $overview['alert']['action'] = [
                    '#type' => 'link',
                    '#title' => $this->t('Review Details'),
                    '#url' => Url::fromRoute('<current>', [], ['fragment' => 'application']),
                    '#attributes' => [
                        'class' => ['error-button'],
                    ],
                ];
            }
        }

        $isApproved = $application->isApproved();

        $overview['stats_grid'] = [
            '#type' => 'inline_template',
            '#template' => '
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-header">
                            <span>MEMBERSHIP STATUS</span>
                        </div>
                        <div class="stat-value">{{ approval_status }}</div>
                        <div class="stat-subtext">{% if not approval_status == \'Active\' %}Action required{% endif %}</div>
                    </div>
                    <div class="stat-divided-card">
                        <div>
                            <div class="stat-header">
                                <span>PASS VALID UNTIL</span>
                            </div>
                            <div class="stat-value{% if date_approved == \'--/--/----\' %} text-muted{% endif %}">{{ date_approved }}</div>
                            <div class="stat-subtext">{% if date_approved == \'--/--/----\' %}Awaiting Approval{% endif %}</div>
                        </div>
                        {% if has_esncard %}
                        <div class="stat-divider"></div>
                        <div>
                            <div class="stat-header">
                                <span>ESNcard VALID UNTIL</span>
                            </div>
                            <div class="stat-value{% if date_approved == \'--/--/----\' %} text-muted{% endif %}">{{ date_paid }}</div>
                            <div class="stat-subtext">{% if date_paid == \'--/--/----\' %}Awaiting Payment{% endif %}</div>
                        </div>
                        {% endif %}
                    </div>
                    <div class="stat-card stat-action-card">
                        <div class="stat-header">
                            <span>QUICK ACTIONS</span>
                        </div>
                        {% if button_text is not empty and button_href is not empty %}
                        <a href="{{ button_href }}" class="secondary-button"{% if button_external %} target="_blank" rel="noopener noreferrer"{% endif %}>{{ button_text }}</a>
                        {% else %}
                        <span class="disabled-secondary-button">No Action Available</span>
                        {% endif %}
                    </div>
                </div>',
            '#context' => [
                'approval_status' => $isApproved ? 'Active' : $application->getApprovalStatus(),
                'date_approved' => !empty($application->getDateApproved())
                    ? (clone $application->getDateApproved())->add(new DateInterval('P1Y'))->format('d/m/Y')
                    : '--/--/----',
                'has_esncard' => $application->getValue(ApplicationField::HasESNcard) ?? false,
                'date_paid' => !empty($application->getDatePaid())
                    ? (clone $application->getDatePaid())->add(new DateInterval('P1Y'))->format('d/m/Y')
                    : '--/--/----',
                'button_text' => $topAction?->label,
                'button_href' => $topAction?->getHrefString(),
                'button_external' => $topAction?->external ?? false,
            ],
        ];

        return $overview;
    }

    /**
     * Resolves the triggering element's target interactive section, action name, and authenticated application.
     *
     * @return array{0: InteractiveDashboardSectionInterface, 1: string, 2: ApplicationInterface}|null
     * @noinspection PhpDocMissingThrowsInspection
     */
    private function resolveInteractiveAction(FormStateInterface $form_state): ?array
    {
        $trigger = $form_state->getTriggeringElement();
        if (!is_array($trigger)) {
            return null;
        }

        $sectionID = $trigger['#dashboard_section'] ?? null;
        $action = $trigger['#dashboard_action'] ?? null;
        if (!is_string($sectionID) || !is_string($action) || $sectionID === '' || $action === '') {
            return null;
        }

        $section = $this->dashboardManager->getSection($sectionID);
        if (!$section instanceof InteractiveDashboardSectionInterface) {
            return null;
        }

        /** @noinspection PhpUnhandledExceptionInspection */
        $application = $this->getApplication();
        if ($application === null || !$section->isApplicable($application)) {
            return null;
        }

        return [$section, $action, $application];
    }
}