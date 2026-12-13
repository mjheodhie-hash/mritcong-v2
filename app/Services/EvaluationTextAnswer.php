<?php

namespace App\Services;

/** Additional short-answer formats stored in the existing versioned question configuration. */
final class EvaluationTextAnswer
{
    public static function validDate(string $value): bool
    {
        return preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/D', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public static function validNumber(string $value): bool
    {
        return preg_match('/\A[+-]?\d{1,12}(?:\.\d{1,6})?\z/D', $value) === 1;
    }

    /** Compare the supported decimal representation exactly, using integer millionths on 64-bit PHP. */
    public static function compareNumbers(string $left, string $right): int
    {
        $units = static function (string $value): int {
            $negative = str_starts_with($value, '-');
            [$whole, $fraction] = array_pad(explode('.', ltrim($value, '+-'), 2), 2, '');
            $result = (int) $whole * 1000000 + (int) str_pad($fraction, 6, '0');
            return $negative ? -$result : $result;
        };
        return $units($left) <=> $units($right);
    }

    /** Config bounds are validated before publication. Answers retain exact text for historical exports. */
    public static function valid(string $answer, array $config): bool
    {
        $format = $config['answer_format'] ?? 'text';
        if ($format === 'text') return true;
        if ($format === 'email') return filter_var($answer, FILTER_VALIDATE_EMAIL) !== false;
        if ($format === 'date') {
            if (!self::validDate($answer)) return false;
            return (!isset($config['min_value']) || strcmp($answer, $config['min_value']) >= 0)
                && (!isset($config['max_value']) || strcmp($answer, $config['max_value']) <= 0);
        }
        if ($format === 'number') {
            if (!self::validNumber($answer)) return false;
            return (!isset($config['min_value']) || self::compareNumbers($answer, $config['min_value']) >= 0)
                && (!isset($config['max_value']) || self::compareNumbers($answer, $config['max_value']) <= 0);
        }
        return false;
    }
}
