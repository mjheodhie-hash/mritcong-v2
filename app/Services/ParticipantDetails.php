<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

final class ParticipantDetails
{
    // These limits match the existing nullable database columns.
    public const LIMITS = ['education_level'=>32,'program'=>255,'year_level'=>32];

    public static function normalize(array $data, bool $required = false, string $field = 'education_level', string $prefix = ''): array
    {
        if ($required && ($data['role'] ?? '') === 'other' && trim((string)($data['role_detail'] ?? '')) === '') {
            throw ValidationException::withMessages([$field=>$prefix.'Describe your role.']);
        }
        $labels = ['education_level'=>'education level','program'=>'program or strand','year_level'=>'year level'];
        $result = [];
        foreach (self::LIMITS as $key=>$limit) {
            $raw = $data[$key] ?? '';
            if (!is_string($raw) || !mb_check_encoding($raw,'UTF-8') || preg_match('/[\x00-\x1f\x7f]/u',$raw) || mb_strlen(trim($raw)) > $limit) {
                throw ValidationException::withMessages([($field === 'education_level' ? $key : $field)=>$prefix.'Enter a valid '.$labels[$key].' (up to '.$limit.' characters), or leave it blank.']);
            }
            $value = trim($raw);
            $result[$key] = $value === '' ? null : $value;
        }
        return $result;
    }

    // Exact stored text is used for reporting. Escape reserved filter values,
    // including the escape prefix itself, so user-entered text is never a sentinel.
    public static function filterValue(string $value): string
    {
        return in_array($value,['all','not_recorded'],true) || str_starts_with($value,'value:') ? 'value:'.$value : $value;
    }

    public static function filterText(string $value): string
    {
        return str_starts_with($value,'value:') ? substr($value,6) : $value;
    }

    public static function validFilter(mixed $value, int $max): bool
    {
        return is_string($value) && $value !== '' && mb_check_encoding($value,'UTF-8')
            && !preg_match('/[\x00-\x1f\x7f]/u',$value) && mb_strlen(self::filterText($value)) <= $max
            && self::filterText($value) !== '';
    }

    public static function label(?string $value): string
    {
        if ($value === null) return 'Not recorded';
        if (in_array(strtolower($value),['all','not_recorded','not recorded'],true)) return $value.' (entered text)';
        return $value;
    }

    public static function filterOptions($base, string $column): array
    {
        // The callers supply fixed column names and edition-scoped base queries.
        $options = (clone $base)->whereNotNull($column)->distinct()
            ->orderBy($column)->pluck($column)->map(fn($value)=>['value'=>self::filterValue($value),'label'=>self::label($value)])->all();
        return [['value'=>'not_recorded','label'=>'Not recorded'],...$options];
    }

    public static function applyFilters($query, string $column, array $values): void
    {
        if (!$values) return;
        $query->where(function ($q) use ($column,$values) {
            $text = array_map(self::filterText(...),array_values(array_diff($values,['not_recorded'])));
            if ($text) $q->whereIn($column,$text);
            if (in_array('not_recorded',$values,true)) $q->orWhereNull($column);
        });
    }
}
