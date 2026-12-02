<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Services\AiParaphraseService;
use App\Services\GrammarCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class GrammarCheckController extends Controller
{
    public function form(Request $request, string $token, GrammarCheckService $grammar, AiParaphraseService $paraphrase): JsonResponse
    {
        $access = $this->resolveFormToken($token);
        if (! $access) {
            return response()->json(['message' => 'That form link is invalid or has expired.'], 403);
        }

        $purpose = $access->isUpdate() ? 'update' : ($access->isExtension() ? 'extension' : 'leave');

        return $this->check($request, $grammar, $paraphrase, $purpose);
    }

    public function resubmit(Request $request, string $token, GrammarCheckService $grammar, AiParaphraseService $paraphrase): JsonResponse
    {
        $loa = LoaRequest::findByResubmitToken($token);
        if (! $loa) {
            return response()->json(['message' => 'That resubmit link is invalid or has expired.'], 403);
        }

        $purpose = $loa->isUpdate() ? 'update' : ($loa->isExtension() ? 'extension' : 'leave');

        return $this->check($request, $grammar, $paraphrase, $purpose);
    }

    private function check(Request $request, GrammarCheckService $grammar, AiParaphraseService $paraphrase, string $resolvedPurpose = 'leave'): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:5000'],
            'mode' => ['nullable', 'string', 'in:grammar,paraphrase'],
            'purpose' => ['nullable', 'string', 'in:leave,extension,update'],
        ]);

        $mode = $validated['mode'] ?? 'grammar';
        $purpose = $resolvedPurpose !== 'leave' ? $resolvedPurpose : ($validated['purpose'] ?? 'leave');

        try {
            if ($mode === 'paraphrase') {
                $result = $paraphrase->paraphrase($validated['text'], $purpose);
            } else {
                $result = $grammar->polish($validated['text']);
            }
        } catch (Throwable $e) {
            report($e);

            $msg = $mode === 'paraphrase'
                ? 'AI paraphrase is not available right now. You can still submit your own wording.'
                : 'Grammar check is not available right now. You can still submit your own wording.';

            return response()->json([
                'message' => $msg,
            ], 503);
        }

        return response()->json($result);
    }

    private function resolveFormToken(string $plain): ?LoaAccessToken
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $plain)) {
            return null;
        }

        $access = LoaAccessToken::query()
            ->where('token_hash', LoaAccessToken::hashPlainToken($plain))
            ->first();

        if (! $access || $access->isExpired() || ! $access->otp_verified) {
            return null;
        }

        $loa = $access->loaRequest;

        return (! $loa || ! $loa->isSubmitted()) ? $access : null;
    }
}
