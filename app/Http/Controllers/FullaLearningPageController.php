<?php

namespace App\Http\Controllers;

use App\Models\{FullaLesson, FullaSignal, SearchMiss};
use App\Services\Assistant\FullaLearning;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** «فلة بتتعلم»: how Fulla is doing, what she learned on her own, and the lessons waiting for Ozman's team. */
class FullaLearningPageController extends Controller
{
    public function index(Request $request, FullaLearning $learning): View
    {
        $this->onlyAdmin($request);
        $days = (int) $request->query('days', 7) === 30 ? 30 : 7;
        $since = now()->subDays($days);

        return view('admin.fulla_learning.index', [
            'days' => $days,
            'metrics' => $learning->metrics($days),
            'waiting' => FullaLesson::where('status', 'proposed')->orderByRaw("CASE kind WHEN 'faq' THEN 0 WHEN 'rule' THEN 1 ELSE 2 END")->latest('seen')->latest('id')->limit(60)->get(),
            'active' => FullaLesson::where('status', 'active')->latest('updated_at')->limit(150)->get()->groupBy('kind'),
            'missed' => SearchMiss::where('source', 'assistant')->where('created_at', '>=', $since)
                ->selectRaw('term, MAX(shown) as shown, COUNT(*) as searches')->groupBy('term')->orderByDesc('searches')->limit(15)->get(),
            'unhappy' => FullaSignal::where('kind', 'thumbs_down')->where('created_at', '>=', $since)->latest('id')->limit(10)->get(['text', 'detail'])
                ->map(fn ($s) => ['question' => $s->text, 'answer' => (string) $s->detail]),
            'gaps' => FullaSignal::where('kind', 'gap')->where('created_at', '>=', $since)->latest('id')->limit(10)->get(['text', 'detail', 'created_at']),
        ]);
    }

    /** Approve, reject, edit or turn off a lesson. */
    public function update(Request $request, FullaLesson $lesson): RedirectResponse
    {
        $this->onlyAdmin($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'rejected', 'proposed'])],
            'trigger' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:600'],
        ]);
        $trigger = $request->has('trigger') ? trim((string) $data['trigger']) : $lesson->trigger;
        $body = $request->has('body') ? trim((string) $data['body']) : $lesson->body;
        if ($data['status'] === 'active') {
            $missing = match ($lesson->kind) {
                'faq' => blank($trigger) || blank($body) ? __('اكتب السؤال والجواب قبل ما تفعّله.') : null,
                'synonym' => blank($trigger) || blank($body) ? __('لازم الكلمتين.') : null,
                default => blank($body) ? __('اكتب القاعدة.') : null,
            };
            if ($missing) {
                return back()->withErrors(['lesson' => $missing])->withInput();
            }
        }
        $lesson->fill(['trigger' => $lesson->kind === 'rule' ? null : $trigger, 'body' => $body, 'status' => $data['status'],
            'decided_by' => $request->user()->id, 'decided_at' => now()])->save();

        return back()->with('status', match ($data['status']) {
            'active' => __('تمام، فُلّة رح تستعمله من الرد الجاي.'),
            'rejected' => __('انشال، وما رح تقترحه مرة ثانية.'),
            default => __('انحفظ.'),
        });
    }

    /** The team teaches her something directly. */
    public function store(Request $request): RedirectResponse
    {
        $this->onlyAdmin($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['synonym', 'rule', 'faq'])],
            'trigger' => ['nullable', 'required_unless:kind,rule', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:600'],
        ]);
        $learning = app(FullaLearning::class);
        FullaLesson::create([
            'kind' => $data['kind'],
            'trigger' => match ($data['kind']) { 'rule' => null, 'synonym' => $learning->norm((string) $data['trigger']), default => trim((string) $data['trigger']) },
            'body' => $data['kind'] === 'synonym' ? $learning->norm($data['body']) : trim($data['body']),
            'status' => 'active', 'source' => 'admin', 'decided_by' => $request->user()->id, 'decided_at' => now(),
        ]);

        return back()->with('status', __('تمام، فُلّة تعلّمته.'));
    }

    public function destroy(Request $request, FullaLesson $lesson): RedirectResponse
    {
        $this->onlyAdmin($request);
        $lesson->delete();

        return back()->with('status', __('انمسح.'));
    }

    /** Learn now instead of waiting for the night. */
    public function run(Request $request, FullaLearning $learning): RedirectResponse
    {
        $this->onlyAdmin($request);
        $done = $learning->learn();
        if (isset($done['error'])) {
            return back()->withErrors(['lesson' => __('ما زبطت المراجعة هلقيت، جرّب كمان شوي.')]);
        }

        return back()->with('status', __('خلصت: :active كلمات صارت تفهمها، :proposed اقتراحات جديدة تستنى موافقتك.', [
            'active' => $done['synonyms_active'], 'proposed' => $done['proposed'] + $done['synonyms_proposed']]));
    }

    private function onlyAdmin(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
    }
}
