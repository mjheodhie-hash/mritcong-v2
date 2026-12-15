<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;background:#f4f6f5;font-family:Arial,sans-serif;color:#17251e;line-height:1.65">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:16px 8px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#fff;border:1px solid #dfe5e1;border-radius:12px"><tr><td style="padding:24px;overflow-wrap:anywhere">
@if(!empty($customContent['logo_url']))<img src="{{ $customContent['logo_url'] }}" alt="Congress logo" width="96" style="display:block;max-width:96px;height:auto;margin:12px auto">@endif
<h1 style="color:{{ $customContent['color'] ?? '#1c8c02' }}">{{ $customContent['header'] ?? 'MRITCONG' }}</h1>
<h2>Personnel invitation</h2>
<p>Hello {{ $fullName }},</p>
<p>You have been invited to join the {{ $committeeRole }} for {{ $editionTitle }}.</p>
<p>Use the single-use link below to set your password. Review and acknowledge the Personnel Privacy Notice when you sign in.</p>
<p><a href="{{ $activationUrl }}" style="display:inline-block;background:{{ $customContent['color'] ?? '#032902' }};color:#fff;padding:12px 20px;border-radius:6px;text-decoration:none">Activate personnel account</a></p>
<p>This invitation expires on {{ $expiry }}. Do not share the link. If you were not expecting this invitation, contact the organizer. MRITCONG will never ask for your email password or banking credentials.</p>
<p>If the button does not work, copy its full link into your browser, including the portion after the # sign.</p>
@if(isset($customContent['additional_html']))
{!! $customContent['additional_html'] !!}
@elseif(!empty($customContent['body']))
<p>{{ $customContent['body'] }}</p>
@endif
@if(!empty($customContent['footer']))<p>{{ $customContent['footer'] }}</p>@endif
</td></tr></table></td></tr></table></body></html>
