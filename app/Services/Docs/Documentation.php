<?php

namespace App\Services\Docs;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** One-page HTML documentation, assembled from the project's Markdown files plus the generated API reference. */
class Documentation
{
    // Section id => [title, icon before its heading, Markdown file relative to the backend root]; null marks the API reference.
    private const SECTIONS = [
        'introduction' => ['Introduction', '📘', 'docs/src/introduction.md'],
        'backend' => ['Backend & admin panel', '🖥️', 'README.md'],
        'deployment' => ['Deployment', '⚙️', 'DEPLOYMENT.md'],
        'mobile-setup' => ['Mobile app setup', '📱', 'docs/src/mobile-setup.md'],
        'rider-app' => ['Rider app', '📍', '../ridex_rider/README.md'],
        'driver-app' => ['Driver app', '🚗', '../ridex_driver/README.md'],
        'core' => ['Shared app code', '🧩', '../ridex_rider/packages/ridex_core/README.md'], // each app ships an identical copy
        'api' => ['API reference', '🔌', null],
        'credits' => ['Credits & licenses', '📜', 'docs/src/credits.md'],
        'troubleshooting' => ['Troubleshooting & FAQ', '🧰', 'docs/src/troubleshooting.md'],
        'support' => ['Support & Contact', '📧', 'docs/src/support.md'],
    ];

    // Links between the Markdown files become links between sections.
    private const LINK_TARGETS = ['README.md' => '#backend', 'DEPLOYMENT.md' => '#deployment', 'credits.md' => '#credits', 'mobile-setup.md' => '#mobile-setup', 'support.md' => '#support'];

    private const MARKDOWN_OPTIONS = ['html_input' => 'escape', 'allow_unsafe_links' => false];

    /** The white-label logo (see README → White-labeling), shown in the sidebar. */
    private const LOGO = 'images/brand/logo.svg';

    /** Figures are numbered through the whole page. */
    private int $figures = 0;

    /** @var list<string> */
    private array $missingScreenshots = [];

    /** The Postman collection supplies the API reference section. */
    public function __construct(private readonly ApiCollection $api) {}

    /** Screenshots the Markdown refers to whose files don't exist yet: left out of the last render(). */
    public function missingScreenshots(): array
    {
        return $this->missingScreenshots;
    }

    /** The whole page: each Markdown section (missing files are skipped), the API reference, the logo and the changelog's version. */
    public function render(): string
    {
        $this->figures = 0;
        $this->missingScreenshots = [];
        $sections = [];
        foreach (self::SECTIONS as $id => [$title, $icon, $file]) {
            if ($file === null) {
                $collection = $this->api->build();
                $sections[] = $this->section($id, $title, $icon, view('docs.api', [
                    'introduction' => new HtmlString(Str::markdown($collection['info']['description'], self::MARKDOWN_OPTIONS)),
                    'groups' => $this->apiGroups($collection['item']),
                ])->render());
            } elseif (is_file($path = base_path($file))) {
                $markdown = preg_replace('/\A#\s.*\R+/', '', (string) file_get_contents($path)); // the section title replaces the file's own
                $sections[] = $this->section($id, $title, $icon, $this->figures($this->links(Str::markdown($markdown, self::MARKDOWN_OPTIONS))));
            }
        }

        return view('docs.index', [
            'product' => config('app.name'),
            'version' => $this->version(),
            'logo' => is_file($logo = resource_path(self::LOGO)) ? new HtmlString((string) file_get_contents($logo)) : null,
            'sections' => $sections,
        ])->render();
    }

    /** Headings move one level down (the section title is the h2) and get ids for the table of contents. */
    private function section(string $id, string $title, string $icon, string $html): array
    {
        $headings = [];
        $used = [];
        $html = preg_replace_callback('#<h([2-5])>(.*?)</h\1>#s', function (array $match) use ($id, &$headings, &$used) {
            $text = html_entity_decode(strip_tags($match[2]));
            $slug = $id.'-'.Str::slug($text);
            $used[$slug] = ($used[$slug] ?? 0) + 1;
            $slug .= $used[$slug] > 1 ? '-'.$used[$slug] : '';
            if ($match[1] === '2') {
                $headings[] = ['id' => $slug, 'text' => $text];
            }
            $level = (int) $match[1] + 1;

            return "<h{$level} id=\"{$slug}\">{$match[2]}</h{$level}>";
        }, $html);

        return ['id' => $id, 'title' => $title, 'icon' => $icon, 'html' => new HtmlString($html), 'headings' => $headings];
    }

    /** Points links to another Markdown file at its section and makes docs/ paths page-relative; external links stay as they are. */
    private function links(string $html): string
    {
        return preg_replace_callback('#(href|src)="([^"]*)"#', function (array $match) {
            $href = html_entity_decode($match[2]);
            $target = match (true) {
                (bool) preg_match('#^([a-z]+:|\#)#i', $href) => $href,
                // A heading anchor in another file (its GitHub slug) becomes that heading's id in the section: "#section-slug".
                isset(self::LINK_TARGETS[basename(Str::before($href, '#'))]) => self::LINK_TARGETS[basename(Str::before($href, '#'))].(str_contains($href, '#') ? '-'.Str::after($href, '#') : ''),
                // This page lives in docs/; app READMEs reach it through ../ridex_backend/docs/.
                (bool) preg_match('#^(\.\./ridex_backend/)?docs/#', $href) => preg_replace('#^(\.\./ridex_backend/)?docs/#', '', $href),
                default => $href,
            };

            return $match[1].'="'.e($target).'"';
        }, $html);
    }

    /** A screenshot on a line of its own becomes a numbered figure, captioned with its alt text. */
    private function figures(string $html): string
    {
        return preg_replace_callback('#<p><img src="([^"]+)" alt="([^"]*)" /></p>#', function (array $match) {
            $src = html_entity_decode($match[1]);
            // A screenshot still to be taken (e.g. of Xcode) appears once its file is added and the page rebuilt.
            if (str_starts_with($src, 'assets/') && ! is_file(base_path("docs/{$src}"))) {
                $this->missingScreenshots[] = $src;

                return '';
            }
            $this->figures++;

            return "<figure><img src=\"{$match[1]}\" alt=\"{$match[2]}\" /><figcaption>Figure {$this->figures}: {$match[2]}</figcaption></figure>";
        }, $html);
    }

    /** Postman folders flattened into titled endpoint groups, e.g. "Rider › Rides". */
    private function apiGroups(array $items, string $prefix = ''): array
    {
        $groups = [];
        $endpoints = [];
        foreach ($items as $item) {
            if (isset($item['item'])) {
                $groups = [...$groups, ...$this->apiGroups($item['item'], $prefix === '' ? $item['name'] : "{$prefix} › {$item['name']}")];

                continue;
            }
            $request = $item['request'];
            $endpoints[] = [
                'name' => $item['name'],
                'method' => $request['method'],
                'path' => '/api/v1/'.implode('/', $request['url']['path']),
                'public' => ($request['auth']['type'] ?? null) === 'noauth',
                'html' => new HtmlString(Str::markdown($request['description'], self::MARKDOWN_OPTIONS)),
            ];
        }

        return $endpoints ? [['title' => $prefix, 'endpoints' => $endpoints], ...$groups] : $groups;
    }

    /** The newest "## x.y.z" heading of the changelog. */
    private function version(): ?string
    {
        $changelog = is_file($path = base_path('CHANGELOG.md')) ? (string) file_get_contents($path) : '';

        return preg_match('/^##\s+v?(\d+\.\d+\.\d+)/m', $changelog, $match) ? $match[1] : null;
    }
}
