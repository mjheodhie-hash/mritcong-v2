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
    private const MAX_EDITION = 32767;

    private const FIELDS = ['edition_number', 'year', 'title', 'slug', 'theme', 'tagline', 'description', 'host_institution', 'venue', 'venue_address', 'congress_date', 'legacy_date_range', 'capacity'];

    private function snapshot(object $row): array
    {
        return array_intersect_key((array) $row, array_flip([...self::FIELDS, 'id', 'status', 'is_current', 'timezone', 'published_at', 'archived_at']));
    }

    private function revision(object $row): string
    {
        return hash('sha256', json_encode($this->snapshot($row), JSON_THROW_ON_ERROR));
    }

    /** Deployment-only designation; never accept a QA marker from the browser. */
    private function qaCreationNumber(): ?int
    {
        if (!app()->environment('testing')) return null;
        $value = config('mail.qa.creation_edition_number');
        if ($value === null || $value === '') return null;
        if (!is_int($value) && !is_string($value)) abort(503, 'Invalid QA edition configuration.');
        if (!preg_match('/\A[1-9][0-9]{0,4}\z/D', (string) $value) || (int) $value > self::MAX_EDITION) abort(503, 'Invalid QA edition configuration.');
        return (int) $value;
    }

    private function nextEditionNumber(): int
    {
        $number = 1 + (int) DB::table('congress_editions')->where('slug', 'not like', 'qa-%')->max('edition_number');
        $taken = DB::table('congress_editions')->where('edition_number', '>=', $number)->pluck('edition_number')->map(fn ($n) => (int) $n)->all();
        while (in_array($number, $taken, true)) $number++;
        return min($number, self::MAX_EDITION);
    }

    public function index()
    {
        return Inertia::render('admin/congress-editions', [
            'editions' => DB::table('congress_editions')->where(fn ($q) => $q->where('status', '<>', 'archived')->orWhere(fn ($official) => $official->where('slug', 'not like', 'qa-%')->where('title', '<>', 'Authorized System Functionality Testing')))->orderByDesc('edition_number')->get()->map(fn ($row) => [...$this->snapshot($row), 'legacy_date_range' => $row->legacy_date_range ? json_decode($row->legacy_date_range, true, 512, JSON_THROW_ON_ERROR) : null, 'is_qa' => str_starts_with($row->slug, 'qa-'), 'revision' => $this->revision($row)]),
            'nextEditionNumber' => $this->qaCreationNumber() ?? $this->nextEditionNumber(),
            'qaCreationNumber' => $this->qaCreationNumber(),
            'currentYear' => (int) now('Asia/Manila')->format('Y'),
        ]);
    }

    private function validated(Request $request, ?object $row = null): array
    {
        $data = $request->validate([
            'edition_number' => ['required', 'integer', 'min:1', 'max:'.self::MAX_EDITION, Rule::unique('congress_editions')->ignore($row?->id)],
            'congress_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01'],
            'start_date' => ['prohibited'],
            'end_date' => ['prohibited'],
            'theme' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'host_institution' => ['required', 'string', 'max:255'],
            'venue' => ['nullable', 'string', 'max:255'],
            'venue_address' => ['nullable', 'string', 'max:2000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        $data['year'] = (int) substr($data['congress_date'], 0, 4);
        $number = (int) $data['edition_number'];
        $qaNumber = $row ? null : $this->qaCreationNumber();
        if ($qaNumber !== null && $number !== $qaNumber) {
            throw ValidationException::withMessages(['edition_number' => 'Use the designated QA edition number while hosted QA creation is configured.']);
        }
        $suffix = ($number % 100 >= 11 && $number % 100 <= 13) ? 'th' : match ($number % 10) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' };
        $data['title'] = $number.$suffix.' MIMAROPA Regional IT Congress';
        $slug = Str::slug($data['title']);
        if ($qaNumber !== null) $slug = 'qa-'.$slug.'-'.Str::lower((string) Str::uuid());
        if (!$row && DB::table('congress_editions')->where('slug', $slug)->exists()) $slug .= '-'.Str::lower((string) Str::uuid());
        // A draft can be renumbered, but an existing URL identifier must remain stable.
        $data['slug'] = $row?->slug ?? $slug;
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
        \App\Services\WorkspaceNotice::success('Congress draft created.');
        return redirect()->route('admin.editions.index');
    }

    public function update(Request $request, int $edition)
    {
        $request->validate(['revision' => ['required', 'string', 'size:64']]);
        DB::transaction(function () use ($request, $edition) {
            $this->lockAdmin($request);
            $row = $this->lockedEdition($edition, $request);
            abort_unless($row->status === 'draft', 403, 'Only draft editions may be edited in this checkpoint.');
            $data = $this->validated($request, $row);
            DB::table('congress_editions')->where('id', $edition)->update([...$data, 'updated_at' => now()]);
            $this->audit($request, $edition, 'edition.updated', $row);
        });
        \App\Services\WorkspaceNotice::success('Congress details saved.');
        return redirect()->route('admin.editions.index');
    }

    /** Edit the current edition without changing any financial or attendee records. */
    public function updateDetails(Request $request, int $edition)
    {
        $data = $request->validate([
            'revision' => ['required', 'string', 'size:64'],
            'confirmed' => ['accepted'],
            'congress_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01'],
            'theme' => ['required', 'string', 'max:255'],
            'venue' => ['required', 'string', 'max:255'],
            'venue_address' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:10000'],
        ]);
        DB::transaction(function () use ($request, $edition, $data) {
            $this->lockAdmin($request);
            $row = $this->lockedEdition($edition, $request);
            abort_unless($row->status === 'published' && $row->is_current, 403);
            if ($data['congress_date'] !== $row->congress_date) {
                $date = $data['congress_date'];
                if ($date < now('Asia/Manila')->toDateString()) {
                    throw ValidationException::withMessages(['congress_date' => 'Choose today or a future congress date.']);
                }
                foreach (['attendance_records', 'evaluation_submissions', 'certificates'] as $table) {
                    if (DB::table($table)->where('congress_edition_id', $edition)->exists()) {
                        throw ValidationException::withMessages(['congress_date' => 'The date cannot change after attendance, evaluation or certificates have been recorded.']);
                    }
                }
                $dayEnd = \Carbon\CarbonImmutable::parse($date, 'Asia/Manila')->endOfDay();
                foreach (DB::table('edition_settings')->where('congress_edition_id', $edition)->whereIn('status', ['draft', 'published'])->get() as $setting) {
                    foreach (['individual_closes_at','bulk_closes_at','competition_closes_at','substitution_closes_at'] as $field) {
                        if ($setting->$field && \Carbon\CarbonImmutable::parse($setting->$field)->gt($dayEnd)) {
                            throw ValidationException::withMessages(['congress_date' => 'Adjust registration and roster deadlines to fit the new date first.']);
                        }
                    }
                }
                if (DB::table('competition_versions')->where('congress_edition_id', $edition)->whereIn('status', ['draft','published'])
                    ->where('registration_closes_at', '>', $dayEnd)->exists()) {
                    throw ValidationException::withMessages(['congress_date' => 'Adjust competition registration deadlines first.']);
                }
                if (DB::table('qr_credentials')->where('congress_edition_id', $edition)->whereNull('revoked_at')
                    ->whereNotNull('expires_at')->where('expires_at', '<=', $dayEnd)->exists()) {
                    throw ValidationException::withMessages(['congress_date' => 'An active ticket would expire before the new congress ends. Contact the organizer before rescheduling.']);
                }
            }
            // Remove only the display suffix added by the authorized seed; retain provenance.
            $title = preg_replace('/ \(Demonstration\)$/D', '', $row->title);
            $changes = array_intersect_key($data, array_flip(['congress_date','theme','venue','venue_address','description']));
            $changes['year'] = (int) substr($data['congress_date'], 0, 4);
            DB::table('congress_editions')->where('id', $edition)->update([...$changes, 'title'=>$title, 'updated_at'=>now()]);
            $this->audit($request, $edition, $data['congress_date'] === $row->congress_date ? 'edition.details_updated' : 'edition.rescheduled', $row);
        });
        \App\Services\WorkspaceNotice::success('Congress details saved. Review deadlines and notify attendees if the date or venue changed.');
        return redirect()->route('admin.editions.index');
    }

    public function publish(Request $request, int $edition)
    {
        $request->validate(['revision' => ['required', 'string', 'size:64'], 'confirmed' => ['accepted']]);
        DB::transaction(function () use ($request, $edition) {
            $this->lockAdmin($request);
            $row = $this->lockedEdition($edition, $request);
            abort_unless($row->status === 'draft', 403);
            foreach (['theme', 'host_institution', 'venue', 'congress_date', 'capacity'] as $field) {
                if (blank($row->$field)) {
                    throw ValidationException::withMessages(['confirmed' => 'Complete the theme, host, venue, congress date and capacity before publication.']);
                }
            }
            if ((int) substr($row->congress_date, 0, 4) !== (int) $row->year) {
                throw ValidationException::withMessages(['confirmed' => 'Select one official congress date before publication.']);
            }
            if ($row->congress_date < now('Asia/Manila')->toDateString()) {
                throw ValidationException::withMessages(['confirmed' => 'A past edition cannot be made current.']);
            }
            if (DB::table('congress_editions')->where('is_current', true)->exists()) {
                throw ValidationException::withMessages(['confirmed' => 'A current edition already exists. Archive it after it concludes before publishing another.']);
            }
            DB::table('congress_editions')->where('id', $edition)->update(['status' => 'published', 'is_current' => true, 'published_at' => now(), 'updated_at' => now()]);
            $this->audit($request, $edition, 'edition.published', $row);
        });
        \App\Services\WorkspaceNotice::success('Congress published.');
        return redirect()->route('admin.editions.index');
    }

    public function archive(Request $request, int $edition)
    {
        $request->validate(['revision' => ['required', 'string', 'size:64'], 'confirmed' => ['accepted']]);
        DB::transaction(function () use ($request, $edition) {
            $this->lockAdmin($request);
            $row = $this->lockedEdition($edition, $request);
            abort_unless($row->status === 'published', 403);
            $qa = str_starts_with($row->slug, 'qa-');
            $reason = null;
            if ($qa) {
                if (app()->environment('testing') && (config('mail.qa.enabled') || config('mail.qa.live_enabled') || config('mritcong-delivery.enabled') || config('mritcong-invitations.enabled'))) {
                    throw ValidationException::withMessages(['confirmed' => 'Disable both hosted email modes and both delivery flags, then deploy those settings before retiring a QA congress.']);
                }
                $reason = $request->validate(['reason' => 'required|string|min:10|max:500'])['reason'];
            } elseif (!$row->congress_date || $row->congress_date >= now('Asia/Manila')->toDateString()) {
                throw ValidationException::withMessages(['confirmed' => 'Archive only after the congress date has passed.']);
            }
            DB::table('congress_editions')->where('id', $edition)->update(['status' => 'archived', 'is_current' => false, 'archived_at' => now(), 'updated_at' => now()]);
            $this->audit($request, $edition, 'edition.archived', $row, $reason);
        });
        \App\Services\WorkspaceNotice::success('Congress archived. Previous records are preserved.');
        return redirect()->route('admin.editions.index');
    }
}
