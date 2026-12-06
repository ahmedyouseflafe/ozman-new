<?php

namespace App\Http\Controllers;

use App\Services\Assistant\Transcriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** One sentence the app recorded, back as words. 503 means "use the phone's own recognizer". */
class AssistantTranscribeController extends Controller
{
    public function __invoke(Request $request, Transcriber $transcriber): JsonResponse
    {
        $data = $request->validate([
            // A spoken sentence: 16 kHz mono WAV is about 32 KB a second, so 2 MB is a minute.
            'audio' => ['required', 'file', 'max:2048', 'mimes:wav,mp3,m4a,mp4,ogg,oga,webm,flac,mpga'],
            'lang' => ['nullable', 'string', 'in:ar,he,en'],
        ]);
        if (! $transcriber->ready()) {
            return response()->json(['message' => 'Speech to text is not set up.'], 503);
        }
        try {
            $text = $transcriber->text($data['audio'], $data['lang'] ?? app()->getLocale());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Speech to text is not available right now.'], 503);
        }

        return response()->json(['text' => $text]);
    }
}
