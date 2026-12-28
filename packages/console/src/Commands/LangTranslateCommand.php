<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Ai\AiManager;
use Exora\Ai\AiRequest;
use Exora\Ai\Message;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

/**
 * Fills the empty lines of a lang file with an AI provider. Run it while
 * developing and review the result; the running application never calls AI.
 */
class LangTranslateCommand extends LangCommand
{
    protected string $name = 'lang:translate';

    protected string $description = 'Translate the empty lines of lang/{code}.php with AI (--style=formal)';

    protected ?array $accepts = ['style'];

    private const BATCH = 40;

    public function handle(Input $input, Output $output): int
    {
        $code = $this->code($input, $output);

        if ($code === null) {
            return 1;
        }

        $catalog = $this->catalog();
        $catalog->sync($code);
        $lines = $catalog->read($code);
        $pending = array_values(array_map('strval', array_keys($lines, '', true)));

        if ($pending === []) {
            $output->success(Locale::choose('Tidak ada yang perlu diterjemahkan.', 'Nothing left to translate.'));

            return 0;
        }

        $manager = $this->app()->has(AiManager::class) ? $this->app()->make(AiManager::class) : null;

        if (!$manager instanceof AiManager) {
            $output->error(Locale::choose('AI belum tersedia: daftarkan AiServiceProvider.', 'AI is not available: register AiServiceProvider.'));

            return 1;
        }

        $style = (string) preg_replace('/[^A-Za-z -]/', '', (string) $input->option('style', 'formal'));
        $done = 0;

        try {
            foreach (array_chunk($pending, self::BATCH) as $batch) {
                foreach ($this->translate($manager, $code, $style, $batch) as $key => $line) {
                    $lines[$key] = $line;
                    $done++;
                }

                // Saved batch by batch, so a failure keeps what was finished.
                $catalog->write($code, $lines);
            }
        } catch (\Throwable $e) {
            $output->error($e->getMessage());

            return 1;
        }

        $left = count($pending) - $done;
        $output->success(Locale::choose(
            "{$done} kalimat diterjemahkan, {$left} dilewati. Periksa lang/{$code}.php sebelum dipakai.",
            "{$done} line(s) translated, {$left} skipped. Review lang/{$code}.php before using it.",
        ));

        return $left === 0 ? 0 : 1;
    }

    /**
     * @param list<string> $batch
     *
     * @return array<string, string> only translations that kept every placeholder
     */
    private function translate(AiManager $manager, string $code, string $style, array $batch): array
    {
        $response = $manager->provider()->generate(new AiRequest(
            messages: [Message::user((string) json_encode($batch, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))],
            system: "Translate the user interface texts in the JSON array from English into the language with code \"{$code}\", "
                . "in a {$style} style. Keep placeholders such as :name unchanged. "
                . 'Reply with only a JSON array of strings, same length and order.',
            options: ['max_tokens' => 4096],
        ));

        $json = (string) preg_replace('/^\s*```(?:json)?|```\s*$/', '', trim($response->content));
        $translated = json_decode($json, true);

        if (!is_array($translated) || !array_is_list($translated) || count($translated) !== count($batch)) {
            throw new \RuntimeException(Locale::choose('Jawaban AI tidak sesuai format.', 'The AI reply was not in the expected format.'));
        }

        $result = [];

        foreach ($batch as $index => $source) {
            $line = $translated[$index];

            if (is_string($line) && $line !== '' && $this->placeholders($line) === $this->placeholders($source)) {
                $result[$source] = $line;
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[a-z_]+/i', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    }
}
