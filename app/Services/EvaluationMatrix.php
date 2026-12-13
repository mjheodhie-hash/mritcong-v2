<?php

namespace App\Services;

/** Ratings for a versioned ordered list of statements. No schema or historical answer changes. */
final class EvaluationMatrix
{
    public static function validRows(array $rows): bool
    {
        if (!array_is_list($rows) || count($rows) < 2 || count($rows) > 10) return false;
        foreach ($rows as $row) {
            if (!is_string($row) || trim($row) === '' || !preg_match('/\A.{1,250}\z/usD', $row)) return false;
        }
        return count(array_unique(array_map('trim', $rows))) === count($rows);
    }

    /** Null means invalid; an empty list means a wholly skipped optional grid. */
    public static function normalize(mixed $answer, int $rows, int $maximum, bool $required): ?array
    {
        if ($rows < 2 || $rows > 10 || $maximum < 2 || $maximum > 10) return null;
        if ($answer === null || $answer === []) return $required ? null : [];
        if (!is_array($answer) || !array_is_list($answer) || count($answer) !== $rows) return null;
        if (!$required && count(array_filter($answer, static fn($value) => $value !== null && $value !== '')) === 0) return [];
        $ratings = [];
        foreach ($answer as $rating) {
            if (!is_string($rating) || !preg_match('/\A(?:[1-9]|10)\z/D', $rating) || (int) $rating > $maximum) return null;
            $ratings[] = (int) $rating;
        }
        return $ratings;
    }
}
