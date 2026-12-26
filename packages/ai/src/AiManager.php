<?php

declare(strict_types=1);

namespace Exora\Ai;

use Exora\Ai\Contracts\AiProvider;
use Exora\Ai\Provider\AnthropicProvider;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\Provider\OpenAiCompatibleProvider;
use Exora\Core\Container\Container;

class AiManager
{
    /** @var array<string, AiProvider> */
    protected array $providers = [];

    /** @var array<string, callable(Container, array<string, mixed>): AiProvider> */
    protected array $creators = [];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(protected Container $container, protected array $config = [])
    {
    }

    public function provider(?string $name = null): AiProvider
    {
        $name ??= $this->getDefaultProvider();

        if (isset($this->providers[$name])) {
            return $this->providers[$name];
        }

        return $this->providers[$name] = $this->resolve($name);
    }

    public function extend(string $name, callable $creator): void
    {
        $this->creators[$name] = $creator;
    }

    /**
     * Swap in a provider instance (tests, fakes).
     */
    public function setProvider(AiProvider $provider, ?string $name = null): void
    {
        $this->providers[$name ?? $this->getDefaultProvider()] = $provider;
    }

    public function getDefaultProvider(): string
    {
        $default = $this->config['default'] ?? 'anthropic';

        return is_string($default) && $default !== '' ? $default : 'anthropic';
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    protected function resolve(string $name): AiProvider
    {
        if (isset($this->creators[$name])) {
            $provider = ($this->creators[$name])($this->container, $this->providerConfig($name));

            if (!$provider instanceof AiProvider) {
                throw new AiException("AI provider creator [{$name}] must return an AiProvider.");
            }

            return $provider;
        }

        $config = $this->providerConfig($name);
        $driver = (string) ($config['driver'] ?? $name);

        if ($driver === 'fake') {
            return new FakeProvider((string) ($config['model'] ?? 'fake-model'));
        }

        $http = $this->container->has(Http\HttpClient::class)
            ? $this->container->make(Http\HttpClient::class)
            : new Http\CurlHttpClient();

        if (!$http instanceof Http\HttpClient) {
            $http = new Http\CurlHttpClient();
        }

        $apiKey = (string) ($config['api_key'] ?? '');
        $model = (string) ($config['model'] ?? '');

        if ($driver === 'anthropic') {
            return new AnthropicProvider(
                $http,
                $apiKey,
                $model !== '' ? $model : AnthropicProvider::DEFAULT_MODEL,
                // An empty value in .env means the official address.
                (string) (($config['base_url'] ?? '') ?: 'https://api.anthropic.com'),
                bearer: ($config['auth'] ?? '') === 'bearer',
            );
        }

        if ($driver === 'openai' || $driver === 'openai-compatible') {
            return new OpenAiCompatibleProvider(
                $http,
                $apiKey,
                $model !== '' ? $model : OpenAiCompatibleProvider::DEFAULT_MODEL,
                (string) (($config['base_url'] ?? '') ?: 'https://api.openai.com/v1'),
            );
        }

        throw new AiException("AI provider [{$name}] has unsupported driver [{$driver}].");
    }

    /**
     * @return array<string, mixed>
     */
    protected function providerConfig(string $name): array
    {
        $providers = $this->config['providers'] ?? [];
        $config = is_array($providers) ? ($providers[$name] ?? null) : null;

        if (!is_array($config)) {
            throw new AiException("AI provider [{$name}] is not configured.");
        }

        return $config;
    }
}
