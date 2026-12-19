<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('business.name', 'Aircon service') }}</title>
    {{-- Self-contained styles: error pages must render even if the asset build is missing. --}}
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#EFF6FF;color:#1E3A8A;font-family:"Open Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;line-height:1.5}
        main{max-width:28rem;width:100%;background:#fff;border:1px solid #BFDBFE;border-radius:16px;padding:32px;text-align:center}
        .code{font-family:Poppins,system-ui,sans-serif;font-weight:700;font-size:14px;letter-spacing:.08em;color:#475569;margin:0}
        h1{font-family:Poppins,system-ui,sans-serif;font-size:26px;line-height:1.25;margin:8px 0 8px}
        p{color:#475569;margin:0 0 8px}
        .actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-top:24px}
        a{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;border-radius:10px;font-weight:600;text-decoration:none}
        .primary{background:#1E40AF;color:#fff}
        .ghost{border:1px solid #BFDBFE;color:#1E40AF}
        a:focus-visible{outline:3px solid #C2410C;outline-offset:2px}
    </style>
</head>
<body>
    <main>
        <p class="code">ERROR @yield('code')</p>
        <h1>@yield('heading')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            <a class="primary" href="{{ url('/') }}">Go to home page</a>
            @if ($phone = config('business.phone'))
                <a class="ghost" href="tel:{{ preg_replace('/\D/', '', $phone) }}">Call {{ $phone }}</a>
            @endif
        </div>
    </main>
</body>
</html>
