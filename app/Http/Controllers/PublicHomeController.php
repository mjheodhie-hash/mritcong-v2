<?php

namespace App\Http\Controllers;

use App\Models\EditionSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PublicHomeController extends Controller
{
    public function __invoke(): Response
    {
        $now = CarbonImmutable::now('Asia/Manila');
        $edition = DB::table('congress_editions')
            ->where('status', 'published')->where('is_current', true)->first();
        $edition ??= DB::table('congress_editions')->where('status', 'archived')->where('slug', 'not like', 'qa-%')
            ->orderByRaw('end_date DESC NULLS LAST')->orderByDesc('edition_number')->first();
        $setting = $edition ? EditionSetting::forEdition($edition->id)->published()->orderByDesc('version')->first() : null;
        $current = $edition && $edition->status === 'published' && $edition->is_current;
        $eligible = $current && $edition->end_date && $edition->end_date >= $now->toDateString();
        $registration = [];
        foreach (['individual', 'bulk', 'competition'] as $kind) {
            $opens = $setting?->{$kind.'_opens_at'};
            $closes = $setting?->{$kind.'_closes_at'};
            $state = !$eligible ? ($edition && $edition->status === 'archived' ? 'archived' : 'closed') :
                (!$setting ? 'not_configured' : (!$setting->{'public_'.$kind.'_enabled'} ? 'closed' :
                    ($opens && $now->lt($opens) ? 'scheduled' : ($closes && $now->gte($closes) ? 'closed' : 'configured_open'))));
            // This read model reports settings, not an entitlement or a working registration endpoint.
            $registration[$kind] = ['state' => $state, 'opens_at' => $current ? $opens?->toIso8601String() : null,
                'closes_at' => $current ? $closes?->toIso8601String() : null];
        }
        $schedule = $setting ? DB::table('edition_schedule_items')->where('edition_setting_id', $setting->id)
            ->where('is_visible', true)->orderBy('starts_at')->orderBy('sort_order')->orderBy('id')
            ->get(['id','title','description','speaker_name','speaker_designation','venue','starts_at','ends_at'])
            ->map(fn ($item) => [
                'id' => (int) $item->id, 'title' => $item->title, 'description' => $item->description,
                'speaker_name' => $item->speaker_name, 'speaker_designation' => $item->speaker_designation, 'venue' => $item->venue,
                'starts_at' => CarbonImmutable::parse($item->starts_at)->setTimezone('Asia/Manila')->toIso8601String(),
                'ends_at' => $item->ends_at ? CarbonImmutable::parse($item->ends_at)->setTimezone('Asia/Manila')->toIso8601String() : null,
            ])->values() : collect();
        $competitions = $edition ? DB::table('competition_versions as v')->join('competitions as c', function ($join) {
            $join->on('v.competition_id', '=', 'c.id')->on('v.congress_edition_id', '=', 'c.congress_edition_id');
        })->where('c.congress_edition_id', $edition->id)->where('c.is_active', true)->where('v.status', 'published')
            ->orderBy('v.title')->get(['v.title','v.format','v.mechanics','v.venue'])->values() : collect();
        $policies = collect();
        if ($edition) {
            foreach (['participant','representative'] as $audience) {
                $policy = DB::table('privacy_policies')->where('audience', $audience)->where('status','published')
                    ->where('congress_edition_id', $edition->id)->orderByDesc('version')->first(['title','version','content']);
                // Global policies apply only to the current edition. Do not apply a new global policy retroactively to archives.
                if (!$policy && $current) $policy = DB::table('privacy_policies')->where('audience',$audience)->where('status','published')
                    ->whereNull('congress_edition_id')->orderByDesc('version')->first(['title','version','content']);
                if ($policy) $policies->push(['audience'=>$audience,'title'=>$policy->title,'version'=>(int)$policy->version,'content'=>$policy->content]);
            }
        }
        return Inertia::render('welcome', [
            'edition' => $edition ? [
                'number'=>(int)$edition->edition_number, 'year'=>(int)$edition->year, 'title'=>$edition->title,
                'theme'=>$edition->theme,'is_qa'=>str_starts_with($edition->slug, 'qa-'),'description'=>$edition->description,
                'host'=>$edition->host_institution,'venue'=>$edition->venue,'venue_address'=>$edition->venue_address,
                'start_date'=>$edition->start_date,'end_date'=>$edition->end_date,'status'=>$edition->status,
            ] : null,
            'registration' => $registration, 'schedule' => $schedule, 'competitions' => $competitions,
            'publicPolicies' => $policies,
            'individualAvailable' => app(\App\Services\IndividualRegistration::class)->configuration() !== null,
        ]);
    }
}
