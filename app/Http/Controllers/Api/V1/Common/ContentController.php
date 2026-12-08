<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Enums\AppTarget;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Banner;
use App\Models\CancellationReason;
use App\Models\City;
use App\Models\Faq;
use App\Models\Page;
use App\Models\QuickMessage;
use App\Models\Zone;
use App\Services\Rating\RatingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Public CMS content, translated to the request locale. Lists take ?app=rider|driver. */
class ContentController extends ApiController
{
    /** The information pages an app lists (About, Terms, Privacy...), each with its public web address. */
    public function pages(Request $request): JsonResponse
    {
        $pages = Page::forApp($this->app($request))->orderBy('id')->get()
            ->map(fn (Page $page) => ['slug' => $page->slug, 'title' => $page->translate('title'), 'url' => route('pages.show', $page->slug)]);

        return $this->success($pages);
    }

    /** One active information page by its slug, with the title and content translated; 404 when it is missing or switched off. */
    public function page(string $slug): JsonResponse
    {
        $page = Page::where('slug', $slug)->where('is_active', true)->firstOrFail();

        return $this->success(['slug' => $page->slug, 'title' => $page->translate('title'), 'content' => $page->translate('content')]);
    }

    /** Active help-centre questions for the app, in sort order, each with its category and the translated question and answer. */
    public function faqs(Request $request): JsonResponse
    {
        $faqs = Faq::forApp($this->app($request))->orderBy('sort_order')->get()
            ->map(fn (Faq $faq) => ['id' => $faq->id, 'category' => $faq->category, 'question' => $faq->translate('question'), 'answer' => $faq->translate('answer')]);

        return $this->success($faqs);
    }

    /** Live banners for the zone at ?lat&lng (or ?zone_id); banners without a zone show everywhere. */
    public function banners(Request $request): JsonResponse
    {
        $data = $request->validate([
            'zone_id' => ['nullable', 'integer'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);
        $zoneId = $data['zone_id'] ?? (isset($data['lat']) ? Zone::findByPoint($data['lat'], $data['lng'])?->id : null);

        return $this->success(Banner::live($zoneId)->where('app', '!=', $this->otherApp($request))->get(['id', 'title', 'image', 'action_type', 'action_value']));
    }

    /** Operating cities (driver onboarding picks one). */
    public function cities(): JsonResponse
    {
        return $this->success(City::where('is_active', true)->with('country:id,name')->orderBy('name')->get(['id', 'name', 'country_id'])
            ->map(fn (City $c) => ['id' => $c->id, 'name' => $c->name, 'country' => $c->country?->name]));
    }

    /** The reasons the app offers when cancelling a ride, translated and in sort order. */
    public function cancellationReasons(Request $request): JsonResponse
    {
        return $this->success(CancellationReason::forApp($this->app($request))->orderBy('sort_order')->get()
            ->map(fn (CancellationReason $r) => ['id' => $r->id, 'reason' => $r->translate('reason')]));
    }

    /** One-tap replies the app offers in the trip chat, translated and in sort order. */
    public function quickMessages(Request $request): JsonResponse
    {
        return $this->success(QuickMessage::forApp($this->app($request))->orderBy('sort_order')->get()
            ->map(fn (QuickMessage $m) => ['id' => $m->id, 'message' => $m->translate('message')]));
    }

    /** Compliment tags the app offers when rating the other person. */
    public function ratingTags(Request $request, RatingService $ratings): JsonResponse
    {
        return $this->success($ratings->tags($this->app($request)));
    }

    /** The required ?app value, rider or driver; anything else is a 422 validation error. */
    private function app(Request $request): string
    {
        return $request->validate(['app' => ['required', Rule::in([AppTarget::Rider->value, AppTarget::Driver->value])]])['app'];
    }

    /** The app opposite to ?app, so banners meant only for the other app are left out. */
    private function otherApp(Request $request): string
    {
        return $this->app($request) === AppTarget::Rider->value ? AppTarget::Driver->value : AppTarget::Rider->value;
    }
}
