<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title>Personnel activation | MRITCONG</title>
<style> *{box-sizing:border-box}body{margin:0;background:#edf1fd;color:#032902;font:16px/1.6 system-ui,sans-serif}main{max-width:790px;margin:32px auto;background:white;padding:32px;border:1px solid #d9e4dc;border-radius:16px}h1{line-height:1.2}.notice{white-space:pre-wrap;overflow-wrap:anywhere;max-height:55vh;overflow:auto;border:1px solid #d9e4dc;padding:18px;border-radius:8px}label{display:block;font-weight:600;margin:16px 0 4px}input[type=password],input[type=text]{width:100%;padding:10px;border:1px solid #b8c9bf;border-radius:6px;font:inherit}button{font:inherit;font-weight:700;background:#032902;color:white;padding:10px 18px;border:0;border-radius:8px;cursor:pointer}button:disabled{opacity:.5;cursor:not-allowed}.error{color:#a11b1b}a{color:#032902}@media(max-width:840px){main{margin:16px;padding:20px}}</style></head>
<body><main><strong>MRITCONG</strong><h1>Activate personnel account</h1>
@if($error)<p role="alert" class="error">{{ $error }}</p>@endif
@if($policy && !$error)
<p>Review the current personnel privacy notice before setting your password. This invitation must be opened from the email sent to your authorized address.</p>
<h2>{{ $policy->title }} · Version {{ $policy->version }}</h2><div class="notice" tabindex="0">{{ $policy->content }}</div>
<form method="POST" action="{{ route('personnel.invitations.activate',['invitation'=>$invitation]) }}" id="activate-form" autocomplete="off">
@csrf
<input type="hidden" name="token" id="token" value="">
<input type="hidden" name="policy_id" value="{{ $policy->id }}"><input type="hidden" name="policy_hash" value="{{ $policy->content_hash }}">
<label><input type="checkbox" name="acknowledge" value="1" required> I have read and acknowledge the personnel privacy notice.</label>
<label for="password">New password</label><input type="password" id="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password">
<p id="requirements" aria-live="polite">Use 8–128 characters, including uppercase and lowercase letters, a number and a special character. At least 12 characters are recommended.</p>
<label for="password_confirmation">Confirm password</label><input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" maxlength="128" autocomplete="new-password">
<label><input type="checkbox" id="show-password"> Show passwords</label>
<p role="status" id="link-status">Checking invitation link…</p>
<button id="submit" type="submit" disabled>Activate account</button>
</form><noscript><p>JavaScript is required to securely read the invitation token from your link.</p></noscript>
<script>
(() => {
 const secret = location.hash.slice(1); history.replaceState(null,'',location.pathname);
 const token = document.getElementById('token'), button = document.getElementById('submit'), status = document.getElementById('link-status');
 if (/^[a-f0-9]{64}$/.test(secret)) { token.value = secret; button.disabled = false; status.textContent = 'Invitation link received. Its validity will be checked on submission.'; }
 else { status.textContent = 'No valid invitation token found. Reopen the full link from your email.'; }
 const p = document.getElementById('password'), c = document.getElementById('password_confirmation');
 document.getElementById('show-password').addEventListener('change', e => { p.type = c.type = e.target.checked ? 'text' : 'password'; });
 p.addEventListener('input', () => { const s=p.value; document.getElementById('requirements').textContent = `${s.length >= 8 ? '✓' : '○'} 8+ characters · ${/[A-Z]/.test(s)?'✓':'○'} uppercase · ${/[a-z]/.test(s)?'✓':'○'} lowercase · ${/\d/.test(s)?'✓':'○'} number · ${/[^A-Za-z0-9\s]/.test(s)?'✓':'○'} special character`; });
 document.getElementById('activate-form').addEventListener('submit', () => { button.disabled=true; });
})();
</script>
@elseif(!$error)<p>Personnel activation is currently unavailable. Contact the authorized organizer for assistance.</p>@endif
<p><a href="{{ route('login') }}">Return to personnel login</a></p></main></body></html>
