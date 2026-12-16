<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Http, Storage};

/**
 * Makes one short video with Google's Gemini video model from a prompt kept in the project, and saves it under
 * storage/app/public/hero-videos so it can be watched from a link. For trying opening videos of shop templates.
 */
class VideoMake extends Command
{
    protected $signature = 'ozman:video-make {prompt : a text file inside the project, e.g. resources/demo/furniture/hero/room-born.txt}
        {--name=trial : file name to save as (letters, numbers, dashes)} {--aspect=16:9 : 16:9 or 9:16} {--resolution=720p}
        {--model=gemini-omni-1.2-flash} {--force : run outside staging/local}';

    protected $description = 'Make one short video with Gemini from a prompt file (costs credit on the Gemini account)';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to run on production without --force.');

            return self::FAILURE;
        }
        $key = (string) config('services.gemini_tts.key');
        $path = realpath(base_path((string) $this->argument('prompt')));
        if ($key === '' || ! $path || ! str_starts_with($path, base_path()) || ! is_file($path)) {
            $this->error($key === '' ? 'GEMINI_API_KEY is not set.' : 'No such prompt file inside the project.');

            return self::FAILURE;
        }
        $name = preg_replace('/[^a-z0-9-]/', '', strtolower((string) $this->option('name'))) ?: 'trial';
        $aspect = in_array($this->option('aspect'), ['16:9', '9:16'], true) ? $this->option('aspect') : '16:9';
        $base = 'https://generativelanguage.googleapis.com/v1beta';
        $http = fn () => Http::withHeaders(['x-goog-api-key' => $key])->connectTimeout(20)->timeout(540);

        $started = microtime(true);
        $response = $http()->post($base.'/interactions', [
            'model' => (string) $this->option('model'),
            'input' => trim((string) file_get_contents($path)),
            'response_format' => ['type' => 'video', 'aspect_ratio' => $aspect, 'resolution' => (string) $this->option('resolution'), 'delivery' => 'uri'],
        ]);
        $this->line(sprintf('Gemini answered %d after %.0fs', $response->status(), microtime(true) - $started));
        if ($response->failed()) {
            $this->error(mb_substr((string) ($response->json('error.message') ?? $response->body()), 0, 600));

            return self::FAILURE;
        }
        $video = collect((array) $response->json('steps'))->flatMap(fn ($step) => (array) ($step['content'] ?? []))
            ->first(fn ($item) => ($item['type'] ?? null) === 'video');
        if (! $video) {
            $this->error('No video in the answer: '.mb_substr(json_encode($response->json(), JSON_UNESCAPED_UNICODE), 0, 900));

            return self::FAILURE;
        }
        $bytes = isset($video['data']) ? base64_decode((string) $video['data'], true) : null;
        if (! $bytes && preg_match('~files/([A-Za-z0-9_-]+)~', (string) ($video['uri'] ?? ''), $m)) {
            for ($i = 0; $i < 60; $i++) {
                $state = (string) $http()->get($base.'/files/'.$m[1])->json('state');
                if ($state === 'ACTIVE' || $state === 'FAILED') {
                    break;
                }
                sleep(5);
            }
            $download = $http()->get($base.'/files/'.$m[1].':download', ['alt' => 'media']);
            $bytes = $download->successful() ? $download->body() : null;
        }
        if (! $bytes || strlen($bytes) < 10000) {
            $this->error('The video could not be downloaded.');

            return self::FAILURE;
        }
        $file = 'hero-videos/'.$name.'.mp4';
        Storage::disk('public')->put($file, $bytes);
        $this->line(sprintf('Saved %d KB in %.0fs', intdiv(strlen($bytes), 1024), microtime(true) - $started));
        $this->line('Usage: '.mb_substr(json_encode($response->json('usage') ?? $response->json('usage_metadata') ?? []), 0, 400));
        $this->line('Watch: '.asset('storage/'.$file));

        return self::SUCCESS;
    }
}
