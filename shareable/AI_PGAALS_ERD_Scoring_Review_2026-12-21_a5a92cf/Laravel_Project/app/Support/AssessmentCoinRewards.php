<?php

namespace App\Support;

use App\Models\AssessmentSubmission;
use App\Models\PracticeCoinTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AssessmentCoinRewards
{
    public static function percentage(AssessmentSubmission $submission): ?int
    {
        return AssessmentScores::isConfirmed($submission) ? AssessmentScores::percentage($submission) : null;
    }

    public static function award(AssessmentSubmission $submission): ?PracticeCoinTransaction
    {
        return DB::transaction(function () use ($submission): ?PracticeCoinTransaction {
            // Serialize rewards across ALL attempts, including concurrent tabs and grading.
            User::whereKey($submission->user_id)->lockForUpdate()->firstOrFail();
            $existing = $submission->coinReward()->first();
            $percentage = self::percentage($submission);
            if ($percentage === null || ! $submission->submitted_at) {
                return $existing;
            }
            $entitlement = $percentage <= 75 ? 10 : ($percentage <= 90 ? 20 : 35);
            $paid = PracticeCoinTransaction::where('user_id', $submission->user_id)
                ->whereIn('assessment_submission_id', AssessmentSubmission::where('user_id', $submission->user_id)
                    ->where('assessment_id', $submission->assessment_id)->select('id'))
                ->sum('amount');

            $amount = max(0, $entitlement - (int) $paid);
            // A corrected teacher grade may increase the same submission's reward,
            // while the cumulative assessment ceiling still applies.
            if ($existing) {
                if ($amount > 0) {
                    $existing->increment('amount', $amount);
                }

                return $existing->fresh();
            }

            // A zero-value record also makes a non-improving retry idempotent.
            // Historical rewards remain in the wallet; they are never clawed back.
            return $submission->coinReward()->create([
                'user_id' => $submission->user_id,
                'amount' => $amount,
                'description' => Str::limit('Assessment reward adjustment ('.$percentage.'%): '.$submission->assessment?->title, 255, ''),
            ]);
        });
    }
}
