<?php

namespace App\Services;

use App\Models\User;

class DonorScreeningService
{
    /**
     * @return array<int, array{id: string, text: string}>
     */
    public function questions(User $donor): array
    {
        return collect(config('donor.screening.questions'))
            ->filter(fn (array $question): bool => ! isset($question['only_gender'])
                || $question['only_gender'] === $donor->donorProfile?->gender)
            ->map(fn (array $question): array => [
                'id' => $question['id'],
                'text' => $question['text'],
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{question_id: string, answer: bool}>  $answers
     */
    public function passes(User $donor, array $answers, bool $timedOut): bool
    {
        if ($timedOut) {
            return false;
        }

        $questions = collect(config('donor.screening.questions'))
            ->filter(fn (array $question): bool => ! isset($question['only_gender'])
                || $question['only_gender'] === $donor->donorProfile?->gender)
            ->keyBy('id');
        $answersById = collect($answers)->keyBy('question_id');

        if ($answersById->keys()->sort()->values()->all() !== $questions->keys()->sort()->values()->all()) {
            return false;
        }

        foreach ($questions as $id => $question) {
            if ($answersById->get($id)['answer'] !== $question['pass_answer']) {
                return false;
            }
        }

        return true;
    }
}
