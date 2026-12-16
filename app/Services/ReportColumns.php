<?php

namespace App\Services;

/** Allow-listed export projection, independent of row-selection and SQL filtering. */
final class ReportColumns
{
    public static function indices(array $headers, mixed $requested): array
    {
        if ($requested === null) return array_keys($headers);
        if (!is_array($requested) || !array_is_list($requested) || !$requested || count($requested)>count($headers)) {
            throw new \InvalidArgumentException('Invalid columns.');
        }
        $indices = [];
        foreach ($requested as $column) {
            if (!is_string($column) || ($index=array_search($column,$headers,true))===false || in_array($index,$indices,true)) {
                throw new \InvalidArgumentException('Invalid columns.');
            }
            $indices[]=$index;
        }
        return $indices;
    }

    public static function project(array $values, array $indices): array
    {
        return array_map(static fn (int $index) => $values[$index], $indices);
    }
}
