<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CongressEditionController extends Controller
{
    private const FIELDS = ['edition_number', 'year', 'title', 'slug', 'theme', 'tagline', 'description', 'host_institution', 'venue', 'venue_address', 'start_date', 'end_date', 'capacity'];

    private function snapshot(object $row): array
    {
        return array_intersect_key((array) $row, array_flip([...self::FIELDS, 'id', 'status', 'is_current', 'timezone', 'published_at', 'archived_at']));
    }

    private function revision(object $row): string
    {
        return hash('sha256', json_encode($this->snapshot($row), JSON_THROW_ON_ERROR));
    }

    public function index()
    {
        return Inertia::render('admin/congress-editions', [
            'editions' => DB::table('congress_editions')->orderByDesc('edition_number')->get()->map(fn ($row) => [...$this->snapshot($row), 'revision' => $this->revision($row)]),
        ]);
    }

    private function validated(Request $request, ?int $id = null): array
    {
        $data = $request->validate([
            'edition_number' => ['required', 'integer', 'min:1', 'max:32767', Rule::unique('congress_editions')->ignore($id)],
            'year' => ['required', 'integer', 'between:1900,9999'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('congress_editions')->ignore($id)],
            'theme' => ['nullable', 'string', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'host_institution' => ['nullable', 'string', 'max:255'],
            'venue' => ['nullable', 'string', 'max:255'],
            'venue_address' => ['nullable', 'string', 'max:2000'],
            'start_date' => ['nullable', 'required_with:end_date', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_with:start_date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        if (!empty($data['start_date']) && (int) substr($data['start_date'], 0, 4) !== (int) $data['year']) {
            throw ValidationException::withMessages(['start_date' => 'The start date must fall in the edition year.']);
        }
        return $data;
    }

    private function lockAdmin(Request $request): void
    {
        abort_unless(DB::table('users')->where('id', $request->user()->id)->where('account_type', 'super_admin')->where('is_active', true)->whereNotNull('email_verified_at')->lockForUpdate()->first(), 403);
    }

    private function lockedEdition(int $id, Request $request): object
    {
        $row = DB::table('congress_editions')->where('id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);
        if (!hash_equals($this->revision($row), (string) $request->input('revision'))) {
            throw ValidationException::withMessages(['revision' => 'This edition changed. Reload the page before trying again.']);
        }
        return $row;
    }

    private function audit(Request $request, int $id, string $action, ?object $before, ?string $reason = null): void
    {
        $after = DB::table('congress_editions')->where('id', $id)->first();
        DB::table('audit_logs')->insert([
            'public_id' => (string) Str::uuid(), 'congress_edition_id' => $id,
            'actor_user_id' => $request->user()->id, 'actor_type' => 'personnel', 'actor_role' => 'super_admin',
            'module' => 'editions', 'action' => $action, 'subject_type' => 'congress_edition', 'subject_id' => (string) $id,
            'result' => 'success', 'before_values' => $before ? json_encode($this->snapshot($before), JSON_THROW_ON_ERROR) : null,
            'after_values' => json_encode($this->snapshot($after), JSON_THROW_ON_ERROR), 'reason' => $reason, 'occurred_at' => now(),
        ]);
    }

    public function store(Request $request)
    {
        DB::transaction(function () use ($request) {
            $this->lockAdmin($request);
            $data = $this->validated($request);
            $id = DB::table('congress_editions')->insertGetId([...$data, 'timezone' => 'Asia/Manila', 'status' => 'draft', 'is_current' => false, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($request, $id, 'edition.created', null);
        });
        return redirect()->route('admin.editions.index');
    }

    public function update(Request $request, int $edition)
    {
        $request->validate(['revision' => ['required', 'string', 'size:64']]);
        DB::transaction(function () use ($request, $edition) {
            $this->lockAdmin($request);
            $row = $this->lockedEdition($edition, $request);
            abort_unless($row->status === 'draft', 403, 'Only draft editions may be edited in this checkpoint.');
            $data = $this->validated($request, $edition);
            // Keep recorded schedules consistent with any proposed change to edition dates.
            if (($data['start_date'] ?? null) !== $row->start_date || ($data['end_date'] ?? null) !== $row->end_date) {
                $items = \App\Models\EditionScheduleItem::query()->whereHas('editionSetting', fn ($q) => $q->where('congress_edition_id', $edition)->whereIn('status', ['draft', 'published']))->get();
                foreach ($items as $item) {
                    $start = $item->starts_at->setTimezone('Asia/Manila')->toDateString();
                    $end = ($item->ends_at ?? $item->starts_at)->setTimezone('Asia/Manila')->toDateString();
                    if (empty($data['start_date']) || empty($data['end_date']) || $start < $data['start_date'] || $end > $data['end_date']) {
                        throw ValidationException::withMessages(['start_date' => 'Adjust the draft schedule before changing dates. Published schedule items cannot be moved by editing the edition.']);
                    }
                }
            }
            DB::table('congress_editions')->where('id', $edition)->update([...$data, 'updated_at' => now()]);
            $this->audit($request, $edition, 'edition.updated', $row);
        });
        return redirect()->route('admin.editions.index');
    }

    public function publish(Request $request, int $edition)
    {
        $request->validate(['revision' => ['required', 'string', 'size:64'], 'reason' => ['required', 'string', 'max:1000'], 'confirmed' => ['accepted'], 'password' => ['required', 'current_password']]);
        DB::transaction(function () use ($request, $edition) {
            $this->lockAdmin($request);
            $row = $this->lockedEdition($edition, $request);
            abort_unless($row->status === 'draft', 403);
            foreach (['theme', 'host_institution', 'venue', 'start_date', 'end_date', 'capacity'] as $field) {
                if (blank($row->$field)) {
                    throw ValidationException::withMessages(['reason' => 'Complete the theme, host, venue, dates and capacity before publication.']);
                }
            }
            if ($row->end_date < now('Asia/Manila')->toDateString()) {
                throw ValidationException::withMessages(['reason' => 'A past edition cannot be made current.']);
            }
            if (DB::table('congress_editions')->where('is_current', true)->exists()) {
                throw ValidationException::withMessages(['reason' => 'A current edition already exists. Archive it after it concludes before publishing another.']);
            }
            DB::table('congress_editions')->where('id', $edition)->update(['status' => 'published', 'is_current' => true, 'published_at' => now(), 'updated_at' => now()]);
            $this->audit($request, $edition, 'edition.published', $row, $request->string('reason')->toString());
        });
        return redirect()->route('admin.editions.index');
    }

    public function archive(Request $request, int $edition)
    {
        $request->validate(['revision' => ['required', 'string', 'size:64'], 'reason' => ['required', 'string', 'max:1000'], 'confirmed' => ['accepted'], 'password' => ['required', 'current_password']]);
        DB::transaction(function () use ($request, $edition) {
            $this->lockAdmin($request);
            $row = $this->lockedEdition($edition, $request);
            abort_unless($row->status === 'published', 403);
            if (!$row->end_date || $row->end_date >= now('Asia/Manila')->toDateString()) {
                throw ValidationException::withMessages(['reason' => 'Archive only after the congress end date has passed.']);
            }
            DB::table('congress_editions')->where('id', $edition)->update(['status' => 'archived', 'is_current' => false, 'archived_at' => now(), 'updated_at' => now()]);
            $this->audit($request, $edition, 'edition.archived', $row, $request->string('reason')->toString());
        });
        return redirect()->route('admin.editions.index');
    }
}
