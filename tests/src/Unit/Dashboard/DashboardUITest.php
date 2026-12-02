<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Dashboard;

use Drupal\Core\Url;
use Drupal\esn_membership_manager\Dashboard\UI\BadgeVariant;
use Drupal\esn_membership_manager\Dashboard\UI\ButtonVariant;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardBadge;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardPanel;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction;
use Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;

/**
 * Unit tests for Dashboard UI builder classes and value objects.
 *
 * @covers       \Drupal\esn_membership_manager\Dashboard\UI\BadgeVariant
 * @covers       \Drupal\esn_membership_manager\Dashboard\UI\DashboardBadge
 * @covers       \Drupal\esn_membership_manager\Dashboard\UI\DashboardNavItem
 * @covers       \Drupal\esn_membership_manager\Dashboard\UI\DashboardQuickAction
 * @covers       \Drupal\esn_membership_manager\Dashboard\UI\DashboardPanel
 * @covers       \Drupal\esn_membership_manager\Dashboard\UI\DashboardSectionBuilder
 * @group esn_membership_manager
 */
class DashboardUITest extends MembershipManagerTestCase
{
    /**
     * Tests BadgeVariant default icons and DashboardBadge render arrays.
     */
    public function testBadgeVariantsAndRenderArray(): void
    {
        $this->assertSame('check_circle', BadgeVariant::Success->defaultIcon());
        $this->assertSame('warning_amber', BadgeVariant::Warning->defaultIcon());
        $this->assertSame('cancel', BadgeVariant::Error->defaultIcon());
        $this->assertSame('info', BadgeVariant::Info->defaultIcon());

        $badge = (new DashboardBadge('Approved', BadgeVariant::Success))->toRenderArray();
        $this->assertSame('inline_template', $badge['#type']);
        $this->assertSame('success', $badge['#context']['variant']);
        $this->assertSame('check_circle', $badge['#context']['icon']);
        $this->assertSame('Approved', $badge['#context']['label']);

        $customBadge = (new DashboardBadge('Pending', BadgeVariant::Warning, 'warning'))->toRenderArray();
        $this->assertSame('warning', $customBadge['#context']['icon']);
    }

    /**
     * Tests DashboardNavItem and DashboardQuickAction value objects.
     */
    public function testQuickActionAndNavItemDtos(): void
    {
        $navItem = new DashboardNavItem('Housing', 'home', 3, true);
        $this->assertSame('Housing', $navItem->label);
        $this->assertSame('home', $navItem->icon);
        $this->assertSame(3, $navItem->badgeCount);
        $this->assertTrue($navItem->hasAlert);

        $stringAction = new DashboardQuickAction('Wallet', '#wallet', 100, 'wallet', false);
        $this->assertSame('#wallet', $stringAction->getHrefString());

        $url = $this->createMock(Url::class);
        $url->method('toString')->willReturn('/housing');
        $urlAction = new DashboardQuickAction('Browse', $url, 10, 'home', true);
        $this->assertSame('/housing', $urlAction->getHrefString());
        $this->assertTrue($urlAction->external);
    }

    /**
     * Tests DashboardPanel table empty-state handling and cell normalisation.
     */
    public function testPanelTableEmptyStateAndCellNormalization(): void
    {
        $emptyPanel = (new DashboardPanel('Requests'))
            ->headerLink('Browse', '/properties', 'home', true)
            ->addClass('extra-panel')
            ->table(['col' => 'Column'], [], 'Nothing here yet.')
            ->toRenderArray();

        $this->assertSame(['panel', 'extra-panel'], $emptyPanel['#attributes']['class']);
        $this->assertSame('/properties', $emptyPanel['header']['#context']['url']);
        $this->assertTrue($emptyPanel['header']['#context']['external']);
        $this->assertArrayHasKey('table_empty', $emptyPanel);
        $this->assertSame('Nothing here yet.', $emptyPanel['table_empty']['#context']['message']);

        $badge = new DashboardBadge('Active', BadgeVariant::Success);
        $markupCell = ['#markup' => '<strong>Item</strong>'];

        $tablePanel = (new DashboardPanel('Active'))
            ->table(
                ['name' => 'Name', 'status' => 'Status', 'extra' => 'Extra'],
                [['name' => 'Alice', 'status' => $badge, 'extra' => $markupCell]],
            )
            ->toRenderArray();

        $this->assertSame('table', $tablePanel['table']['#type']);
        $this->assertSame('Alice', $tablePanel['table']['#rows'][0]['name']);
        $this->assertSame('inline_template', $tablePanel['table']['#rows'][0]['status']['data']['#type']);
        $this->assertSame($markupCell, $tablePanel['table']['#rows'][0]['extra']['data']);
    }

