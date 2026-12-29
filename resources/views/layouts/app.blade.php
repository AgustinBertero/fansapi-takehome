<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'FansAPI profiles')</title>
    <style>
        :root {
            --bg: #f6f7f9;
            --surface: #ffffff;
            --border: #d8dee8;
            --text: #172033;
            --muted: #657084;
            --accent: #1d4f91;
            --ok-bg: #e7f6ed;
            --ok-text: #17663a;
            --warn-bg: #fff4e0;
            --warn-text: #8a5a00;
            --err-bg: #fdecec;
            --err-text: #9b1c1c;
            --mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font: 14px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 28px 20px 48px; }
        header.page { display: flex; justify-content: space-between; align-items: baseline; gap: 16px; margin-bottom: 18px; }
        header.page h1 { margin: 0; font-size: 22px; letter-spacing: -0.2px; }
        .muted { color: var(--muted); }
        a { color: var(--accent); text-decoration: none; }
        a:hover { text-decoration: underline; }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 18px;
            margin-bottom: 16px;
        }
        form.search { display: flex; gap: 8px; margin-bottom: 16px; }
        input[type="search"] {
            flex: 1; max-width: 380px; padding: 8px 10px;
            border: 1px solid var(--border); border-radius: 6px; font: inherit; background: #fff;
        }
        input[type="search"]:focus { outline: 2px solid #b7c9e2; outline-offset: 1px; border-color: var(--accent); }
        button {
            padding: 8px 14px; border: 1px solid var(--accent); border-radius: 6px;
            background: var(--accent); color: #fff; font: inherit; font-weight: 600; cursor: pointer;
        }
        button:hover { background: #163e73; }
        table { width: 100%; border-collapse: collapse; background: var(--surface); border: 1px solid var(--border); border-radius: 8px; overflow: hidden; }
        th, td { padding: 9px 12px; text-align: left; border-bottom: 1px solid #e7ebf1; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.06em; color: var(--muted); background: #fafbfc; }
        tr:last-child td { border-bottom: 0; }
        .mono { font-family: var(--mono); font-size: 12.5px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .badge-ok { background: var(--ok-bg); color: var(--ok-text); }
        .badge-warn { background: var(--warn-bg); color: var(--warn-text); }
        .badge-err { background: var(--err-bg); color: var(--err-text); }
        dl.grid { display: grid; grid-template-columns: 210px 1fr; gap: 6px 16px; margin: 0; }
        dl.grid dt { color: var(--muted); }
        dl.grid dd { margin: 0; }
        pre {
            margin: 0; padding: 14px; background: #0f172a; color: #e2e8f0;
            border-radius: 6px; overflow: auto; font-family: var(--mono); font-size: 12px; line-height: 1.5;
        }
        h2 { font-size: 15px; margin: 22px 0 8px; }
        .empty { padding: 18px; color: var(--muted); text-align: center; }
    </style>
</head>
<body>
<div class="wrap">
    @yield('content')
</div>
</body>
</html>
