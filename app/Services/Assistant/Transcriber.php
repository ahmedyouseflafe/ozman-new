<?php

namespace App\Services\Assistant;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Turns one spoken sentence (recorded by the app) into words, with OpenAI's speech to text. The phone's own recognizer
 * cuts in and out and hears Fulla's voice too, so the app records a clean sentence and asks here instead.
 */
class Transcriber
{
    /** What OpenAI's speech models sometimes "hear" in silence or noise (learned from video subtitles). */
    private const HEARD_IN_SILENCE = [
        'ترجمة نانسي قنقر', 'نانسي قنقر', 'اشتركوا في القناة', 'اشترك في القناة', 'شكرا للمشاهدة', 'شكراً للمشاهدة',
        'موسيقى', 'subtitles by', 'amara.org', 'thanks for watching', 'thank you for watching',
    ];

    public function ready(): bool
    {
        return filled(config('services.openai.key'));
    }

    /** The words in the recording, or '' when nothing was said. */
    public function text(UploadedFile $audio, string $lang = 'ar'): string
    {
        $lang = in_array($lang, ['ar', 'he', 'en'], true) ? $lang : 'ar';
        $response = Http::withToken((string) config('services.openai.key'))
            ->acceptJson()->timeout(30)->retry(1, 300, throw: false)
            ->attach('file', (string) file_get_contents($audio->getRealPath()), $this->fileName($audio))
            ->post('https://api.openai.com/v1/audio/transcriptions', [
                'model' => (string) config('services.openai.transcribe_model', 'gpt-4o-mini-transcribe'),
                'language' => $lang,
                'response_format' => 'json',
                'prompt' => $this->hint($lang),
            ]);
        if (! $response->successful()) {
            throw new RuntimeException('Speech to text failed: HTTP '.$response->status().' '.mb_substr((string) $response->body(), 0, 200));
        }

        return self::clean((string) $response->json('text', ''));
    }

    /** The heard words without the phrases models invent from silence. */
    public static function clean(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $bare = mb_strtolower(trim(preg_replace('/[\p{P}\p{S}]+/u', ' ', $text)));
        $bare = trim(preg_replace('/\s+/u', ' ', $bare));
        if ($bare === '') {
            return '';
        }
        foreach (self::HEARD_IN_SILENCE as $phrase) {
            if (str_contains($bare, $phrase) && mb_strlen($bare) <= mb_strlen($phrase) + 12) {
                return '';
            }
        }

        return $text;
    }

    /** A short hint of what people say to Fulla, so dialect words and food names come out right. */
    private function hint(string $lang): string
    {
        return match ($lang) {
            'he' => 'שיחה עם פולה, עוזרת קניות: הזמנת אוכל, בגדים ומוצרים מחנויות.',
            'en' => 'A chat with Fulla, a shopping assistant: ordering food, clothes and products from shops.',
            default => 'حكي بالعامية الفلسطينية مع فلة، مساعدة التسوق: بدي شاورما بدون بصل، زيدلي جبنة، كم سعر الكنافة، ضيفها عالسلة.',
        };
    }

    private function fileName(UploadedFile $audio): string
    {
        $ext = strtolower($audio->getClientOriginalExtension() ?: $audio->guessExtension() ?: 'wav');

        return 'speech.'.(in_array($ext, ['wav', 'mp3', 'm4a', 'mp4', 'ogg', 'webm', 'flac', 'mpga', 'mpeg'], true) ? $ext : 'wav');
    }
}