    /**
     * Tests DashboardPanel body() with string, render array, and DashboardRenderableInterface inputs.
     */
    public function testPanelBodyVariantsAndRenderableNesting(): void
    {
        $badge = new DashboardBadge('OK', BadgeVariant::Success);

        $panel = (new DashboardPanel('Variants'))
            ->body('Plain text', 'text_body')
            ->body(['#markup' => '<p>Array body</p>'], 'array_body')
            ->body($badge, 'renderable_body')
            ->infoGrid(['badge_field' => $badge])
            ->dividedBody(['col_renderable' => $badge, 'col_array' => ['#markup' => 'B']])
            ->addElement('renderable_el', $badge)
            ->toRenderArray();

        $this->assertSame('Plain text', $panel['text_body']['#context']['message']);
        $this->assertSame(['#markup' => '<p>Array body</p>'], $panel['array_body']['content']);
        $this->assertSame('inline_template', $panel['renderable_body']['content']['#type']);
        $this->assertSame('inline_template', $panel['grid']['badge_field']['#type']);
        $this->assertSame('inline_template', $panel['divided_body']['col_renderable']['#type']);
        $this->assertSame('inline_template', $panel['renderable_el']['#type']);
    }

    /**
     * Tests DashboardPanel header edit toggle, infoGrid, dividedBody, documentRow, and submit button.
     */
    public function testPanelHeaderEditInfoGridDividedBodyDocumentRowAndSubmit(): void
    {
        $field = DashboardPanel::infoField('Country', ['#type' => 'select'], readonly: true);
        $this->assertSame('readonly', $field['#attributes']['readonly']);
        $this->assertSame('-1', $field['#attributes']['tabindex']);
        $this->assertStringContainsString('info-item', $field['#prefix']);

        $panel = (new DashboardPanel('Details'))
            ->headerEditToggle('edit-personal-submit')
            ->infoGrid(['country' => $field])
            ->dividedBody(['a' => ['#markup' => 'A'], 'empty' => [], 'b' => ['#markup' => 'B']])
            ->documentRow('ID', 'Uploaded', 'badge', new DashboardBadge('OK', BadgeVariant::Success), false, false, 'status_badge')
            ->body('Hello')
            ->addElement('custom', ['#markup' => 'Custom'])
            ->addSubmitButton('Save', 'application', 'save_personal', ButtonVariant::Primary, true, [['country']])
            ->toRenderArray();

        $this->assertSame('edit-personal-submit', $panel['header']['#context']['submit_id']);
        $this->assertArrayHasKey('divider_1', $panel['divided_body']);
        $this->assertSame(['document-item', 'document-item--no-border'], $panel['document']['item']['#attributes']['class']);
        $this->assertSame(['::handleSectionSubmit'], $panel['submit']['#submit']);
        $this->assertSame(['::handleSectionValidate'], $panel['submit']['#validate']);
        $this->assertSame('application', $panel['submit']['#dashboard_section']);
        $this->assertSame('save_personal', $panel['submit']['#dashboard_action']);
        $this->assertSame([['country']], $panel['submit']['#limit_validation_errors']);
    }

    /**
     * Tests DashboardSectionBuilder including panels, hidden actions, elements, libraries, and weight.
     */
    public function testSectionBuilder(): void
    {
        $panel = new DashboardPanel('Panel 1');
        $badge = new DashboardBadge('Status', BadgeVariant::Info);

        $section = (new DashboardSectionBuilder('estia', 'Housing'))
            ->description('Line 1', 'Line 2')
            ->addClass('custom-section')
            ->addPanel($panel, 'requests')
            ->addHiddenAction('hidden_save', 'estia', 'save', 'edit-estia-save', 'Save', true)
            ->addElement('note', ['#markup' => '<p>Note</p>'])
            ->addElement('badge', $badge)
            ->attachLibrary('estia_housing/dashboard')
            ->weight(40);

        $this->assertSame('estia', $section->getID());

        $render = $section->toRenderArray();
        $this->assertSame('estia', $render['#attributes']['id']);
        $this->assertSame(['section', 'custom-section'], $render['#attributes']['class']);
        $this->assertSame(40, $render['#weight']);
        $this->assertSame(['estia_housing/dashboard'], $render['#attached']['library']);
        $this->assertSame(['Line 1', 'Line 2'], $render['description']['#context']['paragraphs']);
        $this->assertArrayHasKey('requests', $render);
        $this->assertArrayHasKey('note', $render);
        $this->assertSame('inline_template', $render['badge']['#type']);
        $this->assertSame('edit-estia-save', $render['hidden_actions']['hidden_save']['#attributes']['id']);
        $this->assertSame(['::handleSectionValidate'], $render['hidden_actions']['hidden_save']['#validate']);
    }
}
