<!doctype html><html lang="en"><body style="font-family:Arial,sans-serif;color:#032902;line-height:1.65">
@if(!empty($customContent['logo_url']))<img src="{{ $customContent['logo_url'] }}" alt="Congress logo" width="96" style="display:block;max-width:96px;height:auto;margin:12px auto">@endif
<h1 style="color:{{ $customContent['color'] ?? '#1c8c02' }}">{{ $customContent['header'] ?? 'MRITCONG' }}</h1>
<h2>Personnel invitation</h2>
<p>Hello {{ $fullName }},</p>
<p>You have been invited to join the {{ $committeeRole }} for {{ $editionTitle }}.</p>
<p>Use the single-use link below to set your password. Review and acknowledge the Personnel Privacy Notice when you sign in.</p>
<p><a href="{{ $activationUrl }}" style="background:{{ $customContent['color'] ?? '#032902' }};color:#fff;padding:12px 20px;border-radius:6px;text-decoration:none">Activate personnel account</a></p>
<p>This invitation expires on {{ $expiry }}. Do not share the link. If you were not expecting this invitation, contact the organizer. MRITCONG will never ask for your email password or banking credentials.</p>
<p>If the button does not work, copy its full link into your browser, including the portion after the # sign.</p>
@if(isset($customContent['additional_html']))
{!! $customContent['additional_html'] !!}
@elseif(!empty($customContent['body']))
<p>{{ $customContent['body'] }}</p>
@endif
@if(!empty($customContent['footer']))<p>{{ $customContent['footer'] }}</p>@endif
</body></html>
