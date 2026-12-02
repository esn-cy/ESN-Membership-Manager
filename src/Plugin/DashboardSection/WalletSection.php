<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Plugin\DashboardSection;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\esn_membership_manager\Attribute\DashboardSection;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\esn_membership_manager\Dashboard\DashboardSectionPluginBase;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardPanel;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder;
use Drupal\esn_membership_manager\Entity\Application\ApplicationField;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Built-in dashboard section for adding passes and ESNcards to Google / Apple Wallet.
 */
#[DashboardSection(
    id: 'wallet',
    label: new TranslatableMarkup('Digital Wallets'),
    icon: 'wallet',
    weight: 20,
)]
class WalletSection extends DashboardSectionPluginBase
{
    protected MembershipSettings $membershipSettings;

    /**
     * Constructs a WalletSection plugin instance.
     *
     * @param array<string, mixed> $configuration Plugin configuration array.
     * @param string $plugin_id The plugin ID.
     * @param mixed $plugin_definition The plugin implementation definition.
     */
    public function __construct(
        array                  $configuration, $plugin_id, $plugin_definition,
        ConfigFactoryInterface $configFactory,
    )
    {
        parent::__construct($configuration, $plugin_id, $plugin_definition);
        $this->membershipSettings = new MembershipSettings($configFactory);
    }

    /**
     * {@inheritDoc}
     */
    public static function create(
        ContainerInterface $container,
        array              $configuration, $plugin_id, $plugin_definition,
    ): static
    {
        /** @var ConfigFactoryInterface $configFactory */
        $configFactory = $container->get('config.factory');

        return new static(
            $configuration,
            $plugin_id,
            $plugin_definition,
            $configFactory,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function isApplicable(ApplicationInterface $application): bool
    {
        return $application->isApproved() && (
                $this->membershipSettings->getGoogleWalletSwitch() ||
                $this->membershipSettings->getAppleWalletSwitch()
            );
    }

    /**
     * {@inheritDoc}
     */
    public function getQuickActions(ApplicationInterface $application): array
    {
        return [
            new DashboardQuickAction(
                label: $this->t('Add to Wallet'),
                href: '#wallet',
                priority: 100,
                icon: 'wallet',
            ),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function build(ApplicationInterface $application, FormStateInterface $form_state): DashboardSectionBuilder
    {
        $googleEnabled = $this->membershipSettings->getGoogleWalletSwitch();
        $appleEnabled = $this->membershipSettings->getAppleWalletSwitch();

        $passToken = $application->getValue(ApplicationField::PassToken);
        $googlePassUrl = $googleEnabled
            ? Url::fromRoute('esn_membership_manager.add_to_google_wallet', ['identifier' => $passToken], ['absolute' => true])->toString()
            : null;
        $applePassUrl = $appleEnabled
            ? Url::fromRoute('esn_membership_manager.download_apple_pass', ['identifier' => $passToken], ['absolute' => true])->toString()
            : null;

        $columns = [
            'pass' => $this->buildWalletColumn(
                $this->membershipSettings->getPassName(),
                $googlePassUrl,
                $applePassUrl,
            ),
        ];

        if ($application->isPaid()) {
            $cardNumber = $application->getValue(ApplicationField::ESNcardNumber);
            $googleCardUrl = $googleEnabled
                ? Url::fromRoute('esn_membership_manager.add_to_google_wallet', ['identifier' => $cardNumber], ['absolute' => true])->toString()
                : null;
            $appleCardUrl = $appleEnabled
                ? Url::fromRoute('esn_membership_manager.download_apple_pass', ['identifier' => $cardNumber], ['absolute' => true])->toString()
                : null;

            if (!empty($googleCardUrl) || !empty($appleCardUrl)) {
                $columns['card'] = $this->buildWalletColumn(
                    $this->t('ESNcard'),
                    $googleCardUrl,
                    $appleCardUrl,
                );
            }
        }

        $panel = (new DashboardPanel($this->t('Add to Wallet')))
            ->dividedBody($columns);

        return $this->createSection($this->t('Digital Wallets'))
            ->addPanel($panel, 'add_to_wallet');
    }

    /**
     * Builds one column (Pass or ESNcard) containing Google and/or Apple Wallet badge links.
     *
     * @param string|MarkupInterface $heading Column heading label.
     * @return array<string, mixed>
     */
    private function buildWalletColumn(mixed $heading, ?string $googleUrl, ?string $appleUrl): array
    {
        return [
            '#type' => 'inline_template',
            '#template' => '
                <div>
                    <h4>{{ heading }}</h4>
                    {% if google_url is not empty %}
                    <a href="{{ google_url }}">
                        <img alt="Add to Google Wallet"
                             src="https://esncy.org/sites/default/files/2025-12/add_to_google_wallet_badge.png"
                             height="45">
                    </a>
                    {% endif %}
                    {% if apple_url is not empty %}
                    <a href="{{ apple_url }}">
                        <img alt="Add to Apple Wallet"
                             src="https://esncy.org/sites/default/files/2026-02/Add_to_Apple_Wallet.png"
                             height="45">
                    </a>
                    {% endif %}
                </div>',
            '#context' => [
                'heading' => $heading,
                'google_url' => $googleUrl,
                'apple_url' => $appleUrl,
            ],
        ];
    }
}
