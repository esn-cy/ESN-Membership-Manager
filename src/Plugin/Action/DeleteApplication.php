<?php /** @noinspection PhpUnused */

namespace Drupal\esn_membership_manager\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Exception;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Deletes an application.
 */
#[Action(
    id: 'esn_membership_manager_delete',
    label: new TranslatableMarkup('Delete Application'),
    category: new TranslatableMarkup('ESN Membership Manager'),
    type: 'membership_application',
)]
class DeleteApplication extends ActionBase implements ContainerFactoryPluginInterface
{
    protected LoggerChannelInterface $logger;

    public function __construct(
        array                         $configuration, $plugin_id, $plugin_definition,
        LoggerChannelFactoryInterface $loggerFactory,
    )
    {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
        $this->logger = $loggerFactory->get('esn_membership_manager');
    }

    public static function create(
        ContainerInterface $container,
        array              $configuration, $plugin_id, $plugin_definition
    ): self
    {
        /** @var LoggerChannelFactoryInterface $loggerFactory */
        $loggerFactory = $container->get('logger.factory');

        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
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

        try {
            $application->delete();
        } catch (Exception $e) {
            $this->logger->error('Unable to delete application @id: @message', ['@id' => $application->id(), '@message' => $e->getMessage()]);
            throw new Exception('Failed to complete deletion process');
        }
    }

    /**
     * {@inheritdoc}
     */
    public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface
    {
        $access = AccessResult::allowedIfHasPermission($account, 'delete applications');
        return $return_as_object ? $access : $access->isAllowed();
    }
}
