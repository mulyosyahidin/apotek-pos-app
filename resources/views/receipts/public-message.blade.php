{{-- Message page of the online receipt: unknown or disabled code (404), or
     too many requests (429). --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · {{ $store['name'] }}</title>
    <style>
        :root { --bg: #f4f7f6; --card: #ffffff; --ink: #13221f; --muted: #5b6b67; --line: #dde5e2; --brand: #0e4d43; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0d1513; --card: #15201d; --ink: #eef4f2; --muted: #a3b4af; --line: #263532; --brand: #6fd3ae; }
        }
        body { margin: 0; background: var(--bg); color: var(--ink); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 420px; margin: 0 auto; padding: 64px 16px; text-align: center; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 28px 20px; }
        img { max-width: 72px; max-height: 72px; margin-bottom: 12px; }
        h1 { margin: 0 0 8px; font-size: 20px; color: var(--brand); }
        p { margin: 0; color: var(--muted); }
    </style>
</head>
<body>
<main>
    <div class="card">
        @if ($store['logo'])
            <img src="{{ $store['logo'] }}" alt="">
        @endif
        <h1>{{ $title }}</h1>
        <p>{{ $message }} Jika masih bermasalah, hubungi {{ $store['name'] }}.</p>
    </div>
</main>
</body>
</html>
