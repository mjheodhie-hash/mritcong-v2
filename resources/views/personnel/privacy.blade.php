<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Personnel privacy | MRITCONG</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#edf1fd;color:#032902;font:16px/1.65 'DM Sans',system-ui,sans-serif}main{max-width:800px;margin:40px auto;padding:32px;background:white;border:1px solid #d9e4dc;border-radius:16px}h1{font:700 30px/1.2 Manrope,system-ui,sans-serif;margin:12px 0}h2{font-size:20px}.brand{font-weight:800;letter-spacing:.12em}.notice{white-space:pre-wrap;overflow-wrap:anywhere;border-block:1px solid #d9e4dc;padding:20px 0;margin:20px 0}.error{color:#a11b1b}label{display:flex;align-items:flex-start;gap:12px;margin:24px 0}input[type=checkbox]{width:20px;height:20px;accent-color:#1c8c02;flex:none;margin-top:4px}button{font:inherit;font-weight:700;background:#032902;color:white;border:0;border-radius:8px;padding:12px 24px;cursor:pointer}a{color:#032902}button:focus-visible,a:focus-visible,input:focus-visible{outline:3px solid #1c8c02;outline-offset:4px}.actions{display:flex;gap:20px;align-items:center;flex-wrap:wrap}@media(max-width:840px){main{margin:16px;padding:24px}}
    </style>
</head>
<body>
<main>
    <div class="brand">MRITCONG</div>
    <h1>Personnel privacy notice</h1>
    @if ($policy)
        <h2>{{ $policy->title }}</h2>
        <p>Version {{ $policy->version }}</p>
        <div class="notice">{{ $policy->content }}</div>
        @if ($errors->any())
            <div role="alert" class="error">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('personnel.privacy.store') }}">
            @csrf
            <input type="hidden" name="policy_id" value="{{ $policy->id }}">
            <input type="hidden" name="policy_hash" value="{{ $policy->content_hash }}">
            <label><input type="checkbox" name="acknowledge" value="1" required><span>I have read and acknowledge this privacy notice.</span></label>
            <div class="actions"><button type="submit">Continue</button>@guest<a href="{{ url('/') }}">Return to home</a>@endguest</div>
        </form>
    @else
        <p>The approved personnel privacy notice is not available. Personnel sign-in is temporarily unavailable. Please contact the system administrator.</p>
        @guest<a href="{{ url('/') }}">Return to home</a>@endguest
    @endif
    @auth
        <form method="POST" action="{{ route('logout') }}" style="margin-top:20px">@csrf<button type="submit">Sign out</button></form>
    @endauth
</main>
</body>
</html>
