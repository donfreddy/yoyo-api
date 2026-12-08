<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Enums\AppTarget;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Cms\FaqRequest;
use App\Models\ActivityLog;
use App\Models\Faq;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Help-centre questions, grouped by category and ordered per app (GET /api/v1/content/faqs). */
class FaqController extends Controller
{
    /** Questions grouped by category, then in display order, on tabs by target app: all, rider, driver or both. */
    public function index(Request $request): View
    {
        $app = in_array($request->query('app'), AppTarget::values(), true) ? $request->query('app') : 'all';

        return view('admin.cms.faqs.index', [
            'faqs' => Faq::query()->when($app !== 'all', fn ($query) => $query->where('app', $app))
                ->orderBy('category')->orderBy('sort_order')->orderBy('id')
                ->paginate((int) setting('admin.per_page'))->withQueryString(),
            'app' => $app,
            'tabs' => ['all' => __('All')] + AppTarget::options(),
        ]);
    }

    /** Blank form for a new question: both apps, "general" category, sort order 0, active. */
    public function create(): View
    {
        return $this->form(new Faq(['app' => AppTarget::Both, 'category' => 'general', 'sort_order' => 0, 'is_active' => true]));
    }

    /** Adds the question and answer with their translations, and logs it. */
    public function store(FaqRequest $request): RedirectResponse
    {
        $faq = Faq::create($request->faqData());
        ActivityLog::record('created', 'Created FAQ “'.str($faq->question)->limit(60).'”', $faq);

        return redirect()->route('admin.cms.faqs.index')->with('success', __('Question added.'));
    }

    /** Edit form for the question, its answer and their translations. */
    public function edit(Faq $faq): View
    {
        return $this->form($faq);
    }

    /** Saves the question and logs it; languages not on the form keep their translations. */
    public function update(FaqRequest $request, Faq $faq): RedirectResponse
    {
        $faq->update($request->faqData($faq));
        ActivityLog::record('updated', 'Updated FAQ “'.str($faq->question)->limit(60).'”', $faq);

        return redirect()->route('admin.cms.faqs.index')->with('success', __('Question updated.'));
    }

    /** Deletes the question for good and logs it. */
    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete();
        ActivityLog::record('deleted', 'Deleted FAQ “'.str($faq->question)->limit(60).'”', $faq);

        return redirect()->route('admin.cms.faqs.index')->with('success', __('Question deleted.'));
    }

    /** Shared create / edit form; the category field suggests the categories already in use. */
    private function form(Faq $faq): View
    {
        return view('admin.cms.faqs.form', [
            'faq' => $faq,
            'apps' => AppTarget::options(),
            'categories' => Faq::query()->distinct()->orderBy('category')->pluck('category')->all(),
        ]);
    }
}
