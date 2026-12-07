<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Updates · {{ config('app.name') }}</title>
    <style>
        :root { --primary: #4f46e5; --ink: #1f2937; --muted: #6b7280; --line: #e5e7eb; --ok: #15803d; --bad: #b91c1c; --warn: #d97706; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: #f3f4f6; }
        .wrap { max-width: 880px; margin: 0 auto; padding: 32px 20px 60px; }
        header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 22px; }
        header h1 { font-size: 22px; margin: 0; }
        header a { color: var(--muted); text-decoration: none; font-size: 14px; }
        .card { background: #fff; border-radius: 14px; box-shadow: 0 6px 20px rgba(0,0,0,.06); padding: 24px 26px; margin-bottom: 18px; min-width: 0; }
        .card h2 { font-size: 16px; margin: 0 0 12px; }
        .version { display: flex; align-items: center; gap: 18px; flex-wrap: wrap; }
        .version .num { font: 700 30px/1 ui-monospace, Consolas, monospace; }
        .label { font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
        .pill { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; border-radius: 99px; padding: 4px 12px; }
        .pill.ok { background: #ecfdf5; color: #047857; }
        .pill.new { background: #eef2ff; color: #4338ca; }
        .pill.bad { background: #fef2f2; color: var(--bad); }
        .muted { color: var(--muted); font-size: 13px; }
        .row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .spacer { flex: 1; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 18px; border-radius: 8px; border: 0; background: var(--primary); color: #fff; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn:hover { filter: brightness(1.08); }
        .btn[disabled] { opacity: .5; cursor: not-allowed; }
        .btn.secondary { background: #fff; color: var(--ink); border: 1px solid #d1d5db; }
        .btn.danger { background: var(--bad); }
        .hidden { display: none !important; }
        .changelog { border-top: 1px solid var(--line); margin-top: 16px; padding-top: 12px; font-size: 14px; max-height: 260px; overflow: auto; }
        .changelog h1, .changelog h2, .changelog h3 { font-size: 15px; }
        .alert { padding: 11px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; }
        .alert.error { background: #fef2f2; color: var(--bad); border: 1px solid #fecaca; }
        .alert.info { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }
        .alert.ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        input[type=file], input[type=text] { padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 8px; font: inherit; background: #fff; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
        code { font: 13px ui-monospace, Consolas, monospace; }

        .progress { height: 8px; background: #eef0f4; border-radius: 99px; overflow: hidden; margin: 4px 0 6px; }
        .progress > div { height: 100%; width: 0; background: var(--primary); border-radius: 99px; transition: width .45s ease, background .3s; }
        .progress.ok > div { background: var(--ok); }
        .progress.bad > div { background: var(--bad); }
        .progress-meta { display: flex; justify-content: space-between; font-size: 12px; color: var(--muted); margin-bottom: 16px; }
        .tasks { list-style: none; margin: 0 0 16px; padding: 0; border: 1px solid var(--line); border-radius: 10px; overflow: hidden; }
        .task { display: grid; grid-template-columns: 26px 1fr auto; gap: 12px; align-items: center; padding: 9px 14px; border-top: 1px solid var(--line); }
        .task:first-child { border-top: 0; }
        .task.running { background: #f5f3ff; }
        .task .name { font-weight: 600; font-size: 14px; }
        .task .cmd { font: 12px/1.4 ui-monospace, Consolas, monospace; color: var(--muted); overflow-wrap: anywhere; }
        .task .time { font: 12px ui-monospace, Consolas, monospace; color: var(--muted); }
        .icon { width: 22px; height: 22px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; border: 2px solid #d1d5db; color: #fff; }
        .task.running .icon { border-color: var(--primary); border-right-color: transparent; animation: spin .8s linear infinite; }
        .task.done .icon { background: var(--ok); border-color: var(--ok); }
        .task.skipped .icon { background: #9ca3af; border-color: #9ca3af; }
        .task.warning .icon { background: var(--warn); border-color: var(--warn); }
        .task.failed .icon { background: var(--bad); border-color: var(--bad); }
        .task.undone { opacity: .45; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .terminal { background: #0b1020; border-radius: 10px; overflow: hidden; }
        .terminal .bar { display: flex; gap: 6px; padding: 9px 12px; background: #151b2e; align-items: center; }
        .terminal .bar i { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
        .terminal .bar span { margin-left: 8px; color: #8b93a7; font: 12px ui-monospace, Consolas, monospace; }
        .terminal pre { margin: 0; max-height: 260px; min-height: 110px; overflow: auto; white-space: pre-wrap; font: 12px/1.55 ui-monospace, Consolas, monospace; color: #cbd5e1; padding: 12px 14px; }
        .terminal .p { color: #a5b4fc; } .terminal .g { color: #4ade80; } .terminal .y { color: #fbbf24; } .terminal .r { color: #f87171; } .terminal .d { color: #64748b; }
        .result { text-align: center; padding: 18px 0 4px; }
        .result .big { width: 54px; height: 54px; border-radius: 50%; color: #fff; font-size: 26px; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 8px; }
    </style>
</head>
<body>
<div class="wrap">
    <header>
        <h1>{{ config('app.name') }} · Updates</h1>
        <a href="{{ url('/') }}">&larr; Back to the app</a>
    </header>

    @if (session('updater.status'))
        <div class="alert ok">{{ session('updater.status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert error">{{ $errors->first() }}</div>
    @endif

    {{-- Current version & available update --}}
    <div class="card" id="status-card">
        <div class="version">
            <div>
                <div class="label">Installed version</div>
                <div class="num" id="current-version">v{{ $current }}</div>
            </div>
            <div class="spacer"></div>
            @if ($available)
                <span class="pill new">&#9650; Version {{ $release->version }} available</span>
            @elseif ($checkError)
                <span class="pill bad">Could not check for updates</span>
            @elseif ($source)
                <span class="pill ok">&#10003; Up to date</span>
            @endif
        </div>

        <p class="muted" style="margin:12px 0 0">
            @if ($source)
                Source: {{ $source->label() }} · last checked {{ \Illuminate\Support\Carbon::parse($checkedAt)->diffForHumans() }}
            @else
                Automatic checks are off: install updates by uploading a release zip below.
            @endif
        </p>

        @if ($checkError)
            <div class="alert error" style="margin:12px 0 0">{{ $checkError }}</div>
        @endif

        @if ($available && $changelog)
            <div class="changelog">
                <div class="label">What's new in {{ $release->version }}</div>
                {!! $changelog !!}
            </div>
        @endif

        <div class="row" style="margin-top:16px">
            @if ($source)
                <form method="POST" action="{{ route('updater.check') }}">@csrf<button class="btn secondary" type="submit">&#8635; Check now</button></form>
            @endif
            <span class="spacer"></span>
            @if ($available && empty($state))
                <button class="btn js-start" type="button">Update to {{ $release->version }} &rarr;</button>
            @endif
        </div>
    </div>

    {{-- Uploaded release waiting to be installed --}}
    @if (($state['status'] ?? null) === 'ready')
        <div class="card" id="ready-card">
            <h2>Ready to install version {{ $state['to'] }}</h2>
            <p class="muted">From {{ $state['source'] === 'upload' ? 'an uploaded zip' : 'the update source' }}. Your files and database are backed up before anything changes.</p>
            <div class="row">
                <form method="POST" action="{{ route('updater.cancel') }}">@csrf<button class="btn secondary" type="submit">Cancel</button></form>
                <span class="spacer"></span>
                <button class="btn js-start" type="button">Install {{ $state['to'] }} &rarr;</button>
            </div>
        </div>
    @endif

    {{-- An update that stopped halfway (page reloaded, browser closed, error) --}}
    @if (in_array($state['status'] ?? null, ['running', 'failed'], true))
        <div class="card" id="stuck-card">
            <h2>The update to {{ $state['to'] }} did not finish</h2>
            <p class="muted">Roll it back to return to version {{ $state['from'] }} exactly as it was.</p>
            <div class="row"><span class="spacer"></span><button class="btn danger" type="button" id="stuck-rollback">Roll back</button></div>
        </div>
    @endif

    {{-- Live progress --}}
    <div class="card hidden" id="run-card">
        <h2 id="run-title">Updating…</h2>
        <div class="progress" id="progress"><div></div></div>
        <div class="progress-meta"><span id="progress-text"></span><span id="progress-time"></span></div>
        <ul class="tasks" id="tasks"></ul>
        <div class="terminal">
            <div class="bar"><i style="background:#f87171"></i><i style="background:#fbbf24"></i><i style="background:#4ade80"></i><span>{{ str_replace('\\', '/', base_path()) }}</span></div>
            <pre id="log"></pre>
        </div>
        <div class="result hidden" id="result">
            <div class="big" id="result-icon"></div>
            <div><strong id="result-title"></strong></div>
            <div class="muted" id="result-text"></div>
            <div style="margin-top:12px"><a class="btn" href="{{ route('updater.index') }}">Done</a></div>
        </div>
    </div>

    {{-- Manual upload --}}
    @if ($allowUpload && empty($state))
        <div class="card">
            <h2>Install from a zip file</h2>
            <p class="muted" style="margin-top:-4px">Upload a release zip (for example one built with <code>php artisan updater:build</code>). The version is read from its <code>VERSION</code> file.</p>
            <form method="POST" action="{{ route('updater.upload') }}" enctype="multipart/form-data" class="row">
                @csrf
                <input type="file" name="release" accept=".zip" required>
                <input type="text" name="version" placeholder="Version (if no VERSION file)" style="width:210px">
                <span class="spacer"></span>
                <button class="btn secondary" type="submit">Upload</button>
            </form>
        </div>
    @endif

    {{-- History --}}
    <div class="card">
        <h2>Update history</h2>
        @if (count($history))
            <table>
                <tr><th>When</th><th>Version</th><th>Result</th><th>By</th></tr>
                @foreach ($history as $h)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($h['at'])->format('Y-m-d H:i') }}</td>
                        <td><code>{{ $h['from'] }} &rarr; {{ $h['to'] }}</code></td>
                        <td>
                            @if ($h['status'] === 'success')
                                <span class="pill ok">Updated</span>
                            @else
                                <span class="pill bad">{{ ucfirst($h['status']) }}</span>
                                @if (! empty($h['error']))<div class="muted">{{ \Illuminate\Support\Str::limit($h['error'], 160) }}</div>@endif
                            @endif
                        </td>
                        <td class="muted">{{ $h['user'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </table>
        @else
            <p class="muted" style="margin:0">No updates yet.</p>
        @endif
    </div>
</div>

<script>
(function () {
    var token = document.querySelector('meta[name=csrf-token]').content;
    var urls = {
        start: @json(route('updater.start')),
        step: @json(url(trim(config('updater.path'), '/').'/steps')) + '/',
        rollback: @json(route('updater.rollback'))
    };
    var log = document.getElementById('log');
    var list = document.getElementById('tasks');
    var bar = document.getElementById('progress');
    var icons = { done: '&#10003;', skipped: '&#8631;', warning: '!', failed: '&#10005;' };
    var startedAt, rows = [], target;
    var runToken = @json($state["token"] ?? null);

    function esc(s) { return String(s).replace(/[&<>]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]; }); }
    function write(html) { log.insertAdjacentHTML('beforeend', html + '\n'); log.scrollTop = log.scrollHeight; }
    function post(url, body) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token, 'X-Updater-Token': runToken || '', 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify(body || {})
        }).then(function (r) {
            var fallback = 'Server error (HTTP ' + r.status + ').';
            return r.json().catch(function () { return { message: fallback }; })
                .then(function (data) {
                    data._http = r.status;
                    // Anything that isn't a proper step result counts as a failure
                    // (e.g. a 503 maintenance page or a crash while booting new code).
                    if (r.status !== 200 || ['done', 'skipped', 'warning', 'failed'].indexOf(data.status) === -1) {
                        data.status = 'failed';
                        data.output = data.output || (data.message ? data.message + ' (HTTP ' + r.status + ')' : fallback);
                    }
                    return data;
                });
        });
    }
    function setState(row, state, time) {
        row.className = 'task ' + state;
        row.querySelector('.icon').innerHTML = icons[state] || '';
        if (time !== undefined) row.querySelector('.time').textContent = time.toFixed(2) + 's';
    }
    function progress(n, failed) {
        var pct = Math.round(n / rows.length * 100);
        bar.firstElementChild.style.width = (failed ? Math.max(pct, 4) : pct) + '%';
        bar.className = 'progress' + (failed ? ' bad' : (n === rows.length ? ' ok' : ''));
        document.getElementById('progress-text').textContent = failed ? 'Stopped' : n + ' of ' + rows.length + ' steps (' + pct + '%)';
        document.getElementById('progress-time').textContent = ((Date.now() - startedAt) / 1000).toFixed(1) + 's';
    }
    function showResult(ok, title, text) {
        var icon = document.getElementById('result-icon');
        icon.innerHTML = ok ? '&#10003;' : '&#8634;';
        icon.style.background = ok ? 'var(--ok)' : 'var(--warn)';
        document.getElementById('result-title').textContent = title;
        document.getElementById('result-text').textContent = text;
        document.getElementById('result').classList.remove('hidden');
        document.getElementById('run-title').textContent = ok ? 'Update complete' : 'Update rolled back';
    }

    function showRun() {
        ['status-card', 'ready-card', 'stuck-card'].forEach(function (id) { var el = document.getElementById(id); if (el) el.classList.add('hidden'); });
        document.getElementById('run-card').classList.remove('hidden');
        startedAt = Date.now();
    }

    function start() {
        showRun();
        write('<span class="d">Preparing update…</span>');
        post(urls.start).then(function (res) {
            if (res._http !== 200) { write('<span class="r">✘ ' + esc(res.message || 'Could not start the update.') + '</span>'); return; }
            target = res.to;
            runToken = res.token;
            document.getElementById('run-title').textContent = 'Updating ' + res.from + ' → ' + res.to;
            Object.keys(res.steps).forEach(function (key) {
                var s = res.steps[key];
                list.insertAdjacentHTML('beforeend', '<li class="task" data-step="' + esc(key) + '"><span class="icon"></span><div><div class="name">' + esc(s.label) + '</div><div class="cmd">' + esc(s.command) + '</div></div><span class="time"></span></li>');
            });
            rows = Array.prototype.slice.call(list.children);
            progress(0);
            run(0);
        });
    }

    function run(i) {
        if (i >= rows.length) {
            write('<span class="g">✔ Updated to version ' + esc(target) + '.</span>');
            document.getElementById('current-version').textContent = 'v' + target;
            return showResult(true, 'Version ' + target + ' is installed', 'Finished in ' + ((Date.now() - startedAt) / 1000).toFixed(1) + ' seconds. A backup of the previous version is kept.');
        }
        var row = rows[i];
        setState(row, 'running');
        write('<span class="p">$</span> ' + esc(row.querySelector('.cmd').textContent));
        post(urls.step + encodeURIComponent(row.dataset.step)).then(function (res) {
            setState(row, res.status, res.time || 0);
            write('<span class="' + ({ skipped: 'd', warning: 'y', failed: 'r' }[res.status] || '') + '">' + esc(res.output || '') + '</span>');
            if (res.status === 'failed') {
                progress(i, true);
                rows.slice(i + 1).forEach(function (r) { r.classList.add('undone'); });
                return rollback(row.querySelector('.name').textContent + ': ' + (res.output || '').split('\n')[0]);
            }
            progress(i + 1);
            run(i + 1);
        }).catch(function (e) {
            setState(row, 'failed');
            write('<span class="r">✘ ' + esc(e.message) + '</span>');
            rollback(e.message);
        });
    }

    function rollback(reason) {
        write('<span class="y">↺ Rolling back…</span>');
        return post(urls.rollback, { reason: reason }).then(function (res) {
            if (res._http !== 200) {
                write('<span class="r">✘ The rollback request could not reach the app (' + esc(res.output) + ').</span>');
                write('<span class="y">Run this on the server to restore it:  php artisan updater:rollback\nIf Laravel itself cannot start, use the emergency rollback script shown in the backup step above.</span>');
                return showResult(false, 'The update failed: manual rollback needed', 'Run "php artisan updater:rollback" on the server.');
            }
            write('<span class="' + (res.status === 'done' ? 'g' : 'y') + '">' + esc(res.output || res.message || '') + '</span>');
            if (res.version) document.getElementById('current-version').textContent = 'v' + res.version;
            showResult(false, 'The update failed and was rolled back', 'Your app is back on version ' + (res.version || 'the previous version') + '. Reason: ' + reason);
        });
    }

    document.querySelectorAll('.js-start').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!confirmed()) return;
            b.disabled = true;
            start();
        });
    });

    var stuck = document.getElementById('stuck-rollback');
    if (stuck) stuck.addEventListener('click', function () {
        stuck.disabled = true;
        showRun();
        rollback('The previous update did not finish.');
    });

    // A simple in-page confirmation (no blocking browser dialogs).
    var armed = false;
    function confirmed() {
        if (armed) return true;
        armed = true;
        document.querySelectorAll('.js-start').forEach(function (b) { b.dataset.label = b.innerHTML; b.innerHTML = 'Click again to confirm'; });
        setTimeout(function () {
            armed = false;
            document.querySelectorAll('.js-start').forEach(function (b) { if (!b.disabled && b.dataset.label) b.innerHTML = b.dataset.label; });
        }, 6000);
        return false;
    }
})();
</script>
</body>
</html>
