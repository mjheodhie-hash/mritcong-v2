<?php

namespace App\Http\Controllers;

use App\Services\IndividualAttendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class CongressReportController extends Controller
{
    private function query(Request $request): array
    {
        $user = $request->user();
        $admin = $user->can('mritcong.admin');
        $current = app(IndividualAttendance::class)->current();
        abort_unless($admin || ($current && $user->can('mritcong.registration.reports', $current->id)), 403);
        $editions = DB::table('congress_editions')->where(function ($q) use ($admin, $current) {
            $q->where('id', $current?->id ?? 0);
            if ($admin) $q->orWhere('status', 'archived');
        })->orderByDesc('edition_number')->get(['id', 'title', 'status']);
        $requested = $request->query('edition', (string) ($current?->id ?? $editions->first()?->id ?? ''));
        abort_unless(is_string($requested) && ($requested === '' || ctype_digit($requested)), 422);
        $edition = $editions->first(fn ($e) => (string) $e->id === $requested);
        abort_if($requested !== '' && !$edition, 403);
        if ($edition) abort_unless($user->can('mritcong.registration.reports', $edition->id), 403);
        $options = [
            'view' => ['attendees', 'schools'],
            'status' => ['all', 'pending', 'approved', 'on_hold', 'rejected', 'cancelled'],
            'kind' => ['all', 'individual', 'bulk'],
            'attendance' => ['all', 'present', 'not_checked_in'],
            'sort' => ['default', 'name', 'institution'],
            'direction' => ['asc', 'desc'],
        ];
        $filters = ['edition' => $requested];
        foreach ($options as $key => $allowed) {
            $value = $request->query($key, $allowed[0]);
            abort_unless(is_string($value) && in_array($value, $allowed, true), 422);
            $filters[$key] = $value;
        }
        $search = $request->query('search', '');
        $institution = $request->query('institution', 'all');
        abort_unless(is_string($search) && mb_strlen($search) <= 100 && is_string($institution) && ($institution === 'all' || filter_var($institution, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false), 422);
        $filters += ['search' => $search, 'institution' => $institution];
        $registrations = DB::table('registrations')->where('congress_edition_id', $edition?->id ?? 0);
        $institutions = (clone $registrations)->distinct()->orderBy('institution_name_snapshot')->get(['institution_id', 'institution_name_snapshot']);
        $base = DB::table('participants as p')->join('registrations as r', 'r.id', '=', 'p.registration_id')
            ->where('r.congress_edition_id', $edition?->id ?? 0)
            ->select(['p.id', 'p.full_name', 'p.role', 'p.status as slot_status', 'p.fee_class', 'r.reference_code', 'r.institution_id', 'r.institution_name_snapshot', 'r.status', 'r.kind', 'p.slot_fee_centavos as amount_due_centavos'])
            ->selectSub(DB::table('attendance_records as a')->whereColumn('a.participant_id', 'p.id')->whereColumn('a.occupant_version', 'p.occupant_version')->whereNull('a.voided_at')->select('checked_in_at')->limit(1), 'checked_in_at')
            ->selectSub(DB::table('evaluation_submissions as s')->whereColumn('s.participant_id', 'p.id')->whereColumn('s.occupant_version', 'p.occupant_version')->whereNull('s.voided_at')->select('submitted_at')->limit(1), 'evaluated_at');
        if ($search !== '') $base->where(fn ($q) => $q->where('p.full_name', 'ilike', '%'.$search.'%')->orWhere('r.reference_code', 'ilike', '%'.$search.'%')->orWhere('r.institution_name_snapshot', 'ilike', '%'.$search.'%'));
        if ($filters['status'] !== 'all') $base->where('r.status', $filters['status']);
        if ($filters['kind'] !== 'all') $base->where('r.kind', $filters['kind']);
        if ($institution !== 'all') $base->where('r.institution_id', $institution);
        $rows = DB::query()->fromSub($base, 'attendee');
        if ($filters['attendance'] !== 'all' || $filters['view'] === 'schools') {
            $rows->where('status', 'approved')->where('slot_status', 'active');
        }
        if ($filters['attendance'] === 'present') $rows->whereNotNull('checked_in_at');
        if ($filters['attendance'] === 'not_checked_in') $rows->whereNull('checked_in_at');
        if ($filters['view'] === 'schools') {
            $rows = $rows->select(['institution_id', 'institution_name_snapshot'])
                ->selectRaw("count(*) as approved, count(*) filter (where checked_in_at is not null) as present, count(*) filter (where checked_in_at is null) as not_checked_in, count(*) filter (where kind = 'individual') as individual, count(*) filter (where kind = 'bulk') as bulk, count(*) filter (where role = 'faculty') as identified_faculty, count(*) filter (where role = 'unknown') as unknown_role")
                ->groupBy('institution_id', 'institution_name_snapshot')->orderBy('institution_name_snapshot', $filters['direction'])->orderBy('institution_id');
        } else {
            $sort = match ($filters['sort']) {'name' => 'full_name', 'institution' => 'institution_name_snapshot', default => 'id'};
            $rows->orderBy($sort, $filters['direction']);
            if ($sort !== 'id') $rows->orderBy('id');
        }
        return [$edition, $rows, $filters, $editions, $institutions];
    }

    public function index(Request $request)
    {
        [$edition, $rows, $filters, $editions, $institutions] = $this->query($request);
        return Inertia::render('admin/congress-report', [
            'edition' => $edition?->title, 'rows' => $rows->paginate(25)->withQueryString(),
            'filters' => $filters, 'editions' => $editions, 'institutions' => $institutions,
        ]);
    }

    private static function safeCsv($value): string
    {
        $value = (string) $value;
        return preg_match('/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }

    private static function manila($value): string
    {
        return $value ? \Carbon\CarbonImmutable::parse($value)->setTimezone('Asia/Manila')->format('Y-m-d H:i:s') : '';
    }

    private static function headers(bool $schools): array
    {
        return $schools
            ? ['Congress', 'Institution', 'Approved active attendees', 'Present', 'Not checked in', 'Turnout (%)', 'Individual', 'Bulk', 'Identified faculty', 'Unknown role']
            : ['Congress', 'Reference', 'Participant', 'Institution', 'Registration type', 'Registration status', 'Slot status', 'Role', 'Fee class', 'Slot fee (PHP)', 'Attendance (Manila)', 'Evaluation (Manila)'];
    }

    private static function values(?object $edition, object $row, bool $schools): array
    {
        return $schools
            ? [$edition?->title, $row->institution_name_snapshot, (int) $row->approved, (int) $row->present, (int) $row->not_checked_in, round(100 * $row->present / max(1, $row->approved), 2), (int) $row->individual, (int) $row->bulk, (int) $row->identified_faculty, (int) $row->unknown_role]
            : [$edition?->title, $row->reference_code, $row->full_name, $row->institution_name_snapshot, $row->kind, $row->status, $row->slot_status, $row->role, $row->fee_class, $row->amount_due_centavos / 100, self::manila($row->checked_in_at), self::manila($row->evaluated_at)];
    }

    private function exportData(Request $request, int $limit): array
    {
        [$edition, $rows, $filters] = $this->query($request);
        $schools = $filters['view'] === 'schools';
        $records = $rows->limit($limit + 1)->get();
        abort_if($records->count() > $limit, 422, 'Too many matching records for this format. Narrow the filters or use CSV.');
        $headers = self::headers($schools);
        $values = $records->map(fn ($row) => self::values($edition, $row, $schools))->all();
        $context = ['Congress' => $edition?->title ?? 'No available congress', 'Report' => $schools ? 'Institution summary' : 'Attendee masterlist', 'Generated (Manila)' => self::manila(now()), 'Generated by' => $request->user()->name, 'Matching records' => count($values)];
        foreach ($filters as $key => $value) $context['Filter: '.$key] = $value === '' ? '(none)' : $value;
        return [$headers, $values, $context, $schools];
    }

    public function xlsx(Request $request)
    {
        [$headers, $values, $context, $schools] = $this->exportData($request, 10000);
        $metadata = [['Property', 'Value']];
        foreach ($context as $key => $value) $metadata[] = [$key, $value];
        $bytes = \App\Services\ReportWorkbook::render([$headers, ...$values], $metadata);
        $name = $schools ? 'mritcong-school-summary.xlsx' : 'mritcong-attendee-report.xlsx';
        return response($bytes, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    public function printable(Request $request)
    {
        [$headers, $values, $context, $schools] = $this->exportData($request, 2000);
        return response()->view('personnel.report-print', compact('headers', 'values', 'context', 'schools'), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function csv(Request $request)
    {
        [$edition, $rows, $filters] = $this->query($request);
        $schools = $filters['view'] === 'schools';
        return response()->streamDownload(function () use ($edition, $rows, $schools) {
            $file = fopen('php://output', 'wb');
            $write = static fn ($values) => fputcsv($file, array_map(self::safeCsv(...), $values), ',', '"', '');
            $write(self::headers($schools));
            foreach ($rows->cursor() as $row) {
                $values = self::values($edition, $row, $schools);
                $index = $schools ? 5 : 9;
                $values[$index] = number_format($values[$index], 2, '.', '');
                $write($values);
            }
            fclose($file);
        }, $schools ? 'mritcong-school-summary.csv' : 'mritcong-attendee-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
