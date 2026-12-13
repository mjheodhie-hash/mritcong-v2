<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Congress Evaluation</title><link rel="icon" href="/brand/current/icon"><style>body{margin:0;background:#f8faf6;color:#032902;font:16px/1.6 system-ui,sans-serif}main{max-width:680px;margin:24px auto;padding:24px;background:white;border:1px solid #d4ded1;border-radius:16px}h1{line-height:1.2}main{overflow-wrap:anywhere}fieldset{min-width:0;border:1px solid #d4ded1;border-radius:10px;margin:16px 0;padding:16px}label{display:block}input:not([type=radio]):not([type=checkbox]),textarea{box-sizing:border-box;width:100%;padding:10px;border:1px solid #879d83;border-radius:8px;font:inherit}button{background:#176d02;color:white;border:0;border-radius:8px;padding:12px 18px;font:inherit;cursor:pointer}.scale{display:flex;gap:16px;flex-wrap:wrap}@media(max-width:720px){main{margin:12px;padding:18px}}</style>
@include('shared.brand-style')
<style>body{background:var(--background,#f8faf6);color:var(--foreground,#032902)}main{background:var(--card,#fff)}button{background:var(--primary,#176d02)}a{color:var(--primary,#176d02)}@media print{body,main{background:white}}</style>
<style>main{box-sizing:border-box;box-shadow:0 8px 28px rgba(3,41,2,.06);overflow-wrap:anywhere}main>h1{margin:12px 0 6px;font-size:clamp(1.65rem,4vw,2.2rem);line-height:1.15}main h2{margin-top:1.5rem;line-height:1.3}main fieldset{min-width:0;padding:clamp(12px,3vw,20px)}main legend{font-weight:700;padding:0 5px}main label{margin-block:.65rem}main input:not([type=checkbox]):not([type=radio]),main select,main textarea{box-sizing:border-box;max-width:100%;font:inherit;border:1px solid var(--input,#879d83);border-radius:8px;padding:10px}main select{width:100%;background:var(--card,#fff);color:var(--foreground,#032902)}main button,main .mrit-action-link{display:inline-flex;align-items:center;justify-content:center;min-height:44px;box-sizing:border-box;font-weight:650;border-radius:8px;text-decoration:none}main .mrit-action-link{padding:9px 14px;border:1px solid var(--border,#d4ded1);background:var(--card,#fff);color:var(--primary,#176d02)}main .mrit-action-link:hover{background:var(--accent,#e7f2d5)}main :focus-visible{outline:2px solid var(--ring,#176d02);outline-offset:3px}main button:disabled{opacity:.5;cursor:not-allowed}main input[type=file]::file-selector-button{padding:7px 10px;margin-inline-end:8px;border:1px solid var(--border,#d4ded1);border-radius:6px;background:var(--muted,#eff3ec);color:var(--foreground,#032902);cursor:pointer}@media(max-width:560px){main .row{flex-wrap:wrap;align-items:stretch}main .row label{flex-basis:100%;min-width:0}main button,main .mrit-action-link{max-width:100%;white-space:normal}}</style></head><body><main><img src="/brand/current/logo" width="64" height="64" alt="MRITC"><h1>Congress Evaluation</h1><p>{{ $edition ?? 'No active congress' }}</p>
@if($done)<h2>Thank you!</h2><p>Your evaluation has been recorded.</p>
@if($certificateReady)<p><a class="mrit-action-link" href="/certificate/download">Download your certificate (PDF)</a>.
@if($registeredEmailVerified && !$deliveryEmail)Check your verified registration email if certificate delivery is enabled.
@else
 Email delivery requires a verified personal email.
@endif
@else
Your certificate is not available yet. Contact the registration committee if you need help.
@endif
</p>
@if($deliveryEmail)<fieldset><legend>Certificate delivery email</legend><p>{{ $deliveryEmail }}</p>
@if($deliveryVerified)<p>Email ownership verified. Email acceptance and inbox delivery are separate from verification.</p>
@else
<p>Verify this additional address before a certificate can be emailed to it. Your verified evaluation session still allows you to download your PDF when available.</p><form method="post" action="/evaluation/delivery/verify">
@csrf
<label for="verification_code">Verification code from email</label><input id="verification_code" name="verification_code" required minlength="32" maxlength="32" autocomplete="one-time-code" spellcheck="false"><p><button>Verify email</button></p></form><form method="post" action="/evaluation/delivery/request">
@csrf
<button>Request a new code</button></form><details><summary>Correct an unverified email address</summary><p>This cancels the previous code. The existing limit on verification emails still applies. Your evaluation and certificate name will not change.</p><form method="post" action="/evaluation/delivery/correct">
@csrf
<label for="correct_delivery_email">Correct email address</label><input type="email" id="correct_delivery_email" name="certificate_delivery_email" maxlength="254" required placeholder="e.g. juan@example.com"><label for="correct_delivery_email_confirmation">Confirm correct email address</label><input type="email" id="correct_delivery_email_confirmation" name="certificate_delivery_email_confirmation" maxlength="254" required placeholder="Re-enter the correct address"><button>Save corrected email</button></form></details>
@endif
</fieldset>
@elseif(!$registeredEmailVerified)<fieldset><legend>Add a certificate delivery email</legend><p>Enter and verify a personal delivery email to receive your certificate by email. Your verified evaluation session still allows you to download your PDF when available.</p><form method="post" action="/evaluation/delivery/correct">
@csrf
<label>Delivery email<input type="email" name="certificate_delivery_email" maxlength="254" required placeholder="e.g. juan@example.com"></label><label>Confirm delivery email<input type="email" name="certificate_delivery_email_confirmation" maxlength="254" required placeholder="Re-enter the address"></label><button>Save delivery email</button></form></fieldset>
@endif
@if(session('delivery_notice'))<p role="status">{{ session('delivery_notice') }}</p>
@endif
@elseif($version)<h2>{{ $version->title }}</h2><p style="white-space:pre-wrap">{{ $version->instructions }}</p>
@if($profile)<fieldset><legend>Your registration details</legend><p><strong>Registered name:</strong> {{ $profile['name'] }}<br><strong>Email:</strong> {{ $profile['email'] ?? 'Not supplied' }}<br><strong>Institution:</strong> {{ $profile['institution'] }}</p><p>Contact the Registration Committee to correct your registration details. You can choose the name printed on your certificate below.</p></fieldset>
@endif
<form method="post" action="/evaluation/submit">
@csrf
<input type="hidden" name="version_id" value="{{ $version->id }}"><fieldset><legend>Name on certificate</legend><label for="preferred_certificate_name">Preferred certificate name</label><input id="preferred_certificate_name" name="preferred_certificate_name" maxlength="255" value="{{ old('preferred_certificate_name',$profile['name']??'') }}" placeholder="e.g. Juan D. Cruz"><p>Use your own name as you want it printed. Leave blank to use your registered name. This will not change your registration details. Check the spelling before submitting.</p></fieldset><fieldset><legend>Certificate delivery email (optional)</legend><p>
@if($registeredEmailVerified) Leave blank to send the certificate to the personal email you verified.
@else
 Enter a personal delivery email to receive your certificate by email.
@endif
 If you choose another address, you must verify it after submitting the evaluation. Your registered email will not change. You can also download your PDF when available while signed in to this evaluation.</p><label for="certificate_delivery_email">Preferred delivery email</label><input type="email" id="certificate_delivery_email" name="certificate_delivery_email" maxlength="254" value="{{ old('certificate_delivery_email') }}" placeholder="e.g. juan@example.com"><label for="certificate_delivery_email_confirmation">Confirm preferred delivery email</label><input type="email" id="certificate_delivery_email_confirmation" name="certificate_delivery_email_confirmation" maxlength="254" placeholder="Re-enter your preferred email"></fieldset>
@foreach($questions as $q)<fieldset><legend>{{ $loop->iteration }}. {{ $q->prompt }} {{ $q->is_required ? "(Required)" : "(Optional)" }}</legend>
@if($q->question_type==='scale')<p>1 = Poor, 2 = Fair, 3 = Satisfactory, 4 = Very Satisfactory, 5 = Excellent</p><div class="scale">
@for($i=1;$i<=5;$i++)<label><input type="radio" name="answers[{{ $q->id }}]" value="{{ $i }}" @if($q->is_required) required @endif> {{ $i }}</label>
@endfor
</div>
@elseif(in_array($q->question_type,['single_choice','multiple_choice'],true))
@php($choices=json_decode($q->configuration,true)['options']??[])
@foreach($choices as $choice)<label><input type="{{ $q->question_type==='single_choice'?'radio':'checkbox' }}" name="answers[{{ $q->id }}]{{ $q->question_type==='multiple_choice'?'[]':'' }}" value="{{ $choice }}"
@if($q->question_type==='single_choice' && $q->is_required) required
@endif
> {{ $choice }}</label>
@endforeach

@elseif($q->question_type==='short_text')<input name="answers[{{ $q->id }}]" @if($q->is_required) required @endif maxlength="255" placeholder="Enter your answer">
@else
<textarea name="answers[{{ $q->id }}]" @if($q->is_required) required @endif maxlength="2000" rows="4" placeholder="Share your feedback"></textarea>
@endif
</fieldset>
@endforeach
<button>Submit evaluation</button></form>
@elseif($authorized)
<p>Evaluation is currently closed or unavailable.</p>
@else
<h2>Verify your email address</h2><p>Use the personal email address in your registration or group roster. We use it to confirm your identity, check attendance and deliver your certificate. A verification code is required before you can see the evaluation.</p><!-- Show the organizer-published notice before collecting a mailbox address. -->
@if($privacyPolicy)<details open><summary><strong>{{ $privacyPolicy->title }}</strong> (Version {{ $privacyPolicy->version }})</summary><div style="white-space:pre-wrap;overflow-wrap:anywhere">{!! \App\Services\PolicyContent::html($privacyPolicy->content) !!}</div></details><form method="post" action="/evaluation/email/request">
@csrf
<input type="hidden" name="privacy_policy_id" value="{{ $privacyPolicy->id }}"><label for="email">Registered email address</label><input type="email" id="email" name="email" maxlength="254" required autocomplete="email" value="{{ old('email',$challengeEmail) }}" placeholder="e.g. juan@example.com"><p><label><input type="checkbox" name="privacy" value="1" required> I have read and acknowledge the privacy notice above.</label></p><p><button>Send verification code</button></p></form>
@else
<p>Evaluation access is unavailable until the organizer publishes a privacy notice.</p>
@endif
@if($privacyPolicy && $challengeEmail)<form method="post" action="/evaluation/email/verify">
@csrf
<label for="code">Six-digit verification code</label><input id="code" name="code" placeholder="Enter the code from your email" required minlength="6" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code"><p><button>Verify and continue</button></p></form>
@endif
@if(session('verification_notice'))<p role="status">{{ session('verification_notice') }}</p>
@endif
@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>
@endif

@if($authorized)
<form method="post" action="/evaluation/exit">
@csrf
<button type="submit">Sign out of evaluation</button></form>
@endif
<p><a class="mrit-action-link" href="/">Back to homepage</a></p></main><script>if(location.hash)history.replaceState(null,'',location.pathname+location.search);</script></body></html>