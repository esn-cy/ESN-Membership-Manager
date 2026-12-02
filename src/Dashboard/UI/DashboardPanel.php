<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard\UI;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Url;

/**
 * Fluent builder for a dashboard .panel card.
 */
class DashboardPanel implements DashboardRenderableInterface
{
    private string|MarkupInterface $title;
    /** @var array<string, mixed>|null */
    private ?array $headerAction = null;
    /** @var array<string, mixed> */
    private array $elements = [];
    /** @var string[] */
    private array $classes = ['panel'];

    /**
     * Constructs a DashboardPanel with the given header title.
     */
    public function __construct(
        string|MarkupInterface $title,
    )
    {
        $this->title = $title;
    }

    /**
     * Adds an extra CSS class to the panel container.
     */
    public function addClass(string $class): self
    {
        if (!in_array($class, $this->classes, true)) {
            $this->classes[] = $class;
        }
        return $this;
    }

    /**
     * Adds a navigation link in the panel header (not intercepted by edit-toggle JS).
     */
    public function headerLink(
        string|MarkupInterface $label,
        Url|string             $url,
        ?string                $icon = null,
        bool                   $external = false,
    ): self
    {
        $this->headerAction = [
            'type' => 'link',
            'label' => $label,
            'url' => $url instanceof Url ? $url->toString() : $url,
            'icon' => $icon,
            'external' => $external,
        ];
        return $this;
    }

    /**
     * Adds an inline Edit/Save toggle in the panel header bound to a hidden submit button ID.
     */
    public function headerEditToggle(
        string                 $submitElementID,
        string|MarkupInterface $label = 'Edit',
    ): self
    {
        $this->headerAction = [
            'type' => 'edit',
            'label' => $label,
            'submit_id' => $submitElementID,
        ];
        return $this;
    }

    /**
     * Adds a panel body block.
     *
     * @param string|MarkupInterface|DashboardRenderableInterface|array<string, mixed> $content
     */
    public function body(
        string|MarkupInterface|DashboardRenderableInterface|array $content,
        string                                                    $key = 'body',
    ): self
    {
        if ($content instanceof DashboardRenderableInterface) {
            $this->elements[$key] = [
                '#type' => 'container',
                '#attributes' => ['class' => ['panel-body']],
                'content' => $content->toRenderArray(),
            ];
        } elseif (is_array($content)) {
            $this->elements[$key] = [
                '#type' => 'container',
                '#attributes' => ['class' => ['panel-body']],
                'content' => $content,
            ];
        } else {
            $this->elements[$key] = [
                '#type' => 'inline_template',
                '#template' => '<div class="panel-body"><p>{{ message }}</p></div>',
                '#context' => [
                    'message' => $content,
                ],
            ];
        }
        return $this;
    }

    /**
     * Adds a consistent empty-state message inside the panel.
     */
    public function emptyState(
        string|MarkupInterface $message,
        ?string                $icon = null,
        string                 $key = 'empty',
    ): self
    {
        $this->elements[$key] = [
            '#type' => 'inline_template',
            '#template' => '<div class="panel-body panel-empty">{% if icon %}<span class="material-symbols-outlined panel-empty-icon">{{ icon }}</span>{% endif %}<p>{{ message }}</p></div>',
            '#context' => [
                'message' => $message,
                'icon' => $icon,
            ],
        ];
        return $this;
    }

    /**
     * Adds a styled panel table, or an empty state when $rows is empty and $emptyMessage is set.
     *
     * Cells may be plain strings, DashboardRenderableInterface instances, render arrays, or standard Drupal table cell
     * arrays (['data' => ...]).
     *
     * @param array<string, string|MarkupInterface> $headers
     * @param array<int, array<string|int, mixed>> $rows
     */
    public function table(
        array                       $headers,
        array                       $rows,
        string|MarkupInterface|null $emptyMessage = null,
        string                      $key = 'table',
    ): self
    {
        if (empty($rows)) {
            if ($emptyMessage !== null) {
                $this->emptyState($emptyMessage, key: $key . '_empty');
            }
            return $this;
        }

        $normalizedRows = [];
        foreach ($rows as $row) {
            $normalizedRow = [];
            foreach ($row as $colKey => $cell) {
                if ($cell instanceof DashboardRenderableInterface) {
                    $normalizedRow[$colKey] = ['data' => $cell->toRenderArray()];
                } elseif (is_array($cell) && !array_key_exists('data', $cell) && (isset($cell['#type']) || isset($cell['#markup']))) {
                    $normalizedRow[$colKey] = ['data' => $cell];
                } else {
                    $normalizedRow[$colKey] = $cell;
                }
            }
            $normalizedRows[] = $normalizedRow;
        }

        $this->elements[$key] = [
            '#type' => 'table',
            '#header' => $headers,
            '#rows' => $normalizedRows,
            '#attributes' => [
                'class' => ['panel-table'],
            ],
        ];

        return $this;
    }

