<?php

namespace App\Policies;

use App\Enums\ApprovalStageStatus;
use App\Enums\UserRole;
use App\Models\LoaRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class LoaRequestPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        // Administrator gets full bypass for all abilities EXCEPT approve/reject/discontinue —
        // they are not part of the approval workflow and cannot act outside valid LOA statuses.
        if ($user->role->is(UserRole::Administrator)
            && ! in_array($ability, ['approve', 'reject', 'discontinue', 'markReturned', 'markDidNotEnroll', 'reopen', 'sendExceededNotice'], true)) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, LoaRequest $loaRequest): bool
    {
        if (! $user->role->is(UserRole::DepartmentHead)) {
            return true;
        }

        return $user->department_id
            && $loaRequest->department_id
            && (int) $user->department_id === (int) $loaRequest->department_id;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, LoaRequest $loaRequest): bool
    {
        return $this->view($user, $loaRequest);
    }

    public function delete(User $user, LoaRequest $loaRequest): bool
    {
        return $user->role->is(UserRole::Administrator);
    }

    public function restore(User $user, LoaRequest $loaRequest): bool
    {
        return false;
    }

    public function forceDelete(User $user, LoaRequest $loaRequest): bool
    {
        return false;
    }

    public function approve(User $user, LoaRequest $loaRequest): Response
    {
        if ($loaRequest->status === 'approved') {
            return Response::deny('This LOA application has already been fully approved.');
        }

        if ($loaRequest->status !== 'submitted') {
            return Response::deny("This application is currently in '{$loaRequest->status}' status and cannot be approved.");
        }

        $stageKey = $loaRequest->roleStageKey($user);
        if ($stageKey === null) {
            return Response::deny('Your account role does not have approval permissions.');
        }

        if ($user->role->is(UserRole::DepartmentHead)) {
            if (! $user->department_id || (int) $user->department_id !== (int) $loaRequest->department_id) {
                return Response::deny('Department Heads can only approve LOA requests from their own department.');
            }
        }

        $currentStatus = $loaRequest->stageStatus($stageKey);
        if ($currentStatus?->is(ApprovalStageStatus::Approved)) {
            return Response::deny("You have already approved this stage for {$loaRequest->control_number}.");
        }

        $missingStage = $loaRequest->missingPriorStageLabel($stageKey);
        if ($missingStage !== null) {
            $currentRole = LoaRequest::stageLabel($stageKey);
            return Response::deny("{$missingStage} must approve this application first before {$currentRole} can review or approve it.");
        }

        if (! $loaRequest->canBeApprovedBy($user)) {
            return Response::deny('Prior approval stages must be completed before this stage can be approved.');
        }

        return Response::allow();
    }

    public function reject(User $user, LoaRequest $loaRequest): Response
    {
        if ($loaRequest->status === 'rejected') {
            return Response::deny('This LOA application has already been rejected.');
        }

        if ($loaRequest->status === 'approved') {
            return Response::deny('This LOA application has already been approved and cannot be rejected.');
        }

        if ($loaRequest->status !== 'submitted') {
            return Response::deny("This application is currently in '{$loaRequest->status}' status and cannot be rejected.");
        }

        $stageKey = $loaRequest->roleStageKey($user);
        if ($stageKey === null) {
            return Response::deny('Your account role does not have rejection permissions.');
        }

        if ($user->role->is(UserRole::DepartmentHead)) {
            if (! $user->department_id || (int) $user->department_id !== (int) $loaRequest->department_id) {
                return Response::deny('Department Heads can only reject LOA requests from their own department.');
            }
        }

        $currentStatus = $loaRequest->stageStatus($stageKey);
        if ($currentStatus?->is(ApprovalStageStatus::Approved)) {
            return Response::deny('You have already approved this stage and cannot reject it.');
        }

        $missingStage = $loaRequest->missingPriorStageLabel($stageKey);
        if ($missingStage !== null) {
            $currentRole = LoaRequest::stageLabel($stageKey);
            return Response::deny("{$missingStage} must approve this application first before {$currentRole} can review or act on it.");
        }

        if (! $loaRequest->canBeRejectedBy($user)) {
            return Response::deny('Prior approval stages must be completed before you can act on this application.');
        }

        return Response::allow();
    }

    public function reopen(User $user, LoaRequest $loaRequest): bool
    {
        return $loaRequest->canBeReopenedBy($user);
    }

    public function discontinue(User $user, LoaRequest $loaRequest): Response
    {
        if ($loaRequest->status === 'discontinued') {
            return Response::deny('This LOA application has already been marked as discontinued.');
        }

        if ($loaRequest->status === 'rejected') {
            return Response::deny('This LOA application has already been rejected and cannot be discontinued.');
        }

        if ($loaRequest->status === 'draft') {
            return Response::deny('Draft applications cannot be discontinued until they are submitted.');
        }

        if (! in_array($loaRequest->status, ['submitted', 'approved'], true)) {
            return Response::deny("This application is currently in '{$loaRequest->status}' status and cannot be discontinued.");
        }

        if ($loaRequest->returned_at !== null) {
            return Response::deny('This LOA application has already been marked as returned and cannot be discontinued.');
        }

        if ($user->role === UserRole::Guidance) {
            return Response::deny('Guidance counselors do not have permission to discontinue LOA applications.');
        }

        if ($user->role === UserRole::DepartmentHead) {
            if (! $user->department_id || (int) $user->department_id !== (int) $loaRequest->department_id) {
                return Response::deny('Department Heads can only discontinue LOA requests from their own department.');
            }

            return Response::allow();
        }

        if ($user->role === UserRole::SasoOfficer) {
            return Response::allow();
        }

        return Response::deny('Only SASO Officers and the student’s Department Head can mark LOA requests as discontinued.');
    }

    public function markReturned(User $user, LoaRequest $loaRequest): Response|bool
    {
        if ($user->role->is(UserRole::SasoOfficer)
            && $loaRequest->status === 'approved'
            && ! $loaRequest->returned_at
            && $loaRequest->return_date
            && $loaRequest->return_date->toDateString() > now()->toDateString()) {
            return Response::deny(
                "Cannot mark student as returned before the expected return date ({$loaRequest->return_date->format('F j, Y')})."
            );
        }

        return $loaRequest->canBeMarkedReturnedBy($user);
    }

    public function markDidNotEnroll(User $user, LoaRequest $loaRequest): Response|bool
    {
        if (! $user->role->is(UserRole::SasoOfficer)) {
            return Response::deny('Only SASO Officers can record Did Not Enroll.');
        }

        return $loaRequest->canBeMarkedDidNotEnrollBy($user);
    }

    public function sendExceededNotice(User $user, LoaRequest $loaRequest): Response|bool
    {
        if (! $loaRequest->isOverdue()) {
            return Response::deny('An Exceeded Leave notice can only be sent once the expected return date has passed.');
        }

        if (! $loaRequest->canSendExceededNoticeBy($user)) {
            return Response::deny('Only SASO Officers can send an Exceeded Leave notice.');
        }

        return true;
    }
}
