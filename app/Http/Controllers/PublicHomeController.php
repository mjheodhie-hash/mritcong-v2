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
            ->where('status', 'published')->where('is_current', true)
            ->when(app()->isProduction(), fn($q) => $q->where('slug','not like','qa-%'))->first();
        $edition ??= DB::table('congress_editions')->where('status', 'archived')->where('slug', 'not like', 'qa-%')
            ->orderByRaw("COALESCE(congress_date, (legacy_date_range->>'end_date')::date, (legacy_date_range->>'start_date')::date) DESC NULLS LAST")->orderByDesc('edition_number')->first();
        $setting = $edition ? EditionSetting::forEdition($edition->id)->published()->orderByDesc('version')->first() : null;
        $current = $edition && $edition->status === 'published' && $edition->is_current;
        $eligible = $current && $edition->congress_date && $edition->congress_date >= $now->toDateString();
        $registration = [];
        foreach (['individual', 'bulk', 'competition'] as $kind) {
            $opens = $setting?->{$kind.'_opens_at'};
            $closes = $setting?->{$kind.'_closes_at'};
            $state = !$eligible ? ($edition && $edition->status === 'archived' ? 'archived' : 'closed') :
                (!$setting ? 'not_configured' : (!$setting->{'public_'.$kind.'_enabled'} ? 'closed' :
                    ($opens && $now->lt($opens) ? 'scheduled' : ($closes && $now->gte($closes) ? 'closed' : 'configured_open'))));
            if ($eligible && $setting?->automatic_registration) {
                $opens = null;
                if ($kind === 'competition') {
                    $closes = null;
                    $state = app(CompetitionController::class)->publicAvailable($edition) ? 'configured_open' : 'closed';
                } else {
                    $state = !$closes ? 'not_configured' : ($now->gte($closes) ? 'closed' : (app(\App\Services\IndividualRegistration::class)->configuration(false,$kind) ? 'configured_open' : 'not_configured'));
                }
            }
            // Actual registration endpoints independently validate readiness.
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
        $privacy = app(\App\Services\RegistrationPrivacy::class);
        $unified = $privacy->unified();
        if ($unified) {
            if ($privacy->valid($unified)) $policies->push(['audience'=>'registration','title'=>$unified->title,'version'=>(int)$unified->version,'content'=>$unified->content]);
        } elseif ($edition) {
            foreach (['participant','representative'] as $audience) {
                $policy = $current ? $privacy->resolve($edition->id,$audience) : DB::table('privacy_policies')->where('audience',$audience)->where('status','published')->where('title','!=',\App\Services\RegistrationPrivacy::LEGACY_COMBINED_TITLE)->where('congress_edition_id',$edition->id)->orderByDesc('version')->first();
                if ($privacy->valid($policy)) $policies->push(['audience'=>$audience,'title'=>$policy->title,'version'=>(int)$policy->version,'content'=>$policy->content]);
            }
        }
        $custom=app(\App\Services\SystemCustomization::class);
        $brand=$edition && $edition->status==='archived'
            ? $custom->scope('branding_versions',(int)$edition->id)->where('status','published')->first()
            : $custom->branding($edition?(int)$edition->id:null);
        return Inertia::render('welcome', [
            'bannerUrl'=>\App\Services\SystemCustomization::mediaUrl($brand,'banner'),
            'organizers'=>\App\Services\SystemCustomization::organizers($brand),
            'organizerContact'=>\App\Services\SystemCustomization::organizerContact($brand),
            'edition' => $edition ? [
                'number'=>(int)$edition->edition_number, 'year'=>(int)$edition->year, 'title'=>$edition->title,
                'theme'=>$edition->theme,'is_qa'=>str_starts_with($edition->slug, 'qa-'),'description'=>$edition->description,
                'host'=>$edition->host_institution,'venue'=>$edition->venue,'venue_address'=>$edition->venue_address,
                'congress_date' => $edition->congress_date, 'legacy_date_range' => $edition->legacy_date_range ? json_decode($edition->legacy_date_range, true, 512, JSON_THROW_ON_ERROR) : null,'status'=>$edition->status,
            ] : null,
            'registration' => $registration, 'schedule' => $schedule, 'competitions' => $competitions,
            'publicPolicies' => $policies,
            'individualAvailable' => app(\App\Services\IndividualRegistration::class)->configuration() !== null,
        ]);
    }
}
