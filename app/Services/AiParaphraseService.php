<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class AiParaphraseService
{
    /**
     * Rephrase rough or informal reason text into polite, formal academic English for an LOA form.
     *
     * @return array{original: string, suggested: string, changed: bool}
     */
    public function paraphrase(string $text): array
    {
        $apiKey = config('services.gemini.key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException('Gemini API key is not configured.');
        }

        $prompt = <<<PROMPT
You are an academic writing assistant for Eastern Visayas State University (EVSU).
A student is applying for a Leave of Absence (LOA) and provided the following draft reason.
Rephrase it into formal, polite, and grammatically correct English suitable for an official university letter.

STRICT RULES:
1. The response MUST be at most 2 sentences and strictly under 300 characters (to fit on the physical printed 1-page form).
2. Retain the student's exact personal reason and intent intact, even if written in Tagalog, Bisaya, Taglish, or informal slang.
3. Do not invent any fake medical diagnoses, extra personal details, or dates.
4. Output ONLY the rephrased text with NO quotation marks, NO introductions, and NO markdown.

Student draft: "{$text}"
PROMPT;

        $response = Http::timeout(20)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent?key={$apiKey}", [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.2,
                    'maxOutputTokens' => 120,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('AI paraphrase service unavailable: '.$response->status());
        }

        $suggested = trim((string) $response->json('candidates.0.content.parts.0.text'));
        // Clean any surrounding quotation marks if the model added them
        $suggested = trim($suggested, "\"' \t\n\r\0\x0B");

        // Safety safeguard: ensure suggested text never exceeds 320 chars (PDF form layout boundary)
        if (mb_strlen($suggested) > 320) {
            $sub = mb_substr($suggested, 0, 300);
            $lastPeriod = mb_strrpos($sub, '.');
            if ($lastPeriod !== false && $lastPeriod > 100) {
                $suggested = mb_substr($sub, 0, $lastPeriod + 1);
            }
        }

        if ($suggested === '') {
            $suggested = $text;
        }

        return [
            'original' => $text,
            'suggested' => $suggested,
            'changed' => $suggested !== $text,
        ];
    }
}

