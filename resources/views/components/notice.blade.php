{{--
    "Update available" banner for your admin layout:
        <x-updater::notice />
    Only shown to users allowed by the "manage-updates" gate. Uses the cached check.
--}}
@php
    $updaterRelease = null;
    try {
        if (\Illuminate\Support\Facades\Gate::allows('manage-updates')) {
            $updaterRelease = app(\Yveskhalil556\Updater\Support\VersionManager::class)->updateAvailable();
        }
    } catch (\Throwable $e) {
        $updaterRelease = null;
    }
@endphp

@if ($updaterRelease)
    <div {{ $attributes->merge(['style' => 'display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:8px;background:#eef2ff;color:#3730a3;font:14px/1.4 system-ui,sans-serif']) }}>
        <strong>Version {{ $updaterRelease->version }} is available.</strong>
        <span style="flex:1"></span>
        <a href="{{ route('updater.index') }}" style="color:#4338ca;font-weight:600">Update now &rarr;</a>
    </div>
@endif
