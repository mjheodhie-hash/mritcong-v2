<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EditionSetting;
use App\Models\EditionInstitution;
use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class EditionProgramController extends Controller
{
    private function versions(int $edition)
    {
        return EditionSetting::forEdition($edition)->orderByDesc('version')->get();
    }
    private function assignments(?EditionSetting $setting)
    {
        return $setting ? $setting->editionInstitutions()->orderBy('id')->get() : collect();
    }
    private function schedule(?EditionSetting $setting)
    {
        return $setting ? $setting->editionScheduleItems()->orderBy('starts_at')->orderBy('sort_order')->orderBy('id')->get() : collect();
    }
    private function revision(object $event, ?EditionSetting $setting): string
    {
        return hash('sha256', json_encode([(array) $event, $setting?->getAttributes(),
            $this->assignments($setting)->map(fn ($r) => $r->getAttributes())->all(),
            $this->schedule($setting)->map(fn ($r) => $r->getAttributes())->all()], JSON_THROW_ON_ERROR));
    }
    public function show(Request $request, int $edition)
    {
        $event = DB::table('congress_editions')->where('id', $edition)->first();
        abort_unless($event, 404);
        $rows = $this->versions($edition);
        $draft = $rows->first(fn ($s) => $s->status->value === 'draft');
        $selected = $request->filled('version') ? $rows->first(fn ($s) => (string) $s->version === $request->query('version')) : ($draft ?? $rows->first(fn ($s) => $s->status->value === 'published') ?? $rows->first());
        abort_if($request->filled('version') && !$selected, 404);
        $assigned = $this->assignments($selected)->keyBy('institution_id');
        return Inertia::render('admin/edition-program', [
            'edition' => ['id' => $event->id, 'title' => $event->title, 'status' => $event->status, 'congress_date' => $event->congress_date],
            'selectedVersion' => $selected?->version, 'selectedStatus' => $selected?->status->value,
            'versions' => $rows->map(fn ($s) => ['version' => $s->version, 'status' => $s->status->value])->values(),
            'editable' => (bool) (in_array($event->status, ['draft','published'], true) && $draft && $selected && $draft->id === $selected->id && $rows->filter(fn ($s) => $s->status->value === 'draft')->count() === 1),
            'revision' => $this->revision($event, $selected),
            'institutions' => Institution::query()->orderBy('name')->orderBy('id')->get()->map(fn ($i) => $i->only(['id','name','abbreviation','city_municipality','is_active']) + ['address' => trim((string) $i->directory_request_address) ?: null, 'locality' => implode(', ', array_unique(array_filter(array_map(fn ($value) => trim((string) $value), [$i->city_municipality, $i->province, $i->region])))) ?: null, 'assigned' => $assigned->has($i->id), 'eligible' => (bool) $assigned->get($i->id)?->is_eligible])->values(),
            'institutionRequests' => DB::table('institutions')->where('is_active',false)->whereNotNull('directory_requested_at')->orderBy('directory_requested_at')->limit(100)->get(['id','name','directory_request_address']),
        ]);
    }
    private function locked(Request $request, int $edition): array
    {
        abort_unless(DB::table('users')->where('id', $request->user()->id)->where('account_type','super_admin')->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(), 403);
        $event = DB::table('congress_editions')->where('id',$edition)->lockForUpdate()->first();
        abort_unless($event,404);
        abort_unless(in_array($event->status,['draft','published'],true),403,'Archived editions are read-only.');
        $drafts = $this->versions($edition)->filter(fn ($s) => $s->status->value === 'draft');
        abort_unless($drafts->count() === 1,409,'Save exactly one settings draft first.');
        $draft = $drafts->first();
        if (!hash_equals($this->revision($event,$draft),(string) $request->input('revision'))) throw ValidationException::withMessages(['revision'=>'Configuration changed. Reload before saving.']);
        return [$event,$draft];
    }
    private function audit(Request $request, int $edition, string $action, string $subject, int $id, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'public_id'=>(string) Str::uuid(), 'congress_edition_id'=>$edition, 'actor_user_id'=>$request->user()->id,
            'actor_type'=>'personnel','actor_role'=>'super_admin','module'=>'editions','action'=>$action,'subject_type'=>$subject,'subject_id'=>(string) $id,
            'result'=>'success','before_values'=>$before === null ? null : json_encode($before,JSON_THROW_ON_ERROR),
            'after_values'=>$after === null ? null : json_encode($after,JSON_THROW_ON_ERROR), 'reason'=>null,'occurred_at'=>now(),
        ]);
    }
    private function common(): array
    {
        return ['revision'=>['required','string','size:64']];
    }
    public function approveInstitution(Request $request, int $edition, int $institution)
    {
        $request->validate(['confirmed'=>['required','accepted']]);
        DB::transaction(function () use ($request,$edition,$institution) {
            abort_unless(DB::table('users')->where('id',$request->user()->id)->where('account_type','super_admin')->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(),403);
            $event=DB::table('congress_editions')->where('id',$edition)->whereIn('status',['draft','published'])->lockForUpdate()->first();
            abort_unless($event,404);
            $school=DB::table('institutions')->where('id',$institution)->where('is_active',false)->whereNotNull('directory_requested_at')->lockForUpdate()->first();
            abort_unless($school,409,'This institution request has already changed.');
            DB::table('institutions')->where('id',$institution)->update(['is_active'=>true,'updated_at'=>now()]);
            $this->audit($request,$edition,'institution.directory_approved','institution',$institution,['is_active'=>false],['is_active'=>true]);
        });
        \App\Services\WorkspaceNotice::success('Institution added to the registration list.');
        return redirect()->route('admin.editions.program.show',$edition);
    }
    public function institutions(Request $request, int $edition)
    {
        $v = $request->validate($this->common() + ['eligible_ids'=>['present','array','max:10000'], 'eligible_ids.*'=>['required','integer','min:1','distinct']]);
        DB::transaction(function () use ($request,$edition,$v) {
            [, $draft] = $this->locked($request,$edition);
            $existing = $this->assignments($draft)->keyBy('institution_id');
            $ids = array_map('intval',$v['eligible_ids']);
            $selected = Institution::query()->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($ids as $id) {
                if (!$selected->has($id) || (!$selected->get($id)->is_active && !$existing->get($id)?->is_eligible)) throw ValidationException::withMessages(['eligible_ids'=>'Choose existing active institutions; previously assigned inactive institutions may be removed.']);
            }
            $before = $existing->filter(fn ($r) => $r->is_eligible)->keys()->map(fn ($id)=>(int)$id)->sort()->values()->all();
            sort($ids,SORT_NUMERIC);
            if ($before === $ids) return;
            foreach ($existing as $id => $row) {
                $eligible = in_array((int)$id,$ids,true);
                if ($row->is_eligible !== $eligible) $row->forceFill(['is_eligible'=>$eligible])->save();
            }
            foreach ($ids as $id) {
                if (!$existing->has($id)) (new EditionInstitution)->forceFill(['edition_setting_id'=>$draft->id,'institution_id'=>$id,'is_eligible'=>true])->save();
            }
            $this->audit($request,$edition,'edition.institutions_updated','edition_setting',$draft->id,['eligible_ids'=>$before],['eligible_ids'=>$ids]);
        });
        \App\Services\WorkspaceNotice::success('Participating institutions saved.');
        return redirect()->route('admin.editions.program.show',$edition);
    }
    // Retired schedule write endpoints remain explicitly unavailable to old clients.
    public function storeSchedule(Request $request,int $edition) { abort(410,'Congress scheduling has been removed.'); }
    public function updateSchedule(Request $request,int $edition,int $item) { abort(410,'Congress scheduling has been removed.'); }
    public function deleteSchedule(Request $request,int $edition,int $item) { abort(410,'Congress scheduling has been removed.'); }
}
