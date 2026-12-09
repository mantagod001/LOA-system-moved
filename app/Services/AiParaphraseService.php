<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class AiParaphraseService
{
    /**
     * Rephrase rough or informal reason text into polite, formal academic English for an LOA form,
     * tailored to the request purpose ('leave', 'extension', or 'update').
     *
     * @return array{original: string, suggested: string, changed: bool}
     */
    public function paraphrase(string $text, string $purpose = 'leave'): array
    {
        $apiKey = config('services.gemini.key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException('Gemini API key is not configured.');
        }

        $taskContext = match ($purpose) {
            'update' => "A student currently on an approved Leave of Absence is submitting an Early Return Update (requesting to resume studies earlier than originally planned) and provided the following draft reason.\nRephrase it into formal, polite, and grammatically correct English suitable for requesting an earlier return to classes.",
            'extension' => "A student currently on an approved Leave of Absence is requesting a Leave Extension (extending their leave period) and provided the following draft reason.\nRephrase it into formal, polite, and grammatically correct English suitable for an official leave extension request.",
            default => "A student is applying for a Leave of Absence (LOA) and provided the following draft reason.\nRephrase it into formal, polite, and grammatically correct English suitable for an official university letter.",
        };

        $prompt = <<<PROMPT
You are an academic writing assistant for Eastern Visayas State University (EVSU).
{$taskContext}

STRICT RULES:
1. The response MUST be at most 2 sentences and strictly under 300 characters (to fit on the physical printed 1-page form).
2. Retain the student's exact personal reason and intent intact, even if written in Tagalog, Bisaya, Taglish, or informal slang.
3. Do not invent any fake medical diagnoses, extra personal details, or dates.
4. Output ONLY the rephrased text with NO quotation marks, NO introductions, and NO markdown.

Student draft: "{$text}"
PROMPT;

        $options = defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')
            ? ['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]]
            : [];

        $response = Http::connectTimeout(8)
            ->timeout(20)
            ->withOptions($options)
            ->retry(2, 250, fn (\Exception $e) => $e instanceof \Illuminate\Http\Client\ConnectionException, throw: false)
            ->withHeaders([
                'Content-Type'   => 'application/json',
                'x-goog-api-key' => $apiKey,
            ])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent', [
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

