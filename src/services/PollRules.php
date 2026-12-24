<?php

namespace urgesta\polls\services;

/**
 * The voting rules, kept free of the database so they can be tested alone.
 */
class PollRules
{
    public const MIN_ANSWERS = 2;
    public const MAX_ANSWERS = 10;

    public const SINGLE = 'single';
    public const MULTIPLE = 'multiple';

    public const RESULTS_ALWAYS = 'always';
    public const RESULTS_AFTER_VOTING = 'afterVoting';
    public const RESULTS_AFTER_CLOSING = 'afterClosing';
    public const RESULTS_NEVER = 'never';

    public const RESULT_SETTINGS = [
        self::RESULTS_ALWAYS,
        self::RESULTS_AFTER_VOTING,
        self::RESULTS_AFTER_CLOSING,
        self::RESULTS_NEVER,
    ];

    /** A poll is open from its open date (if any) up to, but not including, its close date (if any). */
    public static function isOpen(?\DateTimeInterface $openAt, ?\DateTimeInterface $closeAt, \DateTimeInterface $now): bool
    {
        if ($openAt !== null && $now < $openAt) {
            return false;
        }
        if ($closeAt !== null && $now >= $closeAt) {
            return false;
        }

        return true;
    }

    public static function isClosed(?\DateTimeInterface $closeAt, \DateTimeInterface $now): bool
    {
        return $closeAt !== null && $now >= $closeAt;
    }

    /** Whether the totals may be shown to this visitor right now. */
    public static function canSeeResults(string $setting, bool $hasVoted, bool $closed): bool
    {
        return match ($setting) {
            self::RESULTS_ALWAYS => true,
            self::RESULTS_AFTER_VOTING => $hasVoted || $closed,
            self::RESULTS_AFTER_CLOSING => $closed,
            default => false,
        };
    }

    /**
     * Splits the answers a poll editor typed (one per line) into clean labels.
     * Blank lines go, spaces are trimmed, a repeat of an earlier label (ignoring case) goes.
     *
     * @return string[]
     */
    public static function parseAnswerLines(string $text): array
    {
        $out = [];
        $seen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $label = trim(preg_replace('/\s+/u', ' ', $line) ?? '');
            if ($label === '') {
                continue;
            }
            $key = mb_strtolower($label);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = mb_substr($label, 0, 255);
        }

        return $out;
    }

    /** @return string|null an error message, or null when the answer list is fine */
    public static function answerCountError(int $count): ?string
    {
        if ($count < self::MIN_ANSWERS || $count > self::MAX_ANSWERS) {
            return sprintf('A poll needs between %d and %d answers.', self::MIN_ANSWERS, self::MAX_ANSWERS);
        }

        return null;
    }

    /**
     * Checks a ballot against the poll.
     *
     * @param int[] $chosen answer ids the visitor sent
     * @param int[] $validIds the poll's real answer ids
     * @return array{0:int[],1:string|null} the cleaned answer ids and an error message (null when fine)
     */
    public static function checkBallot(string $mode, array $chosen, array $validIds): array
    {
        $chosen = array_values(array_unique(array_map('intval', $chosen)));

        if ($chosen === []) {
            return [[], 'Pick an answer.'];
        }
        foreach ($chosen as $id) {
            if (!in_array($id, $validIds, true)) {
                return [[], 'That answer is not part of this poll.'];
            }
        }
        if ($mode !== self::MULTIPLE && count($chosen) > 1) {
            return [[], 'Pick one answer only.'];
        }

        return [$chosen, null];
    }

    /** Percentages that match the votes, rounded to one decimal place. Never divides by zero. */
    public static function percent(int $votes, int $total): float
    {
        return $total > 0 ? round($votes * 100 / $total, 1) : 0.0;
    }
}
