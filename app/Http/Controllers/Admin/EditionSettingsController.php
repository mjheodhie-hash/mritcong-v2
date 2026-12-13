<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EditionSetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class EditionSettingsController extends Controller
{
    private const SWITCHES = [
        'public_individual_enabled', 'public_bulk_enabled', 'public_competition_enabled',
        'internal_participant_enabled', 'internal_competition_enabled', 'walk_in_enabled',
        'allow_other_institutions', 'early_bird_enabled', 'bulk_promo_enabled', 'early_bird_bulk_promo_stackable',
        'individual_substitution_enabled', 'bulk_substitution_enabled', 'payment_resubmission_enabled',
        'evaluation_enabled', 'certificate_generation_enabled',
        'certificate_delivery_enabled', 'approval_email_enabled',
    ];
    private const PERIODS = ['individual', 'bulk', 'competition', 'early_bird', 'evaluation'];
    private const POLICIES = ['registration_terms', 'no_refund_policy', 'substitution_policy'];
    private const NUMBERS = ['minimum_bulk_size', 'maximum_bulk_size', 'promo_paid_slots', 'promo_free_slots', 'roster_max_rows'];
    private const LIMITS = ['roster_max_bytes', 'receipt_max_bytes', 'supporting_document_max_bytes', 'image_max_bytes'];

    private function rows(int $edition)
    {
        return EditionSetting::forEdition($edition)->orderByDesc('version')->get();
    }

    private function revision(object $edition, $rows): string
    {
        return hash('sha256', json_encode([(array) $edition, $rows->map(fn ($row) => [$row->getAttributes(), ...array_map(fn ($relation) => $row->$relation()->orderBy('id')->get()->map(fn ($child) => $child->getAttributes())->all(), ['editionPaymentMethods', 'editionInstitutions', 'editionScheduleItems'])])->all()], JSON_THROW_ON_ERROR));
    }

    private function fields(?EditionSetting $row): array
    {
        $data = [];
        foreach (self::SWITCHES as $key) {
            $data[$key] = $key === 'walk_in_enabled' ? false : (bool) ($row?->$key ?? false);
        }
        foreach (['regular_fee', 'early_bird_fee'] as $key) {
            $cents = $row?->{$key.'_centavos'};
            $data[$key] = $cents === null ? '' : sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
        }
        foreach (['minimum_bulk_size' => 2, 'maximum_bulk_size' => null, 'promo_paid_slots' => 30, 'promo_free_slots' => 1, 'roster_max_rows' => 500] as $key => $default) {
            $data[$key] = (string) ($row?->$key ?? $default);
        }
        foreach (['roster_max_bytes' => 2097152, 'receipt_max_bytes' => 5242880, 'supporting_document_max_bytes' => 10485760, 'image_max_bytes' => 5242880] as $key => $default) {
            $data[$key] = (string) ($row?->$key ?? $default);
        }
        $data['participant_fields'] = $row?->participant_fields ?? [];
        $data['promo_basis'] = $row?->promo_basis ?? 'paying_slots';
        foreach (self::POLICIES as $key) {
            $data[$key] = $row?->$key ?? '';
        }
        foreach ($this->dates() as $key) {
            $data[$key] = $row?->$key?->setTimezone('Asia/Manila')->format('Y-m-d\TH:i') ?? '';
        }
        return $data;
    }

    private function dates(): array
    {
        $dates = ['substitution_closes_at'];
        foreach (self::PERIODS as $period) {
            $dates[] = $period.($period === 'early_bird' ? '_starts_at' : '_opens_at');
            $dates[] = $period.($period === 'early_bird' ? '_ends_at' : '_closes_at');
        }
        return $dates;
    }

    public function show(int $edition)
    {
        $event = DB::table('congress_editions')->where('id', $edition)->first();
        abort_unless($event, 404);
        $rows = $this->rows($edition);
        $draft = $rows->first(fn ($row) => $row->status->value === 'draft');
        $published = $rows->first(fn ($row) => $row->status->value === 'published');
        $selected = $draft ?? $published ?? $rows->first();
        return Inertia::render('admin/edition-settings', [
            'edition' => ['id' => $event->id, 'title' => $event->title, 'status' => $event->status, 'capacity' => $event->capacity, 'congress_date' => $event->congress_date, 'legacy_attendance_window' => $event->status === 'archived' ? $selected?->legacy_attendance_window : null],
            'revision' => $this->revision($event, $rows),
            'draftVersion' => $draft?->version, 'publishedVersion' => $published?->version,
            'selectedVersion' => $selected?->version,
            'automaticRegistration' => (bool) ($selected?->automatic_registration ?? false),
            'values' => $this->fields($selected),
            'readiness' => ['questionnaire' => DB::table('evaluation_versions')->where('congress_edition_id',$edition)->where('status','published')->exists(), 'artwork' => DB::table('certificate_templates')->where('congress_edition_id',$edition)->where('status','published')->exists(), 'mail' => $event->is_current && app(\App\Services\CongressDelivery::class)->ready()],
            'versions' => $rows->map(fn ($row) => ['version' => $row->version, 'status' => $row->status->value, 'published_at' => $row->published_at?->setTimezone('Asia/Manila')->format('Y-m-d H:i:s')])->values(),
        ]);
    }

    private function locked(Request $request, int $edition): array
    {
        abort_unless(DB::table('users')->where('id', $request->user()->id)->where('account_type', 'super_admin')->where('is_active', true)->whereNotNull('email_verified_at')->lockForUpdate()->first(), 403);
        $event = DB::table('congress_editions')->where('id', $edition)->lockForUpdate()->first();
        abort_unless($event, 404);
        abort_unless(in_array($event->status, ['draft', 'published'], true), 403, 'Archived editions are read-only.');
        $rows = $this->rows($edition);
        if (!hash_equals($this->revision($event, $rows), (string) $request->input('revision'))) {
            throw ValidationException::withMessages(['revision' => 'Settings changed. Reload before saving.']);
        }
        if ($rows->filter(fn ($row) => $row->status->value === 'draft')->count() > 1) {
            throw ValidationException::withMessages(['revision' => 'Multiple draft versions exist. Resolve them before editing.']);
        }
        return [$event, $rows];
    }

    private function validateSettings(Request $request): array
    {
        // The compact editor uses fixed platform limits and one group discount basis.
        // Legacy requests remain supported for existing administrative integrations.
        if ($request->boolean('compact_registration')) {
            $notice = app(\App\Services\RegistrationPrivacy::class)->unified();
            if (!app(\App\Services\RegistrationPrivacy::class)->valid($notice)) {
                throw ValidationException::withMessages(['registration_terms' => 'Publish the Public Privacy Notice first.']);
            }
            $request->merge([
                'automatic_registration' => true, 'automatic_pricing' => true,
                'early_bird_starts_at' => null, 'minimum_bulk_size' => 2, 'maximum_bulk_size' => null,
                'promo_basis' => 'total_slots', 'roster_max_rows' => 500,
                'roster_max_bytes' => 2097152, 'receipt_max_bytes' => 5242880,
                'supporting_document_max_bytes' => 5242880, 'image_max_bytes' => 5242880,
                'registration_terms' => $notice->content, 'no_refund_policy' => $notice->content,
                'substitution_policy' => $notice->content,
                'individual_substitution_enabled' => true, 'bulk_substitution_enabled' => true,
                'payment_resubmission_enabled' => true,
                'evaluation_enabled' => true, 'certificate_generation_enabled' => true,
                'certificate_delivery_enabled' => true, 'approval_email_enabled' => true,
                'substitution_closes_at' => null,
            ]);
        }
        $rules = ['revision' => ['required', 'string', 'size:64'],
            'regular_fee' => ['nullable', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/D'], 'early_bird_fee' => ['nullable', 'regex:/^\d{1,7}(?:\.\d{1,2})?$/D'],
            'promo_basis' => ['required', 'in:paying_slots,total_slots'],
            'automatic_registration' => ['sometimes', 'accepted'],
            'automatic_pricing' => ['sometimes', 'accepted'], 'compact_registration' => ['sometimes', 'accepted']];
        foreach (self::SWITCHES as $key) $rules[$key] = ['required', 'boolean'];
        foreach (self::NUMBERS as $key) $rules[$key] = [($key === 'maximum_bulk_size' || ($request->boolean('automatic_pricing') && in_array($key, ['promo_paid_slots','promo_free_slots'],true))) ? 'nullable' : 'required', 'integer', 'min:'.(in_array($key, ['minimum_bulk_size', 'maximum_bulk_size', 'roster_max_rows']) ? '2' : '1'), 'max:10000'];
        foreach (self::LIMITS as $key) $rules[$key] = ['required', 'integer', 'between:1024,52428800'];
        foreach (self::POLICIES as $key) $rules[$key] = ['nullable', 'string', 'max:20000'];
        foreach (['attendance_enabled','attendance_opens_at','attendance_closes_at'] as $key) $rules[$key] = ['prohibited'];
        foreach ($this->dates() as $key) $rules[$key] = ['nullable', 'date_format:Y-m-d\TH:i'];
        $v = $request->validate($rules);
        $questions = $request->has('participant_fields') ? \App\Services\RegistrationQuestions::normalize($request->input('participant_fields')) : null;
        $out = ['currency' => 'PHP', 'promo_basis' => $v['promo_basis']];
        if ($request->boolean('compact_registration')) $out['email_options'] = ['automatic_readiness'=>true];
        if ($request->has('automatic_registration')) $out['automatic_registration'] = true;
        if ($questions !== null) $out['participant_fields'] = $questions ?: null;
        foreach (self::SWITCHES as $key) $out[$key] = $request->boolean($key);
        foreach ([...self::NUMBERS, ...self::LIMITS] as $key) $out[$key] = isset($v[$key]) ? (int) $v[$key] : null;
        foreach (self::POLICIES as $key) $out[$key] = $v[$key] ?? null;
        foreach (['regular_fee', 'early_bird_fee'] as $key) {
            $amount = $v[$key] ?? null;
            $parts = explode('.', (string) $amount);
            $out[$key.'_centavos'] = $amount === null ? null : (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
        }
        foreach ($this->dates() as $key) $out[$key] = isset($v[$key]) ? CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $v[$key], 'Asia/Manila')->utc() : null;
        if (!empty($out['automatic_registration'])) {
            foreach (['individual','bulk','competition'] as $kind) {
                $out['public_'.$kind.'_enabled'] = true;
                $out[$kind.'_opens_at'] = null;
            }
            $out['competition_closes_at'] = null;
            $out['internal_participant_enabled'] = true;
            $out['internal_competition_enabled'] = true;
        }
        // New editor uses optional fee/period and threshold/free-slot fields, not switches.
        // Existing published settings and historical registration fee snapshots are untouched.
        if ($request->boolean('automatic_pricing')) {
            $out['early_bird_enabled'] = $out['early_bird_fee_centavos'] !== null || $out['early_bird_starts_at'] !== null || $out['early_bird_ends_at'] !== null;
            $out['bulk_promo_enabled'] = $out['promo_paid_slots'] !== null || $out['promo_free_slots'] !== null;
            if ($out['bulk_promo_enabled'] && ($out['promo_paid_slots'] === null || $out['promo_free_slots'] === null)) {
                throw ValidationException::withMessages(['promo_paid_slots'=>'Enter both the group threshold and free slots, or leave both blank.']);
            }
            $out['promo_paid_slots'] ??= 30;
            $out['promo_free_slots'] ??= 1;
            $out['early_bird_bulk_promo_stackable'] = $out['early_bird_enabled'] && $out['bulk_promo_enabled'];
        }
        // Retain the database column for historical settings only.
        $out['walk_in_enabled'] = false;
        $errors = [];
        if ($out['minimum_bulk_size'] > $out['roster_max_rows'] || ($out['maximum_bulk_size'] !== null && ($out['maximum_bulk_size'] < $out['minimum_bulk_size'] || $out['maximum_bulk_size'] > $out['roster_max_rows']))) $errors['maximum_bulk_size'] = 'Bulk sizes must be ordered and within the roster row limit.';
        if ($out['promo_basis'] === 'total_slots' && $out['promo_free_slots'] >= $out['promo_paid_slots']) $errors['promo_free_slots'] = 'Free slots must be fewer than the total slot threshold.';
        if ($out['early_bird_enabled'] && ($out['regular_fee_centavos'] === null || $out['early_bird_fee_centavos'] === null || $out['early_bird_fee_centavos'] > $out['regular_fee_centavos'] || !$out['early_bird_ends_at'])) $errors['early_bird_fee'] = 'Early bird requires a regular fee, a fee no higher than regular, and an end time.';
        foreach (self::PERIODS as $p) {
            $start = $p.($p === 'early_bird' ? '_starts_at' : '_opens_at');
            $end = $p.($p === 'early_bird' ? '_ends_at' : '_closes_at');
            if ($out[$start] && $out[$end] && $out[$end]->lt($out[$start])) $errors[$end] = 'Closing time cannot precede opening time.';
        }
        if ($request->boolean('compact_registration') && (($out['evaluation_opens_at'] === null) !== ($out['evaluation_closes_at'] === null) || ($out['evaluation_opens_at'] && $out['evaluation_opens_at']->gte($out['evaluation_closes_at'])))) $errors['evaluation_closes_at'] = 'Set both evaluation dates with closing time after opening, or leave both blank.';
        if ($request->boolean('compact_registration') && $out['early_bird_ends_at'] &&
            (($out['individual_closes_at'] && $out['early_bird_ends_at']->gt($out['individual_closes_at'])) ||
             ($out['bulk_closes_at'] && $out['early_bird_ends_at']->gt($out['bulk_closes_at'])))) {
            $errors['early_bird_ends_at'] = 'Early-bird deadline must be on or before both registration deadlines.';
        }
        if ($out['certificate_delivery_enabled'] && !$out['certificate_generation_enabled']) $errors['certificate_delivery_enabled'] = 'Delivery requires certificate generation.';
        if ($out['early_bird_bulk_promo_stackable'] && (!$out['early_bird_enabled'] || !$out['bulk_promo_enabled'])) $errors['early_bird_bulk_promo_stackable'] = 'Enable both early bird and bulk promotion first.';
        if ($errors) throw ValidationException::withMessages($errors);
        return $out;
    }

    private function audit(Request $request, EditionSetting $row, string $action, ?array $before): void
    {
        DB::table('audit_logs')->insert([
            'public_id' => (string) Str::uuid(), 'congress_edition_id' => $row->congress_edition_id,
            'actor_user_id' => $request->user()->id, 'actor_type' => 'personnel', 'actor_role' => 'super_admin',
            'module' => 'editions', 'action' => $action, 'subject_type' => 'edition_setting', 'subject_id' => (string) $row->id,
            'result' => 'success', 'before_values' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_values' => json_encode($this->fields($row) + ['version' => $row->version, 'status' => $row->status->value], JSON_THROW_ON_ERROR),
            'reason' => null, 'occurred_at' => now(),
        ]);
    }

    public function save(Request $request, int $edition)
    {
        $values = $this->validateSettings($request);
        DB::transaction(function () use ($request, $edition, $values) {
            [, $rows] = $this->locked($request, $edition);
            $draft = $rows->first(fn ($r) => $r->status->value === 'draft');
            $before = $draft ? $this->fields($draft) + ['version' => $draft->version, 'status' => 'draft'] : null;
            $source = null;
            if (!$draft) {
                $source = $rows->first(fn ($r) => $r->status->value === 'published') ?? $rows->first();
                $draft = $source ? $source->replicate(['published_at', 'published_by', 'retired_at', 'legacy_attendance_window']) : new EditionSetting;
                $draft->forceFill(['congress_edition_id' => $edition, 'version' => ((int) $rows->max('version')) + 1, 'status' => 'draft', 'created_by' => $request->user()->id, 'published_at' => null, 'published_by' => null, 'retired_at' => null]);
            }
            if ($draft->automatic_registration && empty($values['automatic_registration'])) {
                throw ValidationException::withMessages(['revision'=>'Reload this edition and save its deadline-based settings.']);
            }
            $draft->forceFill($values)->save();
            // Preserve version-specific children while keeping prior versions immutable.
            if ($source) {
                foreach (['editionPaymentMethods', 'editionInstitutions', 'editionScheduleItems'] as $relation) {
                    foreach ($source->$relation()->get() as $child) {
                        $child->replicate()->forceFill(['edition_setting_id' => $draft->id])->save();
                    }
                }
            }
            $this->audit($request, $draft, 'edition.settings_draft_saved', $before);
        });
        \App\Services\WorkspaceNotice::success('Congress settings saved as a draft.');
        return redirect()->route('admin.editions.settings.show', $edition);
    }

    public function publish(Request $request, int $edition)
    {
        $request->validate(['revision' => ['required', 'string', 'size:64'], 'confirmed' => ['accepted']]);
        DB::transaction(function () use ($request, $edition) {
            [$event, $rows] = $this->locked($request, $edition);
            $draft = $rows->first(fn ($r) => $r->status->value === 'draft');
            abort_unless($draft, 409, 'Save a draft first.');
            if ($draft->walk_in_enabled) throw ValidationException::withMessages(['confirmed'=>'Save the settings again before publishing. Walk-in registration is not allowed.']);
            if ($draft->internal_participant_enabled && ($draft->minimum_bulk_size>500 || $draft->regular_fee_centavos === null || blank($draft->registration_terms) || blank($draft->no_refund_policy))) {
                throw ValidationException::withMessages(['confirmed'=>'Internal registration requires a configured fee (0 for free), registration terms and refund policy.']);
            }
            if ($draft->automatic_registration) {
                foreach (['individual','bulk'] as $kind) {
                    $deadline = $draft->{$kind.'_closes_at'};
                    if (!$deadline || $deadline->setTimezone('Asia/Manila')->toDateString() > $event->congress_date) throw ValidationException::withMessages(['confirmed'=>'Set both registration deadlines on or before the congress date.']);
                }
                if ($draft->regular_fee_centavos > 0 && \App\Services\PaymentMethods::available((int)$draft->id)->isEmpty()) throw ValidationException::withMessages(['confirmed'=>'Paid registration requires a configured payment method.']);
            }
            if (!$draft->automatic_registration && $draft->public_individual_enabled && (!$draft->individual_opens_at || !$draft->individual_closes_at || $draft->individual_opens_at >= $draft->individual_closes_at || $draft->regular_fee_centavos === null || blank($draft->registration_terms) || blank($draft->no_refund_policy))) {
                throw ValidationException::withMessages(['confirmed'=>'Individual Registration needs an opening and closing time, a configured fee (0 for free), registration terms and a refund policy.']);
            }
            if (!$draft->automatic_registration && $draft->public_bulk_enabled && (!$draft->bulk_opens_at || !$draft->bulk_closes_at || $draft->bulk_opens_at >= $draft->bulk_closes_at || $draft->regular_fee_centavos === null || blank($draft->registration_terms) || blank($draft->no_refund_policy) || $draft->minimum_bulk_size>500)) {
                throw ValidationException::withMessages(['confirmed'=>'Bulk Registration needs valid opening and closing times, a configured fee (0 for free), terms, a refund policy and a supported group size (maximum 500 rows).']);
            }
            if (!$draft->automatic_registration && $draft->internal_competition_enabled && !DB::table('competition_versions')->where('congress_edition_id',$edition)->where('status','published')->whereNotNull('fee_centavos')->exists()) throw ValidationException::withMessages(['confirmed'=>'Internal competition registration needs published mechanics.']);
            if (!$draft->automatic_registration && $draft->public_competition_enabled && (!$draft->competition_opens_at || !$draft->competition_closes_at || $draft->competition_opens_at >= $draft->competition_closes_at || !DB::table('competition_versions')->where('congress_edition_id',$edition)->where('status','published')->whereNotNull('fee_centavos')->exists())) {
                throw ValidationException::withMessages(['confirmed'=>'Competition Registration requires published competition mechanics with configured fees and valid opening and closing times.']);
            }
            if (($draft->public_competition_enabled || $draft->internal_competition_enabled) && DB::table('competition_versions')->where('congress_edition_id',$edition)->where('status','published')->where('fee_centavos','>',0)->exists() && \App\Services\PaymentMethods::available((int)$draft->id)->isEmpty()) {
                throw ValidationException::withMessages(['confirmed'=>'Paid competition registration requires an active payment method with instructions.']);
            }
            if (($draft->bulk_substitution_enabled || $draft->individual_substitution_enabled) && ((!(($draft->email_options['automatic_readiness'] ?? false) === true) && !$draft->substitution_closes_at) || blank($draft->substitution_policy) || blank($draft->no_refund_policy))) {
                throw ValidationException::withMessages(['confirmed'=>'Attendee replacements require the applicable published rules. Older settings also require their original cutoff.']);
            }
            // Automatic workflows remain subject to their own runtime prerequisites.
            // Saving registration configuration must not depend on a current edition or active mail.
            $automaticReadiness = ($draft->email_options['automatic_readiness'] ?? false) === true;
            if ($automaticReadiness) {
                $notice = app(\App\Services\RegistrationPrivacy::class)->unified();
                if (!app(\App\Services\RegistrationPrivacy::class)->valid($notice) || $draft->registration_terms !== $notice->content || $draft->no_refund_policy !== $notice->content || $draft->substitution_policy !== $notice->content) {
                    throw ValidationException::withMessages(['confirmed'=>'The public notice changed. Save registration configuration again before publishing.']);
                }
            }
            if (!$automaticReadiness && $draft->evaluation_enabled && (!$draft->evaluation_opens_at || !$draft->evaluation_closes_at || $draft->evaluation_opens_at >= $draft->evaluation_closes_at || !DB::table('evaluation_versions')->where('congress_edition_id',$edition)->where('status','published')->exists())) {
                throw ValidationException::withMessages(['confirmed'=>'Evaluation needs a published questionnaire and valid opening and closing times.']);
            }
            if (!$automaticReadiness && $draft->certificate_generation_enabled && !DB::table('certificate_templates')->where('congress_edition_id',$edition)->where('status','published')->exists()) {
                throw ValidationException::withMessages(['confirmed'=>'Certificate generation requires published artwork.']);
            }
            if (!$automaticReadiness && ($draft->approval_email_enabled || $draft->certificate_delivery_enabled) && !app(\App\Services\CongressDelivery::class)->ready()) {
                throw ValidationException::withMessages(['confirmed'=>'Email delivery requires an enabled, secure HTTPS deployment with configured email provider and database queue.']);
            }
            $previous = $rows->first(fn ($r) => $r->status->value === 'published');
            if ($previous) {
                $before = $this->fields($previous) + ['version' => $previous->version, 'status' => 'published'];
                $previous->forceFill(['status' => 'retired', 'retired_at' => now()])->save();
                $this->audit($request, $previous, 'edition.settings_retired', $before);
            }
            $before = $this->fields($draft) + ['version' => $draft->version, 'status' => 'draft'];
            $draft->forceFill(['status' => 'published', 'published_at' => now(), 'published_by' => $request->user()->id])->save();
            $this->audit($request, $draft, 'edition.settings_published', $before);
        });
        \App\Services\WorkspaceNotice::success('Congress settings published.');
        return redirect()->route('admin.editions.settings.show', $edition);
    }
}
