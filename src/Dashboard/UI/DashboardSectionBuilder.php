<?php

declare(strict_types=1);

namespace Drupal\esn_membership_manager\Dashboard\UI;

use Drupal\Component\Render\MarkupInterface;

/**
 * Fluent builder for a top-level dashboard .section container.
 */
class DashboardSectionBuilder implements DashboardRenderableInterface
{
    private string $id;
    private string|MarkupInterface $title;
    /** @var array<int, string|MarkupInterface> */
    private array $descriptions = [];
    /** @var array<string, array<string, mixed>> */
    private array $elements = [];
    /** @var array<string, array<string, mixed>> */
    private array $hiddenActions = [];
    /** @var string[] */
    private array $libraries = [];
    /** @var string[] */
    private array $classes = ['section'];
    private ?int $weight = null;

    /**
     * Constructs a DashboardSectionBuilder with the given HTML anchor ID and heading title.
     */
    public function __construct(
        string                 $id,
        string|MarkupInterface $title,
    )
    {
        $this->id = $id;
        $this->title = $title;
    }

    /**
     * Returns the section's machine ID / HTML anchor.
     */
    public function getID(): string
    {
        return $this->id;
    }

    /**
     * Adds one or more descriptive paragraphs displayed below the section heading.
     */
    public function description(string|MarkupInterface ...$paragraphs): self
    {
        foreach ($paragraphs as $paragraph) {
            $this->descriptions[] = $paragraph;
        }
        return $this;
    }

    /**
     * Adds an extra CSS class to the section wrapper.
     */
    public function addClass(string $class): self
    {
        if (!in_array($class, $this->classes, true)) {
            $this->classes[] = $class;
        }
        return $this;
    }

    /**
     * Appends a DashboardPanel to this section.
     */
    public function addPanel(DashboardPanel $panel, ?string $key = null): self
    {
        $panelKey = $key ?? ('panel_' . count($this->elements));
        $this->elements[$panelKey] = $panel->toRenderArray();
        return $this;
    }

    /**
     * Adds a hidden form submit button (e.g. for inline edit toggles or auto-submit file uploads) wired to
     * MembershipDashboard's central action dispatcher.
     *
     * @param string $key Render-array key inside this section's hidden_actions container.
     * @param string $sectionID Plugin ID of the owning InteractiveDashboardSectionInterface section.
     * @param string $action Action identifier passed to validateAction() / submitAction().
     * @param string $domID HTML id attribute referenced by DashboardPanel::headerEditToggle() or auto-submit JS.
     * @param string|MarkupInterface $value Button value label.
     * @param bool $validate Whether to attach button-scoped ::handleSectionValidate.
     */
    public function addHiddenAction(
        string                 $key,
        string                 $sectionID,
        string                 $action,
        string                 $domID,
        string|MarkupInterface $value = 'Submit',
        bool                   $validate = false,
    ): self
    {
        $button = [
            '#type' => 'submit',
            '#value' => $value,
            '#name' => 'dashboard_' . $sectionID . '_' . $action,
            '#submit' => ['::handleSectionSubmit'],
            '#dashboard_section' => $sectionID,
            '#dashboard_action' => $action,
            '#attributes' => [
                'id' => $domID,
            ],
        ];

        if ($validate) {
            $button['#validate'] = ['::handleSectionValidate'];
        }

        $this->hiddenActions[$key] = $button;
        return $this;
    }

    /**
     * Escape hatch for adding arbitrary Drupal render/form elements to this section.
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
     * Attaches a Drupal asset library to this section.
     */
    public function attachLibrary(string $library): self
    {
        if (!in_array($library, $this->libraries, true)) {
            $this->libraries[] = $library;
        }
        return $this;
    }

    /**
     * Sets the render weight for this section.
     */
    public function weight(int $weight): self
    {
        $this->weight = $weight;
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
                'id' => $this->id,
            ],
            'title' => [
                '#type' => 'inline_template',
                '#template' => '<h2>{{ title }}</h2>',
                '#context' => [
                    'title' => $this->title,
                ],
            ],
        ];

        if ($this->weight !== null) {
            $render['#weight'] = $this->weight;
        }

        if (!empty($this->libraries)) {
            $render['#attached']['library'] = $this->libraries;
        }

        if (!empty($this->descriptions)) {
            $render['description'] = [
                '#type' => 'inline_template',
                '#template' => '<div class="section-description">{% for paragraph in paragraphs %}<p>{{ paragraph }}</p>{% endfor %}</div>',
                '#context' => [
                    'paragraphs' => $this->descriptions,
                ],
            ];
        }

        foreach ($this->elements as $key => $element) {
            $render[$key] = $element;
        }

        if (!empty($this->hiddenActions)) {
            $render['hidden_actions'] = [
                    '#type' => 'container',
                    '#attributes' => [
                        'style' => 'display: none;',
                    ],
                ] + $this->hiddenActions;
        }

        return $render;
    }
}
