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
            if ($admin) $q->orWhere(fn ($past) => $past->where('status', 'archived')->where('slug', 'not like', 'qa-%')->where('title', '<>', 'Authorized System Functionality Testing'));
        })->orderByDesc('edition_number')->get(['id', 'title', 'status']);
        $requested = $request->query('edition', (string) ($current?->id ?? $editions->first()?->id ?? ''));
        abort_unless(is_string($requested) && ($requested === '' || ctype_digit($requested)), 422);
        $edition = $editions->first(fn ($e) => (string) $e->id === $requested);
        abort_if($requested !== '' && !$edition, 403);
        if ($edition) abort_unless($user->can('mritcong.registration.reports', $edition->id), 403);
        $options = [
            'view' => ['attendees', 'schools', 'registrants'],
            'role' => ['all','student','faculty','professional','other','unknown'],
            'education' => ['all','not_recorded',...\App\Services\ParticipantDetails::LEVELS],
            'year' => ['all','not_recorded',...\App\Services\ParticipantDetails::YEARS],
            'per_page' => ['25','10','50'],
            'status' => ['all', 'pending', 'approved', 'on_hold', 'rejected', 'cancelled'],
            'kind' => ['all', 'individual', 'bulk'],
            'attendance' => ['all', 'present', 'not_checked_in'],
            'evaluation' => ['all','completed','not_completed'],
            'certificate' => ['all','issued','not_issued'],
            'fee_class' => ['all','paid','free'],
            'sort' => ['default', 'name', 'institution','role','year','program','status','fee','attendance','evaluation','certificate'],
            'direction' => ['asc', 'desc'],
        ];
        $filters = ['edition' => $requested];
        foreach ($options as $key => $allowed) {
            $default = $key==='view' && in_array($request->query('status'),['pending','on_hold','rejected','cancelled'],true) ? 'registrants' : $allowed[0];
            $value = $request->query($key, $default);
            abort_unless(is_string($value) && in_array($value, $allowed, true), 422);
            $filters[$key] = $value;
        }
        $search = $request->query('search', '');
        $institution = $request->query('institution', 'all');
        abort_unless(is_string($search) && mb_strlen($search) <= 100 && is_string($institution) && ($institution === 'all' || filter_var($institution, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false), 422);
        $program = $request->query('program','');
        abort_unless(is_string($program) && mb_strlen($program)<=100,422);
        $fee = $request->query('fee','');
        abort_unless(is_string($fee) && ($fee === '' || preg_match('/\A[0-9]{1,7}(?:\.[0-9]{1,2})?\z/D',$fee) === 1),422,'Enter a valid fee amount.');
        $filters += ['search' => $search, 'institution' => $institution,'program'=>$program,'fee'=>$fee];
        $registrations = DB::table('registrations')->where('congress_edition_id', $edition?->id ?? 0);
        $institutions = (clone $registrations)->distinct()->orderBy('institution_name_snapshot')->get(['institution_id', 'institution_name_snapshot']);
        $base = DB::table('participants as p')->join('registrations as r', 'r.id', '=', 'p.registration_id')
            ->leftJoin('attendee_identities as ai',function($j){$j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');})
            ->where('r.congress_edition_id', $edition?->id ?? 0)
            ->select(['p.id', 'p.occupant_version', 'ai.attendee_code', 'p.full_name', 'p.role','p.education_level','p.program','p.year_level','r.institution_address_snapshot', 'p.status as slot_status', 'p.fee_class', 'r.reference_code', 'r.institution_id', 'r.institution_name_snapshot', 'r.status', 'r.kind', 'p.slot_fee_centavos as amount_due_centavos'])
            ->selectSub(DB::table('attendance_records as a')->whereColumn('a.participant_id', 'p.id')->whereColumn('a.occupant_version', 'p.occupant_version')->whereNull('a.voided_at')->select('checked_in_at')->limit(1), 'checked_in_at')
            ->selectSub(DB::table('evaluation_submissions as s')->whereColumn('s.participant_id', 'p.id')->whereColumn('s.occupant_version', 'p.occupant_version')->whereNull('s.voided_at')->select('submitted_at')->limit(1), 'evaluated_at')
            ->selectSub(DB::table('certificates as c')->whereColumn('c.participant_id','p.id')->whereColumn('c.occupant_version','p.occupant_version')->where('c.status','issued')->whereNull('c.revoked_at')->select('issued_at')->limit(1),'certificate_issued_at');
        if ($search !== '') $base->where(fn ($q) => $q->where('p.full_name', 'ilike', '%'.$search.'%')->orWhere('r.reference_code', 'ilike', '%'.$search.'%')->orWhere('ai.attendee_code', 'ilike', '%'.$search.'%')->orWhere('r.institution_name_snapshot', 'ilike', '%'.$search.'%'));
        if ($filters['status'] !== 'all') $base->where('r.status', $filters['status']);
        if ($filters['kind'] !== 'all') $base->where('r.kind', $filters['kind']);
        if ($institution !== 'all') $base->where('r.institution_id', $institution);
        if ($filters['role'] !== 'all') $base->where('p.role',$filters['role']);
        foreach (['education'=>'education_level','year'=>'year_level'] as $filter=>$column) {
            if ($filters[$filter]==='not_recorded') $base->whereNull('p.'.$column);
            elseif ($filters[$filter]!=='all') $base->where('p.'.$column,$filters[$filter]);
        }
        if ($program!=='') $base->where('p.program','ilike','%'.$program.'%');
        if ($filters['fee_class'] !== 'all') $base->where('p.fee_class',$filters['fee_class']);
        if ($fee !== '') $base->where('p.slot_fee_centavos',\App\Services\IndividualRegistration::centavos($fee));
        $rows = DB::query()->fromSub($base, 'attendee');
        if ($filters['attendance'] !== 'all' || in_array($filters['view'],['attendees','schools'],true)) {
            $rows->where('status', 'approved')->where('slot_status', 'active');
        }
        if ($filters['attendance'] === 'present') $rows->whereNotNull('checked_in_at');
        if ($filters['attendance'] === 'not_checked_in') $rows->whereNull('checked_in_at');
        if ($filters['evaluation'] === 'completed') $rows->whereNotNull('evaluated_at');
        if ($filters['evaluation'] === 'not_completed') $rows->whereNull('evaluated_at');
        if ($filters['certificate'] === 'issued') $rows->whereNotNull('certificate_issued_at');
        if ($filters['certificate'] === 'not_issued') $rows->whereNull('certificate_issued_at');
        if ($filters['view'] === 'schools') {
            $rows = $rows->select(['institution_id', 'institution_name_snapshot'])
                ->selectRaw('md5(jsonb_build_array(institution_id, institution_name_snapshot)::text) as selection_key')
                ->selectRaw("count(*) as approved, count(*) filter (where checked_in_at is not null) as present, count(*) filter (where checked_in_at is null) as not_checked_in, count(*) filter (where kind = 'individual') as individual, count(*) filter (where kind = 'bulk') as bulk, count(*) filter (where role = 'faculty') as identified_faculty, count(*) filter (where role = 'unknown') as unknown_role")
                ->groupBy('institution_id', 'institution_name_snapshot')->orderBy('institution_name_snapshot', $filters['direction'])->orderBy('institution_id');
        } else {
            $sort = match ($filters['sort']) {'name' => 'full_name', 'institution' => 'institution_name_snapshot','role'=>'role','year'=>'year_level','program'=>'program','status'=>'status','fee'=>'amount_due_centavos','attendance'=>'checked_in_at','evaluation'=>'evaluated_at','certificate'=>'certificate_issued_at', default => 'id'};
            $rows->selectRaw("attendee.*, concat(id, ':', occupant_version) as selection_key")->orderBy($sort, $filters['direction']);
            if ($sort !== 'id') $rows->orderBy('id');
        }
        return [$edition, $rows, $filters, $editions, $institutions];
    }

    public function index(Request $request)
    {
        [$edition, $rows, $filters, $editions, $institutions] = $this->query($request);
        return Inertia::render('admin/congress-report', [
            'edition' => $edition?->title, 'rows' => $rows->paginate((int)$filters['per_page'])->withQueryString(),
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
            : ['Congress', 'Reference', 'Attendee ID', 'Participant', 'Institution', 'Registration type', 'Registration status', 'Slot status', 'Role', 'Fee class', 'Slot fee (PHP)', 'Attendance (Manila)', 'Evaluation (Manila)','Education level','Program / Strand','Year level','Institution address','Certificate issued (Manila)'];
    }

    private static function values(?object $edition, object $row, bool $schools): array
    {
        return $schools
            ? [$edition?->title, $row->institution_name_snapshot, (int) $row->approved, (int) $row->present, (int) $row->not_checked_in, round(100 * $row->present / max(1, $row->approved), 2), (int) $row->individual, (int) $row->bulk, (int) $row->identified_faculty, (int) $row->unknown_role]
            : [$edition?->title, $row->reference_code, $row->attendee_code, $row->full_name, $row->institution_name_snapshot, $row->kind, $row->status, $row->slot_status, $row->role, $row->fee_class, $row->amount_due_centavos / 100, self::manila($row->checked_in_at), self::manila($row->evaluated_at),$row->education_level,$row->program,$row->year_level,$row->institution_address_snapshot,self::manila($row->certificate_issued_at)];
    }

    /** Format only explicitly numeric display columns; keep workbook values numeric. */
    private static function displayValues(array $headers, array $values): array
    {
        foreach ($headers as $index => $heading) {
            if (in_array($heading, ['Slot fee (PHP)', 'Turnout (%)'], true)) {
                $values[$index] = number_format($values[$index], 2, '.', '');
            }
        }
        return $values;
    }

    /** Only explicitly selected rows within the authorized, applied report filters.
     *  Materialize the small selection before streaming so stale/missing keys fail closed.
     *  The current-page option sends the visible keys, not a guessed offset.
     */
    private function exportSelection(Request $request, $rows, bool $schools): array
    {
        $scope = $request->query('scope', 'all');
        abort_unless(is_string($scope) && in_array($scope, ['all', 'page', 'selected'], true), 422);
        $keys = $request->query('selected', []);
        abort_unless(is_array($keys) && array_is_list($keys), 422);
        if ($scope === 'all') {
            abort_if(count($keys) !== 0, 422, 'Clear the selection or choose selected records.');
            return [$scope, null];
        }
        abort_unless(count($keys) >= 1 && count($keys) <= 50, 422, 'Select between 1 and 50 visible records.');
        foreach ($keys as $key) {
            abort_unless(is_string($key) && preg_match($schools ? '/\A[a-f0-9]{32}\z/D' : '/\A[1-9][0-9]{0,18}:[1-9][0-9]{0,9}\z/D', $key) === 1, 422);
        }
        abort_unless(count(array_unique($keys)) === count($keys), 422, 'Duplicate selection keys.');
        if ($schools) {
            $rows->havingRaw('md5(jsonb_build_array(institution_id, institution_name_snapshot)::text) in ('.implode(',', array_fill(0, count($keys), '?')).')', $keys);
        } else {
            // Compare text to avoid overflow or ambiguous numeric conversion from request input.
            $rows->whereIn(DB::raw("concat(id, ':', occupant_version)"), $keys);
        }
        $selected = $rows->get();
        abort_unless($selected->count() === count($keys), 409, 'Some selected records no longer match. Refresh the report and select them again.');
        return [$scope, $selected];
    }

    private function exportData(Request $request, int $limit): array
    {
        [$edition, $rows, $filters] = $this->query($request);
        $schools = $filters['view'] === 'schools';
        [$scope, $selected] = $this->exportSelection($request, $rows, $schools);
        $records = $selected ?? $rows->limit($limit + 1)->get();
        abort_if($records->count() > $limit, 422, 'Too many matching records for this format. Narrow the filters or use CSV.');
        $headers = self::headers($schools);
        $values = $records->map(fn ($row) => self::values($edition, $row, $schools))->all();
        $context = ['Congress' => $edition?->title ?? 'No available congress', 'Report' => $schools ? 'Institution summary' : ($filters['view']==='registrants'?'Registration participant records':'Approved attendee masterlist'), 'Generated (Manila)' => self::manila(now()), 'Generated by' => $request->user()->name, 'Export scope' => match ($scope) {'page'=>'Current page', 'selected'=>'Selected records', default=>'All matching records'}, 'Exported records' => count($values)];
        foreach ($filters as $key => $value) $context['Filter: '.$key] = $value === '' ? '(none)' : $value;
        return [$headers, $values, $context, $schools];
    }

    public function xlsx(Request $request)
    {
        [$headers, $values, $context, $schools] = $this->exportData($request, 10000);
        $metadata = [['Property', 'Value']];
        foreach ($context as $key => $value) $metadata[] = [$key, $value];
        $bytes = \App\Services\ReportWorkbook::render([$headers, ...$values], $metadata);
        $name = $schools ? 'mritcong-school-summary.xlsx' : ($context['Report']==='Registration participant records'?'mritcong-registration-records.xlsx':'mritcong-attendee-report.xlsx');
        return response($bytes, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    public function printable(Request $request)
    {
        [$headers, $values, $context, $schools] = $this->exportData($request, 2000);
        $values = array_map(fn ($row) => self::displayValues($headers, $row), $values);
        return response()->view('personnel.report-print', compact('headers', 'values', 'context', 'schools'), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function csv(Request $request)
    {
        [$edition, $rows, $filters] = $this->query($request);
        $schools = $filters['view'] === 'schools';
        [$scope, $selected] = $this->exportSelection($request, $rows, $schools);
        return response()->streamDownload(function () use ($edition, $rows, $schools, $selected) {
            $file = fopen('php://output', 'wb');
            $write = static fn ($values) => fputcsv($file, array_map(self::safeCsv(...), $values), ',', '"', '');
            $headers = self::headers($schools);
            $write($headers);
            foreach (($selected ?? $rows->cursor()) as $row) {
                $write(self::displayValues($headers, self::values($edition, $row, $schools)));
            }
            fclose($file);
        }, $schools ? 'mritcong-school-summary.csv' : ($filters['view']==='registrants'?'mritcong-registration-records.csv':'mritcong-attendee-report.csv'), ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
