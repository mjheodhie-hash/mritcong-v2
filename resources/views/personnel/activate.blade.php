<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title>Personnel activation | MRITCONG</title>
@include('personnel.auth-head')
</head>
<body class="mrit-personnel-document"><main class="mrit-personnel-card">
@include('personnel.auth-brand')
<h1 id="activation-title">{{ $error ? 'Unable to activate account' : 'Checking invitation' }}</h1>
@if($error)<p role="alert" class="error">{{ $error }}</p>@endif
@if(!$error)
<p id="activation-instructions" hidden style="display:none">Set your password to activate your personnel account. You will review and acknowledge the Personnel Privacy Notice when signing in.</p>
<form method="POST" action="{{ route('personnel.invitations.activate',['invitation'=>$invitation]) }}" id="activate-form" autocomplete="off">
@csrf
<input type="hidden" name="token" id="token" value="">
<fieldset id="password-fields" hidden disabled style="display:none;border:0;padding:0;margin:0">
<label for="password">New password</label><input type="password" id="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password" aria-describedby="requirements">
<p id="requirements" class="mrit-auth-requirements" aria-live="polite">Use 8–128 characters, including uppercase and lowercase letters, a number and a special character. At least 12 characters are recommended.</p>
<label for="password_confirmation">Confirm password</label><input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" maxlength="128" autocomplete="new-password" aria-describedby="password-match">
<p id="password-match" role="status" aria-live="polite"></p>
<label class="mrit-personnel-check"><input type="checkbox" id="show-password"> Show passwords</label>
<button id="submit" type="submit" disabled>Activate account</button>
</fieldset>
<p role="status" id="link-status">Checking invitation link…</p>
</form><p id="used-link-action" hidden style="display:none"><a href="{{ route('login') }}">Sign in</a></p><noscript><p>JavaScript is required to securely read the invitation token from your link.</p></noscript>
<script>
(() => {
 const secret = location.hash.slice(1); history.replaceState(null,'',location.pathname);
 const token = document.getElementById('token'), button = document.getElementById('submit'), status = document.getElementById('link-status');
 const form = document.getElementById('activate-form'), fields = document.getElementById('password-fields');
 const title = document.getElementById('activation-title'), instructions = document.getElementById('activation-instructions'), login = document.getElementById('used-link-action');
 function failure(message) {
   status.textContent = message;
   title.textContent = message.includes('already been used') ? 'Account already activated' : message.includes('has expired') ? 'Invitation expired' : message.includes('no longer valid') ? 'Invitation cancelled' : message.toLowerCase().includes('invalid') ? 'Invalid invitation link' : 'Unable to check invitation';
   login.hidden = !message.includes('already been used'); login.style.display = login.hidden ? 'none' : '';
 }
 async function checkLink() {
   if (!/^[a-f0-9]{64}$/.test(secret)) { failure('Invalid invitation link. Reopen the full link from your email.'); return; }
   try {
     const response = await fetch(form.action, {method:'POST', credentials:'same-origin', cache:'no-store', headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':form.querySelector('[name="_token"]').value}, body:JSON.stringify({operation:'check_link',token:secret})});
     if (response.status === 429) { failure('Too many attempts. Reopen the invitation link in a minute.'); return; }
     const result = await response.json();
     if (!response.ok || result.valid !== true) { failure(response.status === 422 && typeof result.message === 'string' ? result.message : 'Cannot check your invitation right now. Reopen your email link to try again.'); return; }
     title.textContent = 'Activate personnel account'; instructions.hidden = false; instructions.style.display = ''; token.value = secret; fields.hidden = false; fields.style.display = ''; fields.disabled = false; validateMatch(); status.textContent = 'Invitation verified. Set your password.';
   } catch { failure('Cannot check your invitation right now. Reopen your email link to try again.'); }
 }
 void checkLink();
 const p = document.getElementById('password'), c = document.getElementById('password_confirmation');
 document.getElementById('show-password').addEventListener('change', e => { p.type = c.type = e.target.checked ? 'text' : 'password'; });
 p.addEventListener('input', () => { const s=p.value; document.getElementById('requirements').textContent = `${s.length >= 8 ? '✓' : '○'} 8+ characters · ${/[A-Z]/.test(s)?'✓':'○'} uppercase · ${/[a-z]/.test(s)?'✓':'○'} lowercase · ${/\d/.test(s)?'✓':'○'} number · ${/[^A-Za-z0-9\s]/.test(s)?'✓':'○'} special character`; });
 function validateMatch() {
   const mismatch = c.value !== '' && c.value !== p.value;
   c.setCustomValidity(mismatch ? 'Passwords do not match.' : '');
   c.setAttribute('aria-invalid', String(mismatch));
   const feedback = document.getElementById('password-match');
   feedback.textContent = mismatch ? 'Passwords do not match. Please re-enter the same password.' : c.value ? 'Passwords match.' : '';
   feedback.className = mismatch ? 'error' : '';
   const strong = p.value.length >= 8 && p.value.length <= 128 && /[A-Z]/.test(p.value) && /[a-z]/.test(p.value) && /\d/.test(p.value) && /[^A-Za-z0-9\s]/.test(p.value);
   button.disabled = fields.disabled || !strong || !c.value || mismatch;
 }
 p.addEventListener('input', validateMatch);
 c.addEventListener('input', validateMatch);
 form.addEventListener('submit', e => { validateMatch(); if(button.disabled){e.preventDefault();return;} button.disabled=true; });
})();
</script>
@endif
</main></body></html>
