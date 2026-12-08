<?php

declare(strict_types=1);

namespace Survos\Slugline\Voice;

/**
 * VoiceStudio's POST /generate (multipart form, answers WAV). A draft preset such as
 * `{engine: mlx-audio, voice: af_heart}` becomes `engine=mlx-audio preset_voice=af_heart`; other scalar
 * options (speed, seed, language) pass through.
 *
 * The HTTP call is a replaceable transport, so the library needs no HTTP client and tests make no calls.
 */
final class VoiceStudio implements Synthesizer
{
    /** @var \Closure(string, array<string, string>): string */
    private \Closure $transport;

    /** @param (callable(string $url, array<string, string> $fields): string)|null $transport returns the response body */
    public function __construct(
        private readonly string $url = 'http://127.0.0.1:3900',
        ?callable $transport = null,
        private readonly float $timeout = 300,
    ) {
        $this->transport = null === $transport ? $this->post(...) : $transport(...);
    }

    public function synthesize(string $text, array $preset): string
    {
        $fields = ['text' => $text];
        foreach ($preset as $key => $value) {
            if (\is_scalar($value)) {
                $fields['voice' === $key ? 'preset_voice' : (string) $key] = \is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            }
        }

        return ($this->transport)(rtrim($this->url, '/').'/generate', $fields);
    }

    /** @param array<string, string> $fields */
    private function post(string $url, array $fields): string
    {
        $boundary = 'slugline'.bin2hex(random_bytes(8));
        $body = '';
        foreach ($fields as $name => $value) {
            $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
        }
        $body .= "--{$boundary}--\r\n";
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: multipart/form-data; boundary={$boundary}\r\n",
            'content' => $body,
            'timeout' => $this->timeout,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        $status = (int) (explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
        if (false === $response || 200 !== $status) {
            throw new \RuntimeException(sprintf('VoiceStudio at %s answered %d: %s', $url, $status, substr((string) $response, 0, 300)));
        }

        return $response;
    }
}
