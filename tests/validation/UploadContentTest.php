<?php

declare(strict_types=1);

namespace Exora\Tests\Validation;

use Exora\Http\Message\UploadedFile;
use Exora\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UploadContentTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
    }

    /**
     * @return iterable<string, array{string, string, string, bool}>
     */
    public static function cases(): iterable
    {
        $png = (string) base64_decode(self::PNG);
        $html = '<!DOCTYPE html><html><body>bukan gambar</body></html>';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"></svg>';

        yield 'real png' => ['image', 'a.png', $png, true];
        yield 'html renamed to png' => ['image', 'a.png', $html, false];
        yield 'png renamed to html' => ['image', 'a.html', $png, false];
        yield 'svg is not an image' => ['image', 'a.svg', $svg, false];
        yield 'mimes real png' => ['mimes:png,jpg', 'a.png', $png, true];
        yield 'mimes html renamed to png' => ['mimes:png', 'a.png', $html, false];
        yield 'mimes plain text' => ['mimes:txt,csv', 'a.csv', "a,b\n1,2\n", true];
        yield 'mimes html renamed to txt' => ['mimes:txt', 'a.txt', $html, false];
        yield 'mimes unknown extension' => ['mimes:xyz', 'a.xyz', 'data', false];
    }

    #[DataProvider('cases')]
    public function test_file_rules_check_content(string $rule, string $name, string $content, bool $passes): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'exora');
        file_put_contents($path, $content);
        $this->files[] = $path;

        $file = new UploadedFile($path, $name, 'image/png', strlen($content));

        $this->assertSame($passes, Validator::make(['f' => $file], ['f' => $rule])->passes());
    }
}
