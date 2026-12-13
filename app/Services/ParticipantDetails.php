<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

final class ParticipantDetails
{
    public const LEVELS = ['junior_high','senior_high','undergraduate','postgraduate','other'];
    public const YEARS = ['Grade 7','Grade 8','Grade 9','Grade 10','Grade 11','Grade 12','1st Year','2nd Year','3rd Year','4th Year','5th Year','Other'];

    public static function normalize(array $data, bool $required = false, string $field = 'education_level', string $prefix = ''): array
    {
        $level = trim((string)($data['education_level'] ?? ''));
        $program = trim((string)($data['program'] ?? ''));
        $year = trim((string)($data['year_level'] ?? ''));
        $detail = trim((string)($data['role_detail'] ?? ''));
        $role = $data['role'] ?? '';
        $fail = static function(string $message) use ($field,$prefix): never {
            throw ValidationException::withMessages([$field=>$prefix.$message]);
        };
        if ($role !== 'student') {
            if ($required && $role === 'other' && $detail === '') $fail('Describe your role.');
            if ($level !== '' || $program !== '' || $year !== '') $fail('Education, program and year level are only for students.');
            return ['education_level'=>null,'program'=>null,'year_level'=>null];
        }
        if (!$required && $level === '' && $program === '' && $year === '') return ['education_level'=>null,'program'=>null,'year_level'=>null];
        if (!in_array($level,self::LEVELS,true)) $fail('Choose a valid education level.');
        $allowed = match($level) {
            'junior_high'=>array_slice(self::YEARS,0,4),
            'senior_high'=>array_slice(self::YEARS,4,2),
            'undergraduate','postgraduate'=>array_slice(self::YEARS,6),
            default=>['Other'],
        };
        if (!in_array($year,$allowed,true)) $fail('Choose a year level that matches the education level.');
        if (mb_strlen($program)>255 || preg_match('/[\x00-\x1f\x7f]/u',$program)) $fail('Enter a valid program or strand.');
        if (in_array($level,['senior_high','undergraduate','postgraduate','other'],true) && $program === '') $fail('Enter the program or strand.');
        return ['education_level'=>$level,'program'=>$program?:null,'year_level'=>$year];
    }
}
