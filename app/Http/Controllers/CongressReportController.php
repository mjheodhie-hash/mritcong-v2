<?php

namespace App\Http\Controllers;

use App\Services\IndividualAttendance;
use App\Services\AttendeeAnalytics;
use App\Services\ReportingFacts;
use App\Services\ReportColumns;
use App\Services\ParticipantDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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
            'view' => ['attendees', 'schools', 'registrants', 'submissions'],
            'role' => ['all','student','faculty','professional','other','unknown'],
            'per_page' => ['25','10','50'],
            'status' => ['all', 'pending', 'approved', 'on_hold', 'rejected', 'cancelled'],
            'kind' => ['all', 'individual', 'bulk'],
            'attendance' => ['all', 'present', 'not_checked_in'],
            'evaluation' => ['all','completed','not_completed'],
            'certificate' => ['all','issued','not_issued'],
            'fee_class' => ['all','paid','free'],
            'sort' => ['default', 'name', 'institution','role','year','program','status','fee','attendance','evaluation','certificate', 'reference', 'submitted'],
            'direction' => ['asc', 'desc'],
        ];
        $filters = ['edition' => $requested];
        foreach ($options as $key => $allowed) {
            $default = $key==='view' && in_array($request->query('status'),['pending','on_hold','rejected','cancelled'],true) ? 'registrants' : $allowed[0];
            $value = $request->query($key, $default);
            abort_unless(is_string($value) && in_array($value, $allowed, true), 422);
            $filters[$key] = $value;
        }
        foreach (['education','year'] as $key) {
            $value = $request->query($key,'all');
            abort_unless(ParticipantDetails::validFilter($value,32),422);
            $filters[$key] = $value;
        }
        $search = $request->query('search', '');
        $institution = $request->query('institution', 'all');
        abort_unless(is_string($search) && mb_strlen($search) <= 100 && is_string($institution) && ($institution === 'all' || filter_var($institution, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false), 422);
        $program = $request->query('program','');
        abort_unless(is_string($program) && mb_strlen($program)<=100,422);
        $fee = $request->query('fee','');
        abort_unless(is_string($fee) && ($fee === '' || preg_match('/\A[0-9]{1,7}(?:\.[0-9]{1,2})?\z/D',$fee) === 1),422,'Enter a valid fee amount.');
        $analytics = $request->query('analytics','');
        abort_unless(is_string($analytics) && strlen($analytics)<=6000,422,'Invalid dashboard filters.');
        $slicers = null;
        if ($analytics !== '') {
            abort_unless(in_array($filters['view'],['attendees','schools'],true),422,'Dashboard filters require an approved attendee report.');
            try {
                $decoded=json_decode($analytics,true,16,JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                abort(422,'Invalid dashboard filters.');
            }
            abort_unless(is_array($decoded) && !array_is_list($decoded) && !array_diff(array_keys($decoded),['schools','kinds','roles','levels','programs','years','attendance']),422);
            $validator=Validator::make($decoded,AttendeeAnalytics::rules());
            abort_if($validator->fails(),422,'Invalid dashboard filters.');
            $slicers=AttendeeAnalytics::normalize($validator->validated());
        }
        $filters['analytics']=$analytics;
        $filters += ['search' => $search, 'institution' => $institution,'program'=>$program,'fee'=>$fee];
        $registrations = ReportingFacts::registrations((int)($edition?->id ?? 0));
        $institutions = (clone $registrations)->distinct()->orderBy('institution_name_snapshot')->get(['institution_id', 'institution_name_snapshot']);
        if ($filters['view'] === 'submissions') {
            // One reference per registration, not one per participant. No participant filters are silently ignored.
            foreach (['role','education','year','attendance','evaluation','certificate','fee_class'] as $key) {
                abort_unless($filters[$key] === 'all', 422, 'Choose a participant report for attendee-level filters.');
            }
            abort_unless($program === '' && $fee === '', 422, 'Choose a participant report for program or slot fee filters.');
            $sort = match ($filters['sort']) {
                'default' => 'id', 'reference' => 'reference_code', 'institution' => 'institution_name_snapshot',
                'status' => 'status', 'submitted' => 'submitted_at', 'fee' => 'amount_due_centavos',
                default => null,
            };
            abort_unless($sort !== null, 422, 'Choose a registration-level sort.');
            $rows = (clone $registrations)->select(['reference_code','institution_name_snapshot','kind','status','participant_count','paid_slots','free_slots','amount_due_centavos','submitted_at'])
                ->selectRaw("concat('registration:', id) as selection_key");
            if ($search !== '') $rows->where(fn ($q) => $q->where('reference_code','ilike','%'.$search.'%')->orWhere('institution_name_snapshot','ilike','%'.$search.'%'));
            if ($filters['status'] !== 'all') $rows->where('status',$filters['status']);
            if ($filters['kind'] !== 'all') $rows->where('kind',$filters['kind']);
            if ($institution !== 'all') $rows->where('institution_id',$institution);
            $rows->orderBy($sort,$filters['direction']);
            if ($sort !== 'id') $rows->orderBy('id');
            return [$edition, $rows, $filters, $editions, $institutions];
        }
        abort_if(in_array($filters['sort'],['reference','submitted'],true),422,'Choose a participant-level sort.');
        $base = DB::table('participants as p')->join('registrations as r', 'r.id', '=', 'p.registration_id')
            ->leftJoin('attendee_identities as ai',function($j){$j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');})
            ->where('r.congress_edition_id', $edition?->id ?? 0)
            ->select(['p.id', 'p.occupant_version', 'ai.attendee_code', 'p.full_name', 'p.role','p.education_level','p.program','p.year_level','r.institution_address_snapshot', 'p.status as slot_status', 'p.fee_class', 'r.reference_code', 'r.institution_id', 'r.institution_name_snapshot', 'r.status', 'r.kind', 'p.slot_fee_centavos as amount_due_centavos'])
            ->selectSub(ReportingFacts::attendance()->selectRaw('max(a.checked_in_at)'), 'checked_in_at')
            ->selectSub(ReportingFacts::evaluation()->selectRaw('max(s.submitted_at)'), 'evaluated_at')
            ->selectSub(ReportingFacts::certificate()->selectRaw('max(c.issued_at)'), 'certificate_issued_at');
        if ($slicers !== null) AttendeeAnalytics::apply($base,$slicers);
        if ($search !== '') $base->where(fn ($q) => $q->where('p.full_name', 'ilike', '%'.$search.'%')->orWhere('r.reference_code', 'ilike', '%'.$search.'%')->orWhere('ai.attendee_code', 'ilike', '%'.$search.'%')->orWhere('r.institution_name_snapshot', 'ilike', '%'.$search.'%'));
        if ($filters['status'] !== 'all') $base->where('r.status', $filters['status']);
        if ($filters['kind'] !== 'all') $base->where('r.kind', $filters['kind']);
        if ($institution !== 'all') $base->where('r.institution_id', $institution);
        if ($filters['role'] !== 'all') $base->where('p.role',$filters['role']);
        foreach (['education'=>'education_level','year'=>'year_level'] as $filter=>$column) {
            if ($filters[$filter]!=='all') ParticipantDetails::applyFilters($base,'p.'.$column,[$filters[$filter]]);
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
        $participants = DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
            ->where('r.congress_edition_id',$edition?->id ?? 0);
        $academicOptions = [
            'education'=>ParticipantDetails::filterOptions($participants,'p.education_level'),
            'year'=>ParticipantDetails::filterOptions($participants,'p.year_level'),
        ];
        return Inertia::render('admin/congress-report', [
            'academicOptions'=>$academicOptions,
            'edition' => $edition?->title, 'rows' => $rows->paginate((int)$filters['per_page'])->withQueryString(),
            'filters' => $filters, 'editions' => $editions, 'institutions' => $institutions, 'exportColumns'=>self::headers($filters['view']),
        ]);
    }

    private static function safeCsv($value): string
    {
        $value = (string) $value;
        return preg_match('/^[\s\x00-\x1f\x{FEFF}]*[=+@-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }

    private static function manila($value): string
    {
        return $value ? \Carbon\CarbonImmutable::parse($value)->setTimezone('Asia/Manila')->format('Y-m-d H:i:s') : '';
    }

    private static function headers(string $view): array
    {
        if ($view === 'submissions') return ['Congress','Reference','Institution','Registration type','Registration status','Roster size','Paid slots','Free slots','Amount due (PHP)','Submitted (Manila)'];
        return $view === 'schools'
            ? ['Congress', 'Institution', 'Approved active attendees', 'Present', 'Not checked in', 'Turnout (%)', 'Individual', 'Bulk', 'Identified faculty', 'Unknown role']
            : ['Congress', 'Reference', 'Attendee ID', 'Participant', 'Institution', 'Registration type', 'Registration status', 'Slot status', 'Role', 'Fee class', 'Slot fee (PHP)', 'Attendance (Manila)', 'Evaluation (Manila)','Education level','Program / Strand','Year level','Institution address','Certificate issued (Manila)'];
    }

    private static function values(?object $edition, object $row, string $view): array
    {
        if ($view === 'submissions') return [$edition?->title,$row->reference_code,$row->institution_name_snapshot,$row->kind,$row->status,(int)$row->participant_count,(int)$row->paid_slots,(int)$row->free_slots,$row->amount_due_centavos/100,self::manila($row->submitted_at)];
        return $view === 'schools'
            ? [$edition?->title, $row->institution_name_snapshot, (int) $row->approved, (int) $row->present, (int) $row->not_checked_in, round(100 * $row->present / max(1, $row->approved), 2), (int) $row->individual, (int) $row->bulk, (int) $row->identified_faculty, (int) $row->unknown_role]
            : [$edition?->title, $row->reference_code, $row->attendee_code, $row->full_name, $row->institution_name_snapshot, $row->kind, $row->status, $row->slot_status, $row->role, $row->fee_class, $row->amount_due_centavos / 100, self::manila($row->checked_in_at), self::manila($row->evaluated_at),$row->education_level,$row->program,$row->year_level,$row->institution_address_snapshot,self::manila($row->certificate_issued_at)];
    }

    /** Format only explicitly numeric display columns; keep workbook values numeric. */
    private static function displayValues(array $headers, array $values): array
    {
        foreach ($headers as $index => $heading) {
            if (in_array($heading, ['Slot fee (PHP)', 'Turnout (%)','Amount due (PHP)'], true)) {
                $values[$index] = number_format($values[$index], 2, '.', '');
            }
        }
        return $values;
    }

    /** Only explicitly selected rows within the authorized, applied report filters.
     *  Materialize the small selection before streaming so stale/missing keys fail closed.
     *  The current-page option sends the visible keys, not a guessed offset.
     */
    private function exportSelection(Request $request, $rows, string $view): array
    {
        $schools = $view === 'schools';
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
            abort_unless(is_string($key) && preg_match($schools ? '/\A[a-f0-9]{32}\z/D' : ($view==='submissions'?'/\Aregistration:[1-9][0-9]{0,18}\z/D':'/\A[1-9][0-9]{0,18}:[1-9][0-9]{0,9}\z/D'), $key) === 1, 422);
        }
        abort_unless(count(array_unique($keys)) === count($keys), 422, 'Duplicate selection keys.');
        if ($schools) {
            $rows->havingRaw('md5(jsonb_build_array(institution_id, institution_name_snapshot)::text) in ('.implode(',', array_fill(0, count($keys), '?')).')', $keys);
        } elseif ($view === 'submissions') {
            $rows->whereIn(DB::raw("concat('registration:', id)"), $keys);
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
        $view = $filters['view'];
        $schools = $view === 'schools';
        [$scope, $selected] = $this->exportSelection($request, $rows, $view);
        $records = $selected ?? $rows->limit($limit + 1)->get();
        abort_if($records->count() > $limit, 422, 'Too many matching records for this format. Narrow the filters or use CSV.');
        $allHeaders = self::headers($view);
        $columns = $this->columns($request, $allHeaders);
        $headers = ReportColumns::project($allHeaders, $columns);
        $values = $records->map(fn ($row) => ReportColumns::project(self::values($edition, $row, $view), $columns))->all();
        $context = ['Congress' => $edition?->title ?? 'No available congress', 'Report' => match($view){'schools'=>'Institution summary','registrants'=>'Registration participant records','submissions'=>'Registration reference report',default=>'Approved attendee masterlist'}, 'Generated (Manila)' => self::manila(now()), 'Generated by' => $request->user()->name, 'Export scope' => match ($scope) {'page'=>'Current page', 'selected'=>'Selected records', default=>'All matching records'}, 'Exported records' => count($values)];
        foreach ($filters as $key => $value) $context['Filter: '.$key] = $value === '' ? '(none)' : $value;
        return [$headers, $values, $context, $schools];
    }

    public function xlsx(Request $request)
    {
        [$headers, $values, $context, $schools] = $this->exportData($request, 10000);
        $metadata = [['Property', 'Value']];
        foreach ($context as $key => $value) $metadata[] = [$key, $value];
        $bytes = \App\Services\ReportWorkbook::render([$headers, ...$values], $metadata);
        $name = match($context['Report']){'Institution summary'=>'mritcong-school-summary.xlsx','Registration participant records'=>'mritcong-registration-records.xlsx','Registration reference report'=>'mritcong-registration-references.xlsx',default=>'mritcong-attendee-report.xlsx'};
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
        $view = $filters['view'];
        [$scope, $selected] = $this->exportSelection($request, $rows, $view);
        $allHeaders = self::headers($view);
        $columns = $this->columns($request, $allHeaders);
        $headers = ReportColumns::project($allHeaders, $columns);
        return response()->streamDownload(function () use ($edition, $rows, $view, $selected, $headers, $columns) {
            $file = fopen('php://output', 'wb');
            $write = static fn ($values) => fputcsv($file, array_map(self::safeCsv(...), $values), ',', '"', '');
            $write($headers);
            foreach (($selected ?? $rows->cursor()) as $row) {
                $write(self::displayValues($headers, ReportColumns::project(self::values($edition, $row, $view), $columns)));
            }
            fclose($file);
        }, match($view){'schools'=>'mritcong-school-summary.csv','registrants'=>'mritcong-registration-records.csv','submissions'=>'mritcong-registration-references.csv',default=>'mritcong-attendee-report.csv'}, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function columns(Request $request, array $headers): array
    {
        try {
            return ReportColumns::indices($headers, $request->query('columns'));
        } catch (\InvalidArgumentException) {
            abort(422, 'Choose at least one valid, distinct report column.');
        }
    }
}
