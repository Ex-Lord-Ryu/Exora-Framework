<?php

declare(strict_types=1);

namespace Exora\Ai\Structured;

use Exora\Ai\AiException;
use Exora\Ai\AiRequest;
use Exora\Ai\Contracts\AiProvider;
use Exora\Ai\Message;

/**
 * Structured (JSON) output: asks the model for JSON matching a schema and
 * validates the decoded result. On validation failure the error is fed back
 * to the model for a bounded number of retries.
 */
class StructuredOutput
{
    public function __construct(
        protected AiProvider $provider,
        protected int $maxRetries = 2,
    ) {
    }

    /**
     * @param array<string, mixed> $schema JSON schema (type object)
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function generate(string $prompt, array $schema, ?string $system = null, array $options = []): array
    {
        $messages = [Message::user($prompt)];
        $lastError = 'Unknown error';

        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            $request = new AiRequest(
                messages: $messages,
                system: $system ?? 'You return only valid JSON that matches the requested schema. No prose, no markdown.',
                options: $options,
                responseSchema: $schema,
            );

            $response = $this->provider->generate($request);
            $text = trim($response->content);
            $text = $this->stripCodeFence($text);

            $decoded = json_decode($text, true);

            if (!is_array($decoded)) {
                $lastError = 'Response was not valid JSON: ' . json_last_error_msg();
                $messages[] = Message::assistant($response->content);
                $messages[] = Message::user("Your previous answer was not valid JSON ({$lastError}). Return ONLY the JSON object.");

                continue;
            }

            $errors = SchemaValidator::validate($decoded, $schema);

            if ($errors === []) {
                return $decoded;
            }

            $lastError = implode('; ', $errors);
            $messages[] = Message::assistant($response->content);
            $messages[] = Message::user("Your JSON did not match the schema: {$lastError}. Fix it and return ONLY the JSON object.");
        }

        throw new AiException("Structured output failed validation after {$this->maxRetries} retries: {$lastError}");
    }

    protected function stripCodeFence(string $text): string
    {
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $text, $matches) === 1) {
            return trim($matches[1]);
        }

        return $text;
    }
}
