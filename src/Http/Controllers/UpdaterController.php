<?php

namespace Yveskhalil556\Updater\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Yveskhalil556\Updater\Support\UpdateRunner;
use Yveskhalil556\Updater\Support\UpdateState;
use Yveskhalil556\Updater\Support\VersionManager;

class UpdaterController extends Controller
{
    public function __construct(
        protected VersionManager $versions,
        protected UpdateState $state,
        protected UpdateRunner $runner,
    ) {
    }

    public function index()
    {
        $latest = $this->versions->latest();
        $release = $latest['release'];

        return view('updater::index', [
            'current' => $this->versions->current(),
            'source' => $this->versions->source(),
            'release' => $release,
            'available' => $release && $this->versions->isNewer($release->version),
            'checkError' => $latest['error'],
            'checkedAt' => $latest['checked_at'],
            'changelog' => $release?->changelog ? Str::markdown($release->changelog, ['html_input' => 'escape']) : null,
            'state' => $this->state->get(),
            'steps' => $this->state->exists() ? $this->runner->steps() : [],
            'history' => $this->versions->history(),
            'allowUpload' => config('updater.allow_upload', true),
        ]);
    }

    public function check(): RedirectResponse
    {
        $this->versions->latest(fresh: true);

        return back()->with('updater.status', 'Checked for updates.');
    }

    public function upload(Request $request): RedirectResponse
    {
        abort_unless(config('updater.allow_upload', true), 404);

        $request->validate([
            'release' => ['required', 'file', 'mimes:zip'],
            'version' => ['nullable', 'string', 'max:30', 'regex:/^v?\d+(\.\d+){0,2}([-+][\w.]+)?$/'],
        ], ['release.mimes' => 'The release must be a .zip file.']);

        try {
            $state = $this->runner->prepareUpload($request->file('release'), $request->input('version'));
        } catch (\Throwable $e) {
            return back()->withErrors(['release' => $e->getMessage()]);
        }

        if (! $this->versions->isNewer($state['to'])) {
            $this->runner->discardRun();

            return back()->withErrors(['release' => "The zip contains version {$state['to']}, which is not newer than the installed {$this->versions->current()}."]);
        }

        return redirect()->route('updater.index')->with('updater.status', "Version {$state['to']} uploaded and ready to install.");
    }

    /** Prepare an update from the configured source (or keep an uploaded one). */
    public function start(): JsonResponse
    {
        try {
            if (! $this->state->exists() || $this->state->get('status') !== 'ready') {
                $this->runner->prepareRemote();
            }
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'token' => $this->state->get('token'),
            'to' => $this->state->get('to'),
            'from' => $this->state->get('from'),
            'steps' => $this->runner->steps(),
        ]);
    }

    public function step(string $step): JsonResponse
    {
        $started = microtime(true);
        $result = $this->runner->run($step);
        $cookie = $result['cookie'] ?? null;
        unset($result['cookie']);
        $result['time'] = round(microtime(true) - $started, 2);

        $response = response()->json($result);

        return $cookie ? $response->withCookie($cookie) : $response;
    }

    public function rollback(Request $request): JsonResponse
    {
        $result = $this->runner->rollback($request->input('reason'));
        $result['version'] = $this->versions->current();

        return response()->json($result);
    }

    public function cancel(): RedirectResponse
    {
        try {
            $this->runner->discardRun();
        } catch (\Throwable $e) {
            return back()->withErrors(['release' => $e->getMessage()]);
        }

        return back()->with('updater.status', 'Update cancelled.');
    }
}
