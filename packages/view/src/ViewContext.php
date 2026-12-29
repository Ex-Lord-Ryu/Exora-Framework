<?php

declare(strict_types=1);

namespace Exora\View;

/**
 * Runtime state shared by a template and its layout while rendering:
 * sections, stacks, and the factory used for includes and layouts.
 */
class ViewContext
{
    /** @var array<string, string> */
    protected array $sections = [];

    /** @var list<string> */
    protected array $sectionStack = [];

    /** @var array<string, list<string>> */
    protected array $pushes = [];

    /** @var list<array{name: string, mode: string}> */
    protected array $pushStack = [];

    /** @var list<array{view: string, data: array<string, mixed>}> */
    protected array $componentStack = [];

    public function __construct(protected ViewFactory $factory)
    {
    }

    public function factory(): ViewFactory
    {
        return $this->factory;
    }

    public function startSection(string $name, ?string $content = null): void
    {
        if ($content !== null) {
            $this->sections[$name] = $content;

            return;
        }

        $this->sectionStack[] = $name;
        ob_start();
    }

    public function stopSection(): string
    {
        $name = array_pop($this->sectionStack);

        if ($name === null) {
            throw new ViewException('Cannot end a section without first starting one.');
        }

        $content = (string) ob_get_clean();

        if (array_key_exists($name, $this->sections)) {
            // A child view already defined this section; @parent marks where the
            // layout's own content should be injected.
            $this->sections[$name] = str_replace('@parent', $content, $this->sections[$name]);
        } else {
            $this->sections[$name] = $content;
        }

        return $name;
    }

    public function stopSectionAndShow(): void
    {
        $name = $this->stopSection();

        echo $this->yieldContent($name);
    }

    public function yieldContent(string $name, string $default = ''): string
    {
        $content = $this->sections[$name] ?? null;

        if ($content === null) {
            return $default;
        }

        return str_replace('@parent', '', $content);
    }

    public function sectionExists(string $name): bool
    {
        return array_key_exists($name, $this->sections);
    }

    public function startPush(string $name): void
    {
        $this->pushStack[] = ['name' => $name, 'mode' => 'push'];
        ob_start();
    }

    public function stopPush(): string
    {
        $entry = array_pop($this->pushStack);

        if ($entry === null) {
            throw new ViewException('Cannot end a push without first starting one.');
        }

        $content = (string) ob_get_clean();
        $this->pushes[$entry['name']][] = $content;

        return $entry['name'];
    }

    public function yieldPushContent(string $name): string
    {
        return implode('', $this->pushes[$name] ?? []);
    }

    /** @var array<string, true> */
    private array $onceKeys = [];

    public function once(string $key): bool
    {
        if (isset($this->onceKeys[$key])) {
            return false;
        }

        return $this->onceKeys[$key] = true;
    }

    /**
     * Start capturing a component's slot content.
     *
     * @param array<string, mixed> $data
     */
    public function startComponent(string $view, array $data = []): void
    {
        $this->componentStack[] = ['view' => $view, 'data' => $data];
        ob_start();
    }

    public function renderComponent(): void
    {
        $component = array_pop($this->componentStack);

        if ($component === null) {
            throw new ViewException('Cannot end a component without first starting one.');
        }

        $slot = (string) ob_get_clean();
        $data = array_merge($component['data'], ['slot' => new HtmlString($slot)]);

        echo $this->factory->make($component['view'], $data)->withContext($this)->render();
    }

    /**
     * Render a child view into a layout, providing the collected sections.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $mergeData
     */
    public function make(string $view, array $data = [], array $mergeData = []): View
    {
        return $this->factory->make($view, $data, $mergeData)->withContext($this);
    }

    /**
     * @return array<string, string>
     */
    public function sections(): array
    {
        return $this->sections;
    }

    public function setSection(string $name, string $content): void
    {
        $this->sections[$name] = $content;
    }
}
