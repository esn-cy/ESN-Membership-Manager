<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Plugin\DashboardSection;

use DateInterval;
use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\esn_membership_manager\Attribute\DashboardSection;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionPluginBase;
use Drupal\esn_membership_manager\Dashboard\InteractiveDashboardSectionInterface;
use Drupal\esn_membership_manager\Dashboard\UI\BadgeVariant;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardBadge;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardPanel;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Drupal\esn_membership_manager\Entity\GuestPass\GuestPassField;
use Drupal\esn_membership_manager\Entity\GuestPass\GuestPassStorage;
use Drupal\esn_membership_manager\Service\GuestPassService;
use Exception;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Built-in dashboard section for viewing active Guest Passes and submitting new requests.
 */
#[DashboardSection(
    id: 'guest',
    label: new TranslatableMarkup('Guest Passes'),
    icon: 'group_add',
    weight: 30,
)]
class GuestPassSection extends DashboardSectionPluginBase implements InteractiveDashboardSectionInterface
{
    /** Action identifier for submitting a new guest pass request. */
    public const string ACTION_REQUEST_PASS = 'request_pass';

    private const array GUEST_PASS_FIELDS = [
        'guest_name',
        'guest_surname',
        'guest_email',
        'reason',
        'checkbox_id',
        'checkbox_conduct',
    ];

    protected MembershipSettings $membershipSettings;
    protected GuestPassStorage $guestPassStorage;
    protected GuestPassService $guestPassService;
    protected MessengerInterface $messenger;
    protected LoggerChannelInterface $logger;

    /**
     * Constructs a GuestPassSection plugin instance.
     *
     * @param array<string, mixed> $configuration Plugin configuration array.
     * @param string $plugin_id The plugin ID.
     * @param mixed $plugin_definition The plugin implementation definition.
     *
     * @throws InvalidPluginDefinitionException
     * @throws PluginNotFoundException
     */
    public function __construct(
        array                         $configuration, $plugin_id, $plugin_definition,
        ConfigFactoryInterface        $configFactory,
        EntityTypeManagerInterface    $entityTypeManager,
        GuestPassService              $guestPassService,
        MessengerInterface            $messenger,
        LoggerChannelFactoryInterface $loggerFactory,
    )
    {
        parent::__construct($configuration, $plugin_id, $plugin_definition);

        /** @var GuestPassStorage $guestPassStorage */
        $guestPassStorage = $entityTypeManager->getStorage('membership_guest');

        $this->membershipSettings = new MembershipSettings($configFactory);
        $this->guestPassStorage = $guestPassStorage;
        $this->guestPassService = $guestPassService;
        $this->messenger = $messenger;
        $this->logger = $loggerFactory->get('esn_membership_manager');
    }

