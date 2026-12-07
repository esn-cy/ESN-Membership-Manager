<?php /** @noinspection PhpUnused */

namespace Drupal\esn_membership_manager\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Drupal\esn_membership_manager\Mail\BothApprovalEmail;
use Drupal\esn_membership_manager\Mail\PassApprovalEmail;
use Drupal\esn_membership_manager\Service\StripeService;
use Drupal\esn_membership_manager\Service\WeeztixService;
use Drupal\esn_membership_manager\Utility\ApprovalStatuses;
use Drupal\omnia\Service\EmailService;
use Exception;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Approves an application and creates a Stripe payment link.
 */
#[Action(
    id: 'esn_membership_manager_approve',
    label: new TranslatableMarkup('Approve Application'),
    category: new TranslatableMarkup('ESN Membership Manager'),
    type: 'membership_application',
)]
class ApproveApplication extends ActionBase implements ContainerFactoryPluginInterface
{
    protected MembershipSettings $membershipSettings;
    protected Connection $database;
    protected StripeService $stripeService;
    protected EmailService $emailService;
    protected WeeztixService $weeztixService;
    protected LoggerChannelInterface $logger;

    public function __construct(
        array                         $configuration, $plugin_id, $plugin_definition,
        ConfigFactoryInterface        $configFactory,
        Connection                    $database,
        StripeService                 $stripeService,
        EmailService                  $emailService,
        WeeztixService                $weeztixService,
        LoggerChannelFactoryInterface $loggerFactory
    )
    {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
        $this->membershipSettings = new MembershipSettings($configFactory);
        $this->database = $database;
        $this->stripeService = $stripeService;
        $this->emailService = $emailService;
        $this->weeztixService = $weeztixService;
        $this->logger = $loggerFactory->get('esn_membership_manager');
    }

    public static function create(
        ContainerInterface $container,
        array              $configuration, $plugin_id, $plugin_definition
    ): self
    {
        /** @var ConfigFactoryInterface $configFactory */
        $configFactory = $container->get('config.factory');

        /** @var Connection $database */
        $database = $container->get('database');

        /** @var StripeService $stripeService */
        $stripeService = $container->get('esn_membership_manager.stripe_service');

        /** @var EmailService $emailService */
        $emailService = $container->get('omnia.email_service');

        /** @var WeeztixService $weeztixService */
        $weeztixService = $container->get('esn_membership_manager.weeztix_service');

        /** @var LoggerChannelFactoryInterface $loggerFactory */
        $loggerFactory = $container->get('logger.factory');

        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
            $configFactory,
            $database,
            $stripeService,
            $emailService,
            $weeztixService,
            $loggerFactory,
        );
    }

    /**
     * {@inheritdoc}
     * @throws Exception
     */
    public function execute(?ApplicationInterface $application = null): void
    {
        if (empty($application)) {
            return;
        }

        if ($application->getValue(ApplicationField::Nationality) == 'Undetermined') {
            throw new Exception('Nationality cannot be left as Undetermined.');
        }

        $issues = $application->addApprovalStatus(ApprovalStatuses::Approved);
        if (is_string($issues)) {
            $this->logger->warning('Application @id cannot be marked as approved. @issues.',
                [
                    '@id' => $application->id(),
                    '@issues' => $issues
                ]
            );
            throw new Exception('This status cannot be applied.');
        }

        $token = strtoupper(bin2hex(random_bytes(16)));

        $application
            ->setValue(ApplicationField::PassToken, $token)
            ->setValue(ApplicationField::DateApproved, (new DrupalDateTime())->format('Y-m-d\TH:i:s'));

        if ($application->getValue(ApplicationField::HasESNcard)) {
            try {
                $query = $this->database->select('esn_membership_manager_cards');
                $query->addExpression('COUNT(*)', 'count');
                $query->condition('assigned', 0);
                $count = $query->execute()->fetchField();
            } catch (Exception $e) {
                $this->logger->error('Querying number of available ESNcards failed: @message.', ['@message' => $e->getMessage()]);
                throw new Exception('Failed to check ESNcard availability');
            }

            if ($count == 0) {
                $this->logger->warning(
                    'Application @id requested ESNcard but none are available.',
                    ['@id' => $application->id()]
                );
                throw new Exception('No available ESNcards');
            }

            try {
                $mobilityStatus = $application->getValue(ApplicationField::MobilityStatus);
                $isESNer = $mobilityStatus == 'ESN Volunteer' || $mobilityStatus == 'ESN Alumnus';

                $paymentLink = $this->stripeService->createApplicationPaymentLink($application->id(), $isESNer);
            } catch (ApiErrorException $e) {
                $this->logger->error('Stripe API error for application @id: @message', ['@id' => $application->id(), '@message' => $e->getMessage()]);
                throw new Exception('Stripe API Error');
            }

            if (!$paymentLink) {
                $this->logger->error('Failed to create payment link for application @id.', ['@id' => $application->id()]);
                throw new Exception('Failed to create payment link');
            }

            $application
                ->setValue(ApplicationField::PaymentLink, $paymentLink->url)
                ->setValue(ApplicationField::PaymentLinkID, $paymentLink->id);
        }

        try {
            $application->clearPendingStatuses();
            $application->save();

            if ($this->membershipSettings->getGoogleWalletSwitch()) {
                $googleWalletLink = Url::fromRoute(
                    'esn_membership_manager.add_to_google_wallet',
                    ['identifier' => $token],
                    ['absolute' => TRUE]
                )->toString();
            }

            if ($this->membershipSettings->getAppleWalletSwitch()) {
                $appleWalletLink = Url::fromRoute(
                    'esn_membership_manager.download_apple_pass',
                    ['identifier' => $token],
                    ['absolute' => TRUE]
                )->toString();
            }

            if ($this->membershipSettings->getWeeztixSwitch() && !empty($this->membershipSettings->getWeeztixPassCouponListID())) {
                $this->weeztixService->addCoupon('pass', $token, ['applies_to_count' => 1, 'usage_count' => 5]);
            }

            if ($application->getValue(ApplicationField::HasESNcard)) {
                $email = new BothApprovalEmail(
                    name: $application->getValue(ApplicationField::Name),
                    passToken: $token,
                    paymentLink: $application->getValue(ApplicationField::PaymentLink),
                    googleWalletLink: $googleWalletLink ?? null,
                    appleWalletLink: $appleWalletLink ?? null,
                );
            } else {
                $email = new PassApprovalEmail(
                    name: $application->getValue(ApplicationField::Name),
                    passToken: $token,
                    googleWalletLink: $googleWalletLink ?? null,
                    appleWalletLink: $appleWalletLink ?? null,
                );
            }
            $this->emailService->send($application->getValue(ApplicationField::Email), $email);

            $this->logger->notice('Approved application @id.', ['@id' => $application->id()]);
            return;
        } catch (Exception $e) {
            $this->logger->error('Updating Application @id failed: @message', ['@id' => $application->id(), '@message' => $e->getMessage()]);
            throw new Exception('Failed to update application');
        }
    }

    /**
     * {@inheritdoc}
     */
    public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface
    {
        $access = AccessResult::allowedIfHasPermission($account, 'approve applications');
        return $return_as_object ? $access : $access->isAllowed();
    }
}