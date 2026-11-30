<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\PageRevision;
use App\Services\PageDesign;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PageEditorController extends Controller
{
    private function authorizeEditor(Request $request): void
    {
        abort_unless($request->user()?->is_admin, 403);
    }

    public function edit(Request $request, Page $page, string $locale)
    {
        $this->authorizeEditor($request);
        app()->setLocale($locale);

        return response()->view('editor.page', ['page' => $page, 'locale' => $locale,
            'design' => $page->designs[$locale]['draft'] ?? $page->designs[$locale]['published'] ?? null,
            'revisions' => PageRevision::where('page_id', $page->id)->where('locale', $locale)->latest('id')->limit(30)->get(),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function save(Request $request, Page $page, string $locale, PageDesign $sanitizer)
    {
        $this->authorizeEditor($request);
        abort_if(strlen($request->getContent()) > 2000000, 413, 'Page project is too large.');
        $data = $request->validate([
            'action' => ['required', Rule::in(['draft', 'publish', 'restore', 'reset'])],
            'html' => ['required_unless:action,restore,reset', 'nullable', 'string', 'max:250000'],
            'css' => ['nullable', 'string', 'max:100000'],
            'revision_id' => ['required_if:action,restore', 'nullable', 'integer'],
            'version' => ['required', 'integer', 'min:0'],
        ]);

        return DB::transaction(function () use ($request, $page, $locale, $data, $sanitizer) {
            $page = Page::whereKey($page->id)->lockForUpdate()->firstOrFail();
            $designs = $page->designs ?? [];
            $current = $designs[$locale] ?? [];
            abort_if(($current['version'] ?? 0) !== $data['version'], 409, 'This page was changed by another editor. Reload before saving.');
            if ($data['action'] === 'restore') {
                $revision = PageRevision::where('page_id', $page->id)->where('locale', $locale)->findOrFail($data['revision_id']);
                $design = $revision->design;
            } elseif ($data['action'] === 'reset') {
                $design = $current['published'] ?? $current['draft'] ?? [];
                unset($current['published']);
            } else {
                $design = $sanitizer->sanitize($data['html'], $data['css'] ?? '');
                $design['editor_html'] = $design['html'];
                $design['editor_css'] = str_replace('#visual-page ', '', $design['css']);
                if ($data['action'] === 'publish') {
                    app()->setLocale($locale);
                    $text = trim(strip_tags($design['html']));
                    $headings = preg_match_all('/<h1\b/i', $design['html']);
                    if ($text === '' || $headings !== 1) {
                        throw ValidationException::withMessages(['html' => 'Published pages need visible text and exactly one main heading (H1).']);
                    }
                    $current['published'] = $design;
                }
            }
            if ($data['action'] !== 'reset') {
                $current['draft'] = $design;
            }
            PageRevision::create(['page_id' => $page->id, 'user_id' => $request->user()->id,
                'locale' => $locale, 'design' => $design, 'action' => $data['action']]);
            $current['version'] = $data['version'] + 1;
            $designs[$locale] = $current;
            $page->update(['designs' => $designs]);

            return response()->json(['saved' => true, 'version' => $current['version'], 'action' => $data['action'],
                'notice' => 'Saved with validated HTML/CSS. Unsupported markup and styles are removed; review the saved preview.']);
        });
    }

    public function preview(Request $request, Page $page, string $locale)
    {
        $this->authorizeEditor($request);
        app()->setLocale($locale);
        $design = $page->designs[$locale]['draft'] ?? null;
        abort_unless($design, 404);

        return response()->view('public.content', ['page' => $page, 'previewDesign' => $design, 'locale' => $locale])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function upload(Request $request)
    {
        $this->authorizeEditor($request);
        $request->validate(['files' => ['required', 'array', 'max:10'],
            'files.*' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:4096'],
            'rights_confirmed' => ['required', 'accepted'],
        ]);
        $images = [];
        foreach ($request->file('files') as $file) {
            $path = $file->store('uploads/pages', 'media');
            abort_unless($path, 500, 'Image storage failed.');
            $images[] = ['src' => Storage::disk('media')->url($path)];
        }

        return response()->json(['data' => $images]);
    }
}
