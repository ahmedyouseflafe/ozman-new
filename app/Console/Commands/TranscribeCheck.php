<?php

namespace App\Console\Commands;

use App\Services\Assistant\{Speech, Transcriber};
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http, Storage};

/**
 * Checks speech to text on this server: Fulla says a line in her natural voice and the transcriber writes it back.
 * Without a natural voice it only checks that the key can reach the model.
 */
class TranscribeCheck extends Command
{
    protected $signature = 'ozman:transcribe-check {text=بدي شاورما بدون بصل وزيدلي جبنة}';

    protected $description = 'Check speech to text (OpenAI) on this server';

    public function handle(Transcriber $transcriber, Speech $speech): int
    {
        if (! $transcriber->ready()) {
            $this->error('No OPENAI_API_KEY on this server.');

            return self::FAILURE;
        }
        $model = (string) config('services.openai.transcribe_model');
        $reach = Http::withToken((string) config('services.openai.key'))->acceptJson()->timeout(20)
            ->get('https://api.openai.com/v1/models/'.$model);
        if (! $reach->successful()) {
            $this->error('The key cannot use '.$model.': HTTP '.$reach->status().' '.mb_substr((string) $reach->json('error.message', ''), 0, 200));

            return self::FAILURE;
        }
        $this->line('Key OK, model '.$model.' is available.');
        if (! $speech->ready()) {
            $this->line('No natural voice here to make a test recording; skipped the listening test.');

            return self::SUCCESS;
        }
        try {
            $path = $speech->audio((string) $this->argument('text'), 'ar');
            $file = new UploadedFile(Storage::disk('local')->path($path), basename($path), null, null, true);
            $started = microtime(true);
            $heard = $transcriber->text($file, 'ar');
            $this->line(sprintf('Said:  %s', $this->argument('text')));
            $this->line(sprintf('Heard: %s (%.1fs)', $heard, microtime(true) - $started));

            return $heard === '' ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Failed: '.mb_substr($e->getMessage(), 0, 300));

            return self::FAILURE;
        }
    }
}