    /**
     * {@inheritDoc}
     *
     * @throws InvalidPluginDefinitionException
     * @throws PluginNotFoundException
     */
    public static function create(
        ContainerInterface $container,
        array              $configuration, $plugin_id, $plugin_definition,
    ): static
    {
        /** @var ConfigFactoryInterface $configFactory */
        $configFactory = $container->get('config.factory');

        /** @var EntityTypeManagerInterface $entityTypeManager */
        $entityTypeManager = $container->get('entity_type.manager');

        /** @var GuestPassService $guestPassService */
        $guestPassService = $container->get('esn_membership_manager.guest_pass_service');

        /** @var MessengerInterface $messenger */
        $messenger = $container->get('messenger');

        /** @var LoggerChannelFactoryInterface $loggerFactory */
        $loggerFactory = $container->get('logger.factory');

        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
            $configFactory,
            $entityTypeManager,
            $guestPassService,
            $messenger,
            $loggerFactory,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function isApplicable(ApplicationInterface $application): bool
    {
        return $application->isApproved() && $this->membershipSettings->getGuestPassSwitch();
    }

    /**
     * {@inheritDoc}
     * @throws Exception
     */
    public function build(ApplicationInterface $application, FormStateInterface $form_state): DashboardSectionBuilder
    {
        $section = $this->createSection($this->t('Guest Passes'))
            ->description(
                $this->t('Guest Passes allow you to invite visiting friends and family to exclusive mobility events, helping us ensure a safe and organised experience for everyone.'),
                $this->t('Approved guests will get a special digital pass to add to their mobile wallet. Please note that Guest Passes expire 7 days after approval. At the event, your guest must arrive at the venue together with you (the person who invited them). They must also bring a valid ID, as ID checks will be strictly enforced at the entrance.'),
            );

        $activePasses = $this->guestPassStorage->getActiveByReferrerID($application->id());
        if (!empty($activePasses)) {
            $rows = [];
            $now = new DrupalDateTime();

            foreach ($activePasses as $pass) {
                /** @noinspection PhpUnhandledExceptionInspection */
                $status = $pass->getApprovalStatus();
                if ($status === 'Approved') {
                    $statusBadge = new DashboardBadge($this->t('Active'), BadgeVariant::Success, 'check_circle');
                    $expiryDate = (clone $pass->getDateApproved())->add(new DateInterval('P7D'));
                    $difference = $expiryDate->getTimestamp() - $now->getTimestamp();
                    $days = $difference / (24 * 60 * 60);
                    if ($days > 1) {
                        $rounded = round($days);
                        $expiresIn = $rounded > 1 ? $rounded . ' Days' : '1 Day';
                    } else {
                        $hours = $days * 24;
                        $rounded = round($hours);
                        $expiresIn = $rounded > 1 ? $rounded . ' Hours' : '> 1 Hour';
                    }
                } else {
                    $statusBadge = new DashboardBadge($this->t('Pending'), BadgeVariant::Warning, 'schedule');
                    $expiresIn = '-';
                }

                $rows[] = [
                    'full_name' => $pass->getFullName(),
                    'email' => $pass->getValue(GuestPassField::Email),
                    'status' => $statusBadge,
                    'expires_in' => $expiresIn,
                ];
            }

            $activePanel = (new DashboardPanel($this->t('Active Passes')))
                ->table(
                    headers: [
                        'full_name' => $this->t('Full Name'),
                        'email' => $this->t('Email'),
                        'status' => $this->t('Status'),
                        'expires_in' => $this->t('Expires In'),
                    ],
                    rows: $rows,
                );

            $section->addPanel($activePanel, 'active');
        }

        $requestPanel = (new DashboardPanel($this->t('Request a Pass')))
            ->infoGrid([
                'guest_name' => DashboardPanel::infoField($this->t('Guest Name'), ['#type' => 'textfield']),
                'guest_surname' => DashboardPanel::infoField($this->t('Guest Surname'), ['#type' => 'textfield']),
                'guest_email' => DashboardPanel::infoField($this->t('Guest Email'), ['#type' => 'textfield']),
            ])
            ->addElement('reason', DashboardPanel::infoField(
                $this->t('Reason for Invite'),
                ['#type' => 'textfield'],
                panelInput: true,
            ))
            ->addElement('checkbox_id', [
                '#type' => 'checkbox',
                '#title' => $this->t('I understand that my guest will need a valid ID to use their @pass_name.', [
                    '@pass_name' => $this->membershipSettings->getGuestPassName(),
                ]),
                '#prefix' => '<div class="panel-input">',
                '#suffix' => '</div>',
            ])
            ->addElement('checkbox_conduct', [
                '#type' => 'checkbox',
                '#title' => $this->t('I understand that I am responsible for the conduct of my guest.'),
                '#prefix' => '<div class="panel-input">',
                '#suffix' => '</div>',
            ])
            ->addSubmitButton(
                label: $this->t('Send Request'),
                sectionID: $this->getID(),
                action: self::ACTION_REQUEST_PASS,
                validate: true,
            );

        $section->addPanel($requestPanel, 'request');

        return $section;
    }

    /**
     * {@inheritDoc}
     */
    public function validateAction(
        string               $action,
        array                &$form,
        FormStateInterface   $form_state,
        ApplicationInterface $application,
    ): void
    {
        if ($action !== self::ACTION_REQUEST_PASS) {
            return;
        }

        foreach (self::GUEST_PASS_FIELDS as $field) {
            if (empty($form_state->getValue($field))) {
                $form_state->setErrorByName($field, $this->t('All fields are required.'));
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function submitAction(
        string               $action,
        array                &$form,
        FormStateInterface   $form_state,
        ApplicationInterface $application,
    ): void
    {
        if ($action !== self::ACTION_REQUEST_PASS) {
            return;
        }

        $fieldValues = [];
        foreach (self::GUEST_PASS_FIELDS as $field) {
            $value = $form_state->getValue($field);
            if (empty($value)) {
                continue;
            }
            $fieldValues[$field] = is_string($value) ? trim($value) : $value;
        }

        if (count(self::GUEST_PASS_FIELDS) === count($fieldValues)) {
            try {
                $this->guestPassService->requestGuestPass(
                    $application,
                    (string)$fieldValues['guest_name'],
                    (string)$fieldValues['guest_surname'],
                    (string)$fieldValues['guest_email'],
                    (string)$fieldValues['reason'],
                );
            } catch (Exception $e) {
                $this->logger->warning('Could not request a Guest Pass. ' . $e->getMessage());
                $this->messenger->addError($this->t('Could not request a Guest Pass. Please try again later.'));
            }
        }
    }
}
