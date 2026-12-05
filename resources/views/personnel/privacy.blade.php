<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Personnel privacy | MRITCONG</title>
    @include('personnel.auth-head')
</head>
<body class="mrit-personnel-document">
<main class="mrit-personnel-card">
    @include('personnel.auth-brand')
    <h1>Personnel privacy notice</h1>
    @if ($policy)
        <h2>{{ $policy->title }}</h2>
        <p>Version {{ $policy->version }}</p>
        <div class="notice" tabindex="0" role="region" aria-label="Personnel privacy notice">{!! \App\Services\PolicyContent::html($policy->content) !!}</div>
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
        <form method="POST" action="{{ route('logout') }}" class="mrit-personnel-signout">@csrf<button type="submit">Sign out</button></form>
    @endauth
</main>
</body>
</html>
