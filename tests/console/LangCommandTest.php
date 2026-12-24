<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Ai\AiManager;
use Exora\Ai\Provider\FakeProvider;
use Exora\Console\Input;
use Exora\Console\Kernel;
use Exora\Console\Lang\Catalog;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Validation\Factory;
use PHPUnit\Framework\TestCase;

class LangCommandTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-lang-' . uniqid();
        mkdir($this->base . '/app', 0775, true);
        mkdir($this->base . '/lang');
        file_put_contents($this->base . '/app/Page.php', <<<'PHP'
<?php
__('Save');
__("It's :count files", ['count' => 2]);
__('Don\'t stop');
__($variable);
$object->__('not a helper');
PHP);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->base . '/{app,lang,storage}/*', GLOB_BRACE) ?: [] as $file) {
            @unlink($file);
        }

        foreach (['app', 'lang', 'storage', ''] as $folder) {
            @rmdir($this->base . '/' . $folder);
        }

        Application::setInstance(null);
    }

    public function test_add_lists_every_text_and_keeps_what_is_already_translated(): void
    {
        $catalog = new Catalog($this->base);
        $catalog->write('ja', ['Save' => '保存']);

        [$code, $output] = $this->run_('lang:add', 'ja');

        $this->assertSame(0, $code, $output);
        $lines = $catalog->read('ja');
        $this->assertSame('保存', $lines['Save']);
        $this->assertSame('', $lines["It's :count files"]);
        $this->assertSame('', $lines["Don't stop"]);
        $this->assertSame('', $lines['The :attribute field is required.'], 'validation messages of an unshipped language');
        $this->assertArrayNotHasKey('not a helper', $lines);
    }

    public function test_check_fails_while_something_is_missing_and_names_unused_lines(): void
    {
        (new Catalog($this->base))->write('id', ['Save' => 'Simpan', 'Old line' => 'Lama']);

        [$code, $output] = $this->run_('lang:check');

        $this->assertSame(1, $code);
        $this->assertStringContainsString("Don't stop", $output);
        $this->assertStringContainsString('~ Old line', $output);
        $this->assertStringNotContainsString(':attribute', $output, 'the framework ships Indonesian validation');
    }

    public function test_translate_fills_empty_lines_and_refuses_lost_placeholders(): void
    {
        $catalog = new Catalog($this->base);
        $catalog->write('id', ['Save' => 'Simpan', "It's :count files" => '', "Don't stop" => '']);
        $fake = new FakeProvider();
        $fake->respondWith('```json' . "\n" . '["Ada berkas", "Jangan berhenti"]' . "\n" . '```');

        [$code, $output] = $this->run_('lang:translate', 'id', $fake);

        $this->assertSame(1, $code, $output);
        $lines = $catalog->read('id');
        $this->assertSame('Simpan', $lines['Save'], 'never overwritten');
        $this->assertSame('Jangan berhenti', $lines["Don't stop"]);
        $this->assertSame('', $lines["It's :count files"], 'the reply dropped :count');
        $this->assertStringContainsString('formal', (string) $fake->lastRequest()?->system);
    }

    public function test_a_code_is_required_and_cannot_leave_the_lang_folder(): void
    {
        $this->assertSame(1, $this->run_('lang:add', '../x')[0]);
        $this->assertFileDoesNotExist($this->base . '/x.php');
    }

    public function test_validation_messages_of_another_language_come_from_the_lang_file(): void
    {
        (new Catalog($this->base))->write('ja', ['The :attribute field is required.' => ':attribute は必須です。']);
        $app = $this->app('ja');
        $factory = $app->make(Factory::class);
        $this->assertInstanceOf(Factory::class, $factory);

        $errors = $factory->make(['name' => ''], ['name' => 'required'])->errors();

        $this->assertSame('name は必須です。', $errors->first('name'));
    }

    private function app(string $locale): Application
    {
        file_put_contents($this->base . '/.env', '');
        $app = new Application($this->base);
        $app->instance('config', new \Exora\Core\Config\Repository(['app' => ['locale' => $locale]]));
        $app->registerProviders(DefaultProviders::all());

        return $app;
    }

    /**
     * @return array{int, string}
     */
    private function run_(string $command, ?string $argument = null, ?FakeProvider $fake = null): array
    {
        $app = $this->app('en');
        $console = (new Kernel($app))->console();

        if ($fake !== null) {
            $manager = $app->make(AiManager::class);
            $this->assertInstanceOf(AiManager::class, $manager);
            $manager->setProvider($fake, $manager->getDefaultProvider());
        }

        $stream = fopen('php://memory', 'w+');
        $this->assertIsResource($stream);
        $found = $console->commands()[$command] ?? null;
        $this->assertNotNull($found, $command);
        $code = $found->handle(new Input(array_values(array_filter(['exora', $argument]))), new Output($stream));
        rewind($stream);

        return [$code, (string) stream_get_contents($stream)];
    }
}
