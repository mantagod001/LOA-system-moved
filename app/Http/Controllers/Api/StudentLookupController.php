<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StudentWhitelistService;
use App\Support\StudentId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentLookupController extends Controller
{
    public function show(string $student_id, StudentWhitelistService $service): JsonResponse
    {
        $normalized = StudentId::normalize($student_id);

        if ($normalized === null) {
            return response()->json([
                'found' => false,
                'message' => 'Student number must follow the format YYYY-NNNNN, e.g. 2021-12345.',
            ], 422);
        }

        $payload = $service->lookupPayload($normalized);

        if (! $payload['found']) {
            return response()->json($payload, 404);
        }

        return response()->json($payload);
    }

    public function extensionLookup(Request $request, string $student_id): JsonResponse
    {
        $normalized = StudentId::normalize($student_id);

        if ($normalized === null) {
            return response()->json([
                'found' => false,
                'message' => 'Student number must follow the format YYYY-NNNNN, e.g. 2021-12345.',
            ], 422);
        }

        $parent = \App\Models\LoaRequest::latestApprovedForStudent($normalized);

        if (! $parent) {
            return response()->json([
                'found' => false,
                'message' => 'No approved leave found for this Student ID.',
            ], 404);
        }

        $email = strtolower($parent->email);
        $hasInFlight = \App\Models\LoaRequest::hasInFlightExtension($normalized, $email)
            || \App\Models\LoaRequest::hasInFlightUpdate($normalized, $email);
        $alreadyReturned = $parent->returned_at !== null;
        $didNotEnroll = $parent->did_not_enroll_at !== null;

        $mode = $request->query('mode');
        $modeBlock = null;
        if ($mode === 'update') {
            if ($parent->isOverdue()) {
                $modeBlock = 'The expected return date for this leave has already passed. Please contact SASO directly to record your return.';
            } elseif ($parent->durationInMonths() <= 1.0) {
                $modeBlock = 'Your approved leave is already at the minimum allowable duration of one (1) month and cannot be shortened further.';
            }
        } elseif ($mode === 'extend') {
            $remaining = \App\Models\LoaRequest::remainingAllowableMonths($normalized);
            if ($remaining <= 0) {
                $modeBlock = 'You have reached the maximum allowable Leave of Absence duration of one (1) academic year (12 months).';
            } elseif ($remaining < 1.0) {
                $modeBlock = 'You have reached the allowable Leave of Absence limit. Less than one (1) month remains, which does not meet the minimum leave duration.';
            }
        }

        $blocked = $alreadyReturned || $didNotEnroll || $hasInFlight || $modeBlock !== null;

        $message = match (true) {
            $alreadyReturned => "Leave {$parent->control_number} has already been marked as returned.",
            $didNotEnroll    => "Leave {$parent->control_number} has been recorded as did not enroll. Please contact SASO directly.",
            $hasInFlight     => 'You already have an active extension or update request in progress for this leave.',
            $modeBlock !== null => $modeBlock,
            default          => "Approved leave found ({$parent->control_number}). Verified email automatically locked.",
        };

        return response()->json([
            'found' => true,
            'has_in_flight' => $blocked,
            'blocked' => $blocked,
            'returned' => $alreadyReturned,
            'student_id' => $normalized,
            'full_name' => $parent->full_name,
            'email' => $email,
            'control_number' => $parent->control_number,
            'message' => $message,
        ]);
    }
}
