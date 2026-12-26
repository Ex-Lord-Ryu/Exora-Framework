<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Core\Env\Dotenv;
use PHPUnit\Framework\TestCase;

/**
 * The skeleton's config files must honour every variable in its .env.example.
 */
class SkeletonConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        Dotenv::clear();
    }

    public function test_env_example_defaults_keep_the_built_in_values(): void
    {
        foreach (Dotenv::parse((string) file_get_contents($this->path('.env.example'))) as $key => $value) {
            Dotenv::set($key, $value);
        }

        $database = $this->load('database');
        $this->assertSame('sqlite', $database['default']);
        $this->assertStringEndsWith('database.sqlite', $database['connections']['sqlite']['database']);
        $this->assertSame(120, $this->load('session')['lifetime']);
        $this->assertSame(['default' => 'file', 'level' => 'debug', 'days' => 14], $this->load('logging'));
        $this->assertSame('claude-sonnet-5-5', $this->load('ai')['providers']['anthropic']['model']);
        $this->assertSame('gpt-4o-mini', $this->load('ai')['providers']['openai']['model']);
        $this->assertSame('mono', $this->load('app')['theme']);
        $this->assertTrue($this->load('app')['theme_picker']);
        $this->assertSame('log', $this->load('mail')['driver']);
        $this->assertSame(587, $this->load('mail')['smtp']['port']);
        $this->assertSame('tls', $this->load('mail')['smtp']['encryption']);
    }

    public function test_empty_values_fall_back_to_the_defaults(): void
    {
        foreach (['DB_DATABASE', 'DB_CHARSET', 'DB_SOCKET', 'SESSION_LIFETIME', 'LOG_CHANNEL', 'LOG_LEVEL'] as $key) {
            Dotenv::set($key, '');
        }

        $database = $this->load('database');
        $this->assertStringEndsWith('database.sqlite', $database['connections']['sqlite']['database']);
        $this->assertSame('exora', $database['connections']['mysql']['database']);
        $this->assertSame('utf8mb4', $database['connections']['mysql']['charset']);
        $this->assertNull($database['connections']['mysql']['unix_socket']);
        $this->assertSame(120, $this->load('session')['lifetime']);
        $this->assertSame(['default' => 'file', 'level' => 'debug', 'days' => 14], $this->load('logging'));
    }

    public function test_the_theme_can_be_chosen_and_the_picker_turned_off(): void
    {
        Dotenv::set('APP_THEME', 'ocean');
        Dotenv::set('APP_THEME_PICKER', 'false');

        $this->assertSame('ocean', $this->load('app')['theme']);
        $this->assertFalse($this->load('app')['theme_picker']);
    }

    public function test_every_theme_in_the_picker_has_its_colours(): void
    {
        $css = (string) file_get_contents($this->path('public/css/app.css'));
        preg_match_all("/'([a-z]+)' => __\(/", (string) file_get_contents($this->path('resources/views/components/theme-picker.exo.php')), $themes);

        $this->assertCount(6, $themes[1]);

        foreach ($themes[1] as $theme) {
            $this->assertStringContainsString('data-palette="' . $theme . '"]', $css);
            $this->assertStringContainsString('.swatch--' . $theme, $css);
        }
    }

    public function test_variables_are_read(): void
    {
        $values = [
            'DB_CHARSET' => 'latin1', 'DB_SOCKET' => '/tmp/mysql.sock', 'SESSION_LIFETIME' => '30',
            'LOG_CHANNEL' => 'stderr', 'LOG_LEVEL' => 'error', 'AI_MODEL' => 'shared',
            'ANTHROPIC_MODEL' => 'a-model',
        ];

        foreach ($values as $key => $value) {
            Dotenv::set($key, $value);
        }

        $mysql = $this->load('database')['connections']['mysql'];
        $this->assertSame('latin1', $mysql['charset']);
        $this->assertSame('/tmp/mysql.sock', $mysql['unix_socket']);
        $this->assertSame(30, $this->load('session')['lifetime']);
        $this->assertSame(['default' => 'stderr', 'level' => 'error', 'days' => 14], $this->load('logging'));

        // A provider-specific model wins; AI_MODEL stays as the fallback.
        $providers = $this->load('ai')['providers'];
        $this->assertSame('a-model', $providers['anthropic']['model']);
        $this->assertSame('shared', $providers['openai']['model']);
    }

    protected function path(string $file): string
    {
        return dirname(__DIR__, 2) . '/skeleton/' . $file;
    }

    /**
     * @return array<string, mixed>
     */
    protected function load(string $name): array
    {
        $file = $this->path("config/{$name}.php");
        $this->assertFileExists($file);

        return require $file;
    }
}
