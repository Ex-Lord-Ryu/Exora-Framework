<?php

declare(strict_types=1);

namespace Exora\View\Inertia;

use Exora\View\HtmlString;
use Exora\View\ViewFactory;

/**
 * Server half of the SPA adapter contract: renders a page shell with the
 * component name and props embedded as JSON, and builds JSON page payloads
 * for client-side navigation requests (X-Exora-Page header).
 */
class Page
{
    public const HEADER = 'X-Exora-Page';

    public function __construct(protected ViewFactory $views)
    {
    }

    /**
     * Render a full HTML page shell for a component.
     *
     * @param array<string, mixed> $props
     * @param array<string, mixed> $options shell (view name), title, version, rootId
     */
    public function render(string $component, array $props = [], array $options = []): HtmlString
    {
        $shell = (string) ($options['shell'] ?? 'app');
        $version = (string) ($options['version'] ?? '');

        $payload = $this->payload($component, $props, $version);

        $view = $this->views->make($shell, [
            'component' => $component,
            'props' => $props,
            'page' => new HtmlString($payload),
            'title' => (string) ($options['title'] ?? ''),
            'rootId' => (string) ($options['rootId'] ?? 'app'),
        ]);

        return new HtmlString($view->render());
    }

    /**
     * JSON payload embedded in the page and returned for client-side navigation.
     *
     * @param array<string, mixed> $props
     */
    public function payload(string $component, array $props = [], string $version = ''): string
    {
        $data = [
            'component' => $component,
            'props' => $props === [] ? new \stdClass() : $props,
            'url' => $this->currentUrl(),
        ];

        if ($version !== '') {
            $data['version'] = $version;
        }

        return (string) json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Build the response for a client-side navigation request. Returns null
     * when the request is not a page navigation.
     *
     * @param array<string, mixed> $props
     * @return array<string, mixed>|null
     */
    public function navigationPayload(string $headerValue, string $component, array $props = [], string $url = '/', string $version = ''): ?array
    {
        if (strtolower(trim($headerValue)) !== 'true') {
            return null;
        }

        $data = ['component' => $component, 'props' => $props === [] ? new \stdClass() : $props, 'url' => $url];

        if ($version !== '') {
            $data['version'] = $version;
        }

        return $data;
    }

    protected function currentUrl(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        return is_string($uri) && $uri !== '' ? $uri : '/';
    }

    public static function htmlAttribute(string $json): string
    {
        return htmlspecialchars($json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