    /**
     * Adds a .panel-body.info-grid container holding field render arrays.
     *
     * @param array<string, array<string, mixed>|DashboardRenderableInterface> $fields
     */
    public function infoGrid(array $fields, string $key = 'grid'): self
    {
        $container = [
            '#type' => 'container',
            '#attributes' => [
                'class' => ['panel-body', 'info-grid'],
            ],
        ];

        foreach ($fields as $fieldKey => $field) {
            $container[$fieldKey] = $field instanceof DashboardRenderableInterface
                ? $field->toRenderArray()
                : $field;
        }

        $this->elements[$key] = $container;
        return $this;
    }

    /**
     * Helper to wrap a Drupal Form API field in the standard .info-item markup.
     *
     * @param string|MarkupInterface $label Field label text.
     * @param array<string, mixed> $element Drupal Form API element definition.
     * @param bool $readonly Whether to mark the input readonly (also sets tabindex="-1" on select elements).
     * @param bool $panelInput Whether to add the .panel-input wrapper class for standalone full-width panel inputs.
     * @return array<string, mixed>
     */
    public static function infoField(
        string|MarkupInterface $label,
        array                  $element,
        bool                   $readonly = false,
        bool                   $panelInput = false,
    ): array
    {
        $element['#attributes']['class'][] = 'info-value';

        if ($readonly) {
            $element['#attributes']['readonly'] = 'readonly';
            if (($element['#type'] ?? '') === 'select') {
                $element['#attributes']['tabindex'] = '-1';
            }
        }

        $wrapperClass = $panelInput ? 'info-item panel-input' : 'info-item';
        $escapedLabel = htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8');
        $element['#prefix'] = '<div class="' . $wrapperClass . '"><label>' . $escapedLabel . '</label>';
        $element['#suffix'] = '</div>';

        return $element;
    }

    /**
     * Adds a .divided-panel-body container with automatic vertical dividers between columns.
     *
     * @param array<string|int, array<string, mixed>|DashboardRenderableInterface> $columns
     */
    public function dividedBody(array $columns, string $key = 'divided_body'): self
    {
        $container = [
            '#type' => 'container',
            '#attributes' => [
                'class' => ['divided-panel-body'],
            ],
        ];

        $index = 0;
        foreach ($columns as $colKey => $column) {
            if (empty($column)) {
                continue;
            }
            if ($index > 0) {
                $container['divider_' . $index] = [
                    '#markup' => '<div class="panel-divider"></div>',
                ];
            }
            $container[(string)$colKey] = $column instanceof DashboardRenderableInterface
                ? $column->toRenderArray()
                : $column;
            $index++;
        }

        $this->elements[$key] = $container;
        return $this;
    }

    /**
     * Adds a .document-list row with icon, title, subtitle, and trailing badge or upload element.
     *
     * @param string|MarkupInterface $title Document row title.
     * @param string|MarkupInterface $subtitle Status or helper text displayed beneath the title.
     * @param string $icon Material Symbols Outlined icon ligature name.
     * @param array<string, mixed>|DashboardRenderableInterface $trailing Trailing element (e.g. a DashboardBadge or managed_file render array).
     * @param bool $isError Whether to apply error styling to the icon and subtitle.
     * @param bool $borderTop Whether to render a top divider border on the row.
     * @param string $trailingKey Render-array key for the trailing element (important for Form API field names).
     * @param string $key Render-array key for the document-list container within this panel.
     */
    public function documentRow(
        string|MarkupInterface             $title,
        string|MarkupInterface             $subtitle,
        string                             $icon,
        array|DashboardRenderableInterface $trailing,
        bool                               $isError = false,
        bool                               $borderTop = true,
        string                             $trailingKey = 'trailing',
        string                             $key = 'document',
    ): self
    {
        $this->elements[$key] = [
            '#type' => 'container',
            '#attributes' => ['class' => ['document-list']],
            'item' => [
                '#type' => 'container',
                '#attributes' => [
                    'class' => $borderTop ? ['document-item'] : ['document-item', 'document-item--no-border'],
                ],
                'info' => [
                    '#type' => 'inline_template',
                    '#template' => '
                        <div class="document-info">
                            <div class="icon-wrap{% if is_error %} icon-error{% endif %}"><span class="material-symbols-outlined">{{ icon }}</span></div>
                            <div>
                                <div class="document-title">{{ title }}</div>
                                <div class="{% if is_error %}text-error{% else %}text-muted{% endif %} text-sm">{{ subtitle }}</div>
                            </div>
                        </div>',
                    '#context' => [
                        'icon' => $icon,
                        'title' => $title,
                        'subtitle' => $subtitle,
                        'is_error' => $isError,
                    ],
                ],
                $trailingKey => $trailing instanceof DashboardRenderableInterface
                    ? $trailing->toRenderArray()
                    : $trailing,
            ],
        ];

        return $this;
    }

