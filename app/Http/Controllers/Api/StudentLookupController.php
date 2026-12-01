<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StudentWhitelistService;
use App\Support\StudentId;
use Illuminate\Http\JsonResponse;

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

    public function extensionLookup(string $student_id): JsonResponse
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

        $message = match (true) {
            $alreadyReturned => "Leave {$parent->control_number} has already been marked as returned.",
            $hasInFlight     => 'You already have an active extension or update request in progress for this leave.',
            default          => "Approved leave found ({$parent->control_number}). Verified email automatically locked.",
        };

        return response()->json([
            'found' => true,
            'has_in_flight' => $hasInFlight || $alreadyReturned,
            'returned' => $alreadyReturned,
            'student_id' => $normalized,
            'full_name' => $parent->full_name,
            'email' => $email,
            'control_number' => $parent->control_number,
            'message' => $message,
        ]);
    }
}
