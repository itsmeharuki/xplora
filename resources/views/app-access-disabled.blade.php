<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>Payment required · {{ config('app.name', 'Xplora') }}</title>
        <style>
            * { box-sizing: border-box; }
            body { margin: 0; min-height: 100vh; min-height: 100dvh; display: grid; place-items: center; padding: 24px; background: #f6fbf8; color: #1f2937; font-family: system-ui, sans-serif; }
            main { width: 100%; max-width: 540px; padding: clamp(24px, 5vw, 44px); border: 1px solid #b9ddc9; border-radius: 24px; background: #fff; box-shadow: 5px 6px 0 #146b451a; }
            .icon { display: grid; place-items: center; width: 64px; height: 64px; margin-bottom: 24px; border-radius: 20px; background: #ddf7e8; color: #146b45; }
            .brand { margin: 0 0 12px; color: #146b45; font-size: 13px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
            h1 { margin: 0; font-size: clamp(26px, 6vw, 36px); line-height: 1.15; letter-spacing: -.03em; }
            p { margin: 18px 0 0; color: #526259; font-size: 16px; line-height: 1.8; }
            .contact { margin-top: 24px; padding: 16px 20px; border: 1px solid #c2e6d2; border-radius: 14px; background: #ddf7e8; color: #146b45; font-weight: 700; }
        </style>
    </head>
    <body>
        <main aria-labelledby="access-title">
            <div class="icon" aria-hidden="true">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 15v2"/></svg>
            </div>
            <p class="brand">{{ config('app.name', 'Xplora') }}</p>
            <h1 id="access-title">Payment required</h1>
            <p>{{ $message }}</p>
            <div class="contact">Contact developer Haruki</div>
        </main>
    </body>
</html>