    /**
     * Adds a form submit button wired to MembershipDashboard's central section dispatcher.
     *
     * @param string|MarkupInterface $label Button label.
     * @param string $sectionID Plugin ID of the owning InteractiveDashboardSectionInterface section.
     * @param string $action Action identifier passed to validateAction() / submitAction().
     * @param ButtonVariant $variant Visual button style variant.
     * @param bool $validate Whether to attach button-scoped ::handleSectionValidate.
     * @param array<int, array<int, string>> $limitValidationErrors Optional Form API #limit_validation_errors paths.
     * @param string $key Render-array key for the button within this panel.
     */
    public function addSubmitButton(
        string|MarkupInterface $label,
        string                 $sectionID,
        string                 $action,
        ButtonVariant          $variant = ButtonVariant::Primary,
        bool                   $validate = false,
        array                  $limitValidationErrors = [],
        string                 $key = 'submit',
    ): self
    {
        $button = [
            '#type' => 'submit',
            '#value' => $label,
            '#name' => 'dashboard_' . $sectionID . '_' . $action,
            '#submit' => ['::handleSectionSubmit'],
            '#dashboard_section' => $sectionID,
            '#dashboard_action' => $action,
            '#attributes' => [
                'class' => ['panel-button', $variant->value],
            ],
        ];

        if ($validate) {
            $button['#validate'] = ['::handleSectionValidate'];
        }

        if (!empty($limitValidationErrors)) {
            $button['#limit_validation_errors'] = $limitValidationErrors;
        }

        $this->elements[$key] = $button;
        return $this;
    }

    /**
     * Escape hatch for adding arbitrary Drupal Form API / render elements to this panel.
     *
     * @param array<string, mixed>|DashboardRenderableInterface $element
     */
    public function addElement(string $key, array|DashboardRenderableInterface $element): self
    {
        $this->elements[$key] = $element instanceof DashboardRenderableInterface
            ? $element->toRenderArray()
            : $element;
        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function toRenderArray(): array
    {
        $render = [
            '#type' => 'container',
            '#attributes' => [
                'class' => $this->classes,
            ],
            'header' => $this->buildHeader(),
        ];

        foreach ($this->elements as $key => $element) {
            $render[$key] = $element;
        }

        return $render;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildHeader(): array
    {
        if ($this->headerAction === null) {
            return [
                '#type' => 'inline_template',
                '#template' => '<div class="panel-header"><h3>{{ title }}</h3></div>',
                '#context' => [
                    'title' => $this->title,
                ],
            ];
        }

        if ($this->headerAction['type'] === 'edit') {
            return [
                '#type' => 'inline_template',
                '#template' => '<div class="panel-header"><h3>{{ title }}</h3><a href="#" class="panel-button-text" data-dashboard-edit="true" data-submit-id="{{ submit_id }}">{{ label }}</a></div>',
                '#context' => [
                    'title' => $this->title,
                    'submit_id' => $this->headerAction['submit_id'],
                    'label' => $this->headerAction['label'],
                ],
            ];
        }

        return [
            '#type' => 'inline_template',
            '#template' => '<div class="panel-header"><h3>{{ title }}</h3><a href="{{ url }}" class="panel-header-link"{% if external %} target="_blank" rel="noopener noreferrer"{% endif %}>{% if icon %}<span class="material-symbols-outlined">{{ icon }}</span>{% endif %}{{ label }}</a></div>',
            '#context' => [
                'title' => $this->title,
                'url' => $this->headerAction['url'],
                'label' => $this->headerAction['label'],
                'icon' => $this->headerAction['icon'],
                'external' => $this->headerAction['external'],
            ],
        ];
    }
}
