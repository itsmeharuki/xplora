<?php

namespace App\Data;

use App\Models\EvaluationAttempt;

/**
 * Result of a graded evaluation submission.
 *
 * The attempt holds the authoritative score. Feedback is only produced
 * after grading, so correct answers never reach the browser early.
 */
final class EvaluationResult
{
    /**
     * @param  array<int, array{
     *     question_id: int,
     *     is_correct: bool,
     *     points_earned: int,
     *     points_possible: int,
     *     correct_answer: string,
     *     explanation: string|null
     * }>  $feedback
     */
    public function __construct(
        public readonly EvaluationAttempt $attempt,
        public readonly array $feedback,
    ) {}
}
