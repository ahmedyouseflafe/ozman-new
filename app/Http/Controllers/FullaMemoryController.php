<?php

namespace App\Http\Controllers;

use App\Models\CustomerMemory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "What Fulla knows about me": the customer sees what she remembers, deletes one thing or all, or turns her memory off.
 * The website's account page and the app (JSON) use the same actions.
 */
class FullaMemoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['enabled' => (bool) $user->fulla_memory, 'kinds' => CustomerMemory::kindLabels(),
            'memories' => $user->fullaMemories()->latest('updated_at')->get(['id', 'kind', 'fact', 'updated_at'])]);
    }

    public function toggle(Request $request): JsonResponse|RedirectResponse
    {
        $on = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $request->user()->forceFill(['fulla_memory' => $on])->save();

        return $this->done($request, $on ? __('فلة رح تتذكر اللي بتحكيلها إياه عنك.') : __('فلة ما رح تتذكر إشي عنك.'));
    }

    public function destroy(Request $request, int $memory): JsonResponse|RedirectResponse
    {
        $request->user()->fullaMemories()->whereKey($memory)->delete();

        return $this->done($request, __('انمسحت.'));
    }

    public function clear(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->fullaMemories()->delete();

        return $this->done($request, __('فلة نسيت كل إشي عنك.'));
    }

    private function done(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message, 'enabled' => (bool) $request->user()->fulla_memory])
            : redirect()->to(route('community.account', ['tab' => 'settings']).'#fulla-memory')->with('status', $message);
    }
}
