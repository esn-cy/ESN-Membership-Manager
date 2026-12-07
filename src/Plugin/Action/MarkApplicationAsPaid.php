<?php /** @noinspection PhpUnused */

namespace Drupal\esn_membership_manager\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Drupal\esn_membership_manager\Service\ESNcardService;
use Drupal\esn_membership_manager\Service\StripeService;
use Drupal\esn_membership_manager\Utility\ApprovalStatuses;
use Exception;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Marks an application as paid.
 */
#[Action(
    id: 'esn_membership_manager_mark_paid',
    label: new TranslatableMarkup('Mark Application as Paid'),
    category: new TranslatableMarkup('ESN Membership Manager'),
    type: 'membership_application',
)]
class MarkApplicationAsPaid extends ActionBase implements ContainerFactoryPluginInterface
{
    protected Connection $database;
    protected ESNcardService $esncardService;
    protected StripeService $stripeService;
    protected LockBackendInterface $lock;
    protected LoggerChannelInterface $logger;

    public function __construct(
        array                         $configuration, $plugin_id, $plugin_definition,
        Connection                    $database,
        ESNcardService                $esncardService,
        StripeService                 $stripeService,
        LockBackendInterface          $lock,
        LoggerChannelFactoryInterface $loggerFactory,
    )
    {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
        $this->database = $database;
        $this->esncardService = $esncardService;
        $this->stripeService = $stripeService;
        $this->lock = $lock;
        $this->logger = $loggerFactory->get('esn_membership_manager');
    }

    public static function create(
        ContainerInterface $container,
        array              $configuration, $plugin_id, $plugin_definition
    ): self
    {
        /** @var Connection $database */
        $database = $container->get('database');

        /** @var ESNcardService $esncardService */
        $esncardService = $container->get('esn_membership_manager.esncard_service');

        /** @var StripeService $stripeService */
        $stripeService = $container->get('esn_membership_manager.stripe_service');

        /** @var LockBackendInterface $lock */
        $lock = $container->get('lock');

        /** @var LoggerChannelFactoryInterface $loggerFactory */
        $loggerFactory = $container->get('logger.factory');

        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
            $database,
            $esncardService,
            $stripeService,
            $lock,
            $loggerFactory,
        );
    }

    /**
     * {@inheritdoc}
     * @throws Exception
     */
    public function execute(?ApplicationInterface $application = null, bool $isManual = true): string
    {
        if (empty($application)) {
            $this->logger->warning('Mark Application as Paid executed without a valid Application.');
            return 'Did not run due to an empty Application';
        }

        if (!$this->lock->acquire('process_application_' . $application->id())) {
            $this->logger->warning('Could not acquire lock for application @id. Another process may be running.', ['@id' => $application->id()]);
            return 'Did not run due to an error acquiring a lock';
        }

        if (!empty($application->getValue(ApplicationField::ESNcardNumber)) && $application->isPaid()) {
            $this->logger->warning(
                'Application @id was already paid. Duplicate payment event detected.',
                ['@id' => $application->id()]
            );
            $this->lock->release('process_application_' . $application->id());
            return 'Duplicate payment event detected';
        }

        $issues = $application->addApprovalStatus(ApprovalStatuses::Paid);
        if (is_string($issues)) {
            $this->logger->warning('Application @id cannot be marked as paid. @issues.',
                [
                    '@id' => $application->id(),
                    '@issues' => $issues
                ]
            );
            $this->lock->release('process_application_' . $application->id());
            return 'This status cannot be applied.';
        }

        $transaction = $this->database->startTransaction();

        try {
            $cardNumber = $this->esncardService->assignESNcardNumber($application, $isManual);
        } catch (Exception $e) {
            $this->logger->error('Failed to assign an ESNcard number to application @id: @message', ['@id' => $application->id(), '@message' => $e->getMessage()]);
            $transaction->rollBack();
            $this->lock->release('process_application_' . $application->id());
            throw new Exception('Failed to assign an ESNcard number');
        }

        try {
            $application
                ->setValue(ApplicationField::DatePaid, (new DrupalDateTime())->format('Y-m-d\TH:i:s'))
                ->setValue(ApplicationField::ESNcardNumber, $cardNumber);

            $application->save();
        } catch (Exception $e) {
            $this->logger->error('Failed to update application @id: @message', ['@id' => $application->id(), '@message' => $e->getMessage()]);
            $transaction->rollBack();
            $this->lock->release('process_application_' . $application->id());
            throw new Exception('Failed to update application');
        }

        if (!empty($application->getValue(ApplicationField::PaymentLinkID))) {
            try {
                $this->stripeService->disablePaymentLink($application->getValue(ApplicationField::PaymentLinkID));
            } catch (Exception $e) {
                $this->logger->error(
                    'Application @id processed, but failed to deactivate Stripe Payment Link @linkID: @message',
                    [
                        '@id' => $application->id(),
                        '@linkID' => $application->getValue(ApplicationField::PaymentLinkID),
                        '@message' => $e->getMessage()
                    ]
                );
            }
        }

        unset($transaction);

        $this->logger->notice('Application @id marked as Paid and assigned ESNcard number.', ['@id' => $application->id()]);

        $this->esncardService->postAssignment($application, $isManual);

        $this->lock->release('process_application_' . $application->id());

        return 'ESNcard payment was processed successfully';
    }

    /**
     * {@inheritdoc}
     */
    public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface
    {
        $access = AccessResult::allowedIfHasPermission($account, 'mark applications as paid');
        return $return_as_object ? $access : $access->isAllowed();
    }
}
