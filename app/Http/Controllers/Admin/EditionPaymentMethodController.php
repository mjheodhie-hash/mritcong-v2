<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EditionSetting;
use App\Models\EditionPaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class EditionPaymentMethodController extends Controller
{
    private const TYPES = ['bank_transfer', 'e_wallet', 'cash', 'other'];
    private const FIELDS = ['method_type','provider_name','account_name','account_number','instructions','is_active','sort_order'];

    private function settings(int $edition)
    {
        return EditionSetting::forEdition($edition)->orderByDesc('version')->get();
    }

    private function methods(?EditionSetting $setting)
    {
        return $setting ? $setting->editionPaymentMethods()->orderBy('sort_order')->orderBy('id')->get() : collect();
    }

    private function revision(object $event, ?EditionSetting $setting, $methods): string
    {
        return hash('sha256', json_encode([(array) $event, $setting?->getAttributes(), $methods->map(fn ($m) => $m->getAttributes())->all()], JSON_THROW_ON_ERROR));
    }

    public function show(Request $request, int $edition)
    {
        $event = DB::table('congress_editions')->where('id', $edition)->first();
        abort_unless($event, 404);
        $rows = $this->settings($edition);
        $draft = $rows->first(fn ($s) => $s->status->value === 'draft');
        $selected = $request->filled('version') ? $rows->first(fn ($s) => (string) $s->version === $request->query('version')) : ($draft ?? $rows->first(fn ($s) => $s->status->value === 'published') ?? $rows->first());
        abort_if($request->filled('version') && !$selected, 404);
        $methods = $this->methods($selected);
        return Inertia::render('admin/edition-payment-methods', [
            'edition' => ['id' => $event->id, 'title' => $event->title, 'status' => $event->status],
            'selectedVersion' => $selected?->version, 'selectedStatus' => $selected?->status->value,
            'draftVersion' => $draft?->version,
            'versions' => $rows->map(fn ($s) => ['version' => $s->version, 'status' => $s->status->value])->values(),
            'editable' => in_array($event->status, ['draft','published'], true) && $selected && $draft && $selected->id === $draft->id && $rows->filter(fn ($s) => $s->status->value === 'draft')->count() === 1,
            'revision' => $this->revision($event, $selected, $methods),
            'methods' => $methods->map(fn ($m) => array_merge($m->only(['id', ...self::FIELDS]), ['qr_url' => $m->payment_qr_path ? route('admin.editions.payment-methods.qr', [$edition, $m->id]) : null]))->values(),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'revision' => ['required','string','size:64'], 'reason' => ['required','string','max:1000'],
            'password' => ['required','current_password'], 'confirmed' => ['accepted'],
            'method_type' => ['required','in:'.implode(',', self::TYPES)],
            'provider_name' => ['required','string','max:255'],
            'account_name' => ['nullable','string','max:255'], 'account_number' => ['nullable','string','max:255'],
            'instructions' => ['nullable','string','max:10000'], 'is_active' => ['required','boolean'],
            'sort_order' => ['required','integer','between:0,10000'],
            'qr' => ['nullable','file','max:5120'],
            'remove_qr' => ['required','boolean'],
        ]);
    }

    private function storeQr(Request $request): string
    {
        if (!extension_loaded('gd')) throw ValidationException::withMessages(['qr' => 'The PHP GD extension must be enabled before uploading QR images.']);
        $file = $request->file('qr');
        $bytes = file_get_contents($file->getRealPath());
        if(is_string($bytes))$bytes=\App\Services\RasterUploads::normalizedInput($bytes,'qr');
        $info = $bytes === false ? false : @getimagesizefromstring($bytes);
        if (!$info || !\App\Services\RasterUploads::supports($info[2]) || $info[0] < 64 || $info[1] < 64 || $info[0] > 2048 || $info[1] > 2048) {
            throw ValidationException::withMessages(['qr' => 'Upload a valid JPEG, PNG, GIF, BMP, WebP, AVIF, TIFF or HEIC/HEIF QR image (64–2048 pixels per side).']);
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) throw ValidationException::withMessages(['qr' => 'The image could not be decoded.']);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        try { $ok = imagepng($image); } finally { $png = ob_get_clean(); unset($image); }
        if (!$ok || !$png || strlen($png) > 16777216) throw ValidationException::withMessages(['qr' => 'The normalized image could not be prepared.']);
        $path = 'payment-qr/'.Str::uuid().'.png';
        if (!Storage::disk('local')->put($path, $png)) throw ValidationException::withMessages(['qr' => 'Private QR storage failed. No method was saved.']);
        return $path;
    }

    private function auditSnapshot(EditionPaymentMethod $method): array
    {
        // Account identifiers and free-text instructions are not duplicated in audit records.
        return array_merge($method->only(['method_type','provider_name','is_active','sort_order','edition_setting_id']), [
            'account_name_present' => filled($method->account_name), 'account_number_present' => filled($method->account_number),
            'configuration_fingerprint' => hash_hmac('sha256', json_encode($method->only([...self::FIELDS,'payment_qr_path']), JSON_THROW_ON_ERROR), (string) config('app.key')),
            'qr_present' => filled($method->payment_qr_path),
        ]);
    }

    public function store(Request $request, int $edition) { return $this->save($request, $edition, null); }
    public function update(Request $request, int $edition, int $method) { return $this->save($request, $edition, $method); }

    private function save(Request $request, int $edition, ?int $id)
    {
        $v = $this->validated($request);
        if ($request->hasFile('qr') && ($v['method_type']!=='e_wallet' || strtolower(trim($v['provider_name']))!=='gcash')) throw ValidationException::withMessages(['qr'=>'Only the GCash payment method supports a payment QR image.']);
        if ($request->hasFile('qr') && $request->boolean('remove_qr')) throw ValidationException::withMessages(['qr' => 'Choose either replace or remove, not both.']);
        if ($request->boolean('is_active')) {
            if (in_array($v['method_type'], ['bank_transfer','e_wallet'], true) && (blank($v['account_name'] ?? null) || blank($v['account_number'] ?? null))) throw ValidationException::withMessages(['account_number' => 'Active bank and wallet methods require the authorized receiving account name and identifier.']);
            if (blank($v['instructions'] ?? null)) throw ValidationException::withMessages(['instructions' => 'Active methods require payment instructions.']);
        }
        DB::transaction(function () use ($request, $edition, $id, $v) {
            abort_unless(DB::table('users')->where('id', $request->user()->id)->where('account_type','super_admin')->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first(), 403);
            $event = DB::table('congress_editions')->where('id', $edition)->lockForUpdate()->first();
            abort_unless($event,404);
            abort_unless(in_array($event->status,['draft','published'],true),403,'Archived editions are read-only.');
            $drafts = $this->settings($edition)->filter(fn ($s) => $s->status->value === 'draft');
            abort_unless($drafts->count() === 1,409,'Save exactly one settings draft first.');
            $draft = $drafts->first();
            $methods = $this->methods($draft);
            if (!hash_equals($this->revision($event,$draft,$methods),$v['revision'])) throw ValidationException::withMessages(['revision' => 'The configuration changed. Reload before saving.']);
            $method = $id === null ? new EditionPaymentMethod : $methods->firstWhere('id',$id);
            abort_unless($method,404);
            if ($id === null && $methods->count() >= 50) throw ValidationException::withMessages(['provider_name' => 'A settings version may contain at most 50 payment methods.']);
            $before = $id === null ? null : $this->auditSnapshot($method);
            $values = array_intersect_key($v,array_flip(self::FIELDS));
            foreach (['account_name','account_number','instructions'] as $field) $values[$field] = $v[$field] ?? null;
            $values['is_active'] = $request->boolean('is_active');
            $values['edition_setting_id'] = $draft->id;
            $values['sort_order'] = (int) $v['sort_order'];
            if ($request->hasFile('qr')) $values['payment_qr_path'] = $this->storeQr($request);
            elseif ($request->boolean('remove_qr') || $v['method_type']!=='e_wallet' || strtolower(trim($v['provider_name']))!=='gcash') $values['payment_qr_path'] = null;
            // QR files are immutable. Old files are retained for published versions and rollback.
            $method->forceFill($values)->save();
            DB::table('audit_logs')->insert([
                'public_id' => (string) Str::uuid(), 'congress_edition_id' => $edition, 'actor_user_id' => $request->user()->id,
                'actor_type' => 'personnel', 'actor_role' => 'super_admin', 'module' => 'editions',
                'action' => $id === null ? 'edition.payment_method_created' : 'edition.payment_method_updated', 'subject_type' => 'edition_payment_method', 'subject_id' => (string) $method->id,
                'result' => 'success', 'before_values' => $before ? json_encode($before,JSON_THROW_ON_ERROR) : null, 'after_values' => json_encode($this->auditSnapshot($method),JSON_THROW_ON_ERROR),
                'reason' => $v['reason'], 'occurred_at' => now(),
            ]);
        });
        return redirect()->route('admin.editions.payment-methods.show',$edition);
    }

    public function qr(int $edition, int $method)
    {
        $row = EditionPaymentMethod::query()->whereKey($method)->whereHas('editionSetting',fn ($q) => $q->where('congress_edition_id',$edition))->firstOrFail();
        $path = $row->payment_qr_path;
        abort_unless(is_string($path) && preg_match('/\Apayment-qr\/[a-f0-9-]{36}\.png\z/D',$path),404);
        abort_unless(Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->response($path,'payment-qr.png',['Content-Type'=>'image/png','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'],'inline');
    }
}
