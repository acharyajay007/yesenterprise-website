<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Visual editor | {{ $page->slug }}</title>
    @vite(['resources/js/page-editor.js'])
</head>
<body class="editor-body">
    <header class="editor-toolbar">
        <a href="{{ \App\Filament\Resources\Pages\PageResource::getUrl('edit', ['record' => $page]) }}">Back to page editor</a>
        <strong>{{ $page->text('title') ?: $page->slug }} / {{ strtoupper($locale) }}</strong>
        @foreach(config('website.locales') as $language)
            <a href="{{ route('editor.edit', ['page' => $page->id, 'locale' => $language]) }}">{{ strtoupper($language) }}</a>
        @endforeach
        <label>Canvas <select id="editor-device"><option>Desktop</option><option>Tablet</option><option>Mobile</option></select></label>
        <button type="button" id="editor-undo">Undo</button>
        <button type="button" id="editor-redo">Redo</button>
        <button type="button" data-editor-action="draft">Save draft</button>
        <button type="button" data-editor-action="publish">Publish design</button>
        <a href="{{ route('editor.preview', ['page' => $page->id, 'locale' => $locale]) }}" target="_blank" rel="noopener">Preview saved draft</a>
        <button type="button" data-editor-action="reset">Use original layout</button>
    </header>
    <div class="editor-help">Drag sections onto the canvas; select any element to change text, images, links and styles. Use desktop, tablet and mobile preview. Publishing replaces page content, not the shared header/footer. Existing enquiry/application forms and catalogue listings remain below the design. Custom scripts, forms and unsafe styles are not allowed. Save before changing language.</div>
    <div class="editor-controls">
        <label><input id="image-rights" type="checkbox"> I confirm publication rights for uploaded images.</label>
        <label>Revision <select id="editor-revision"><option value="">Select saved revision</option>@foreach($revisions as $revision)<option value="{{ $revision->id }}">#{{ $revision->id }} {{ $revision->action }} {{ $revision->created_at }}</option>@endforeach</select></label>
        <button type="button" data-editor-action="restore">Restore to draft</button>
        <span id="editor-status" role="status" aria-live="polite">Ready</span>
    </div>
    <script type="application/json" id="editor-data">{!! \Illuminate\Support\Js::encode([
        'saveUrl' => route('editor.save', ['page' => $page->id, 'locale' => $locale]),
        'uploadUrl' => route('editor.upload'),
        'version' => $page->designs[$locale]['version'] ?? 0,
        'design' => $design,
        'title' => $page->text('title'),
        'description' => $page->text('description'),
        'catalogueUrl' => route('catalogue', ['locale' => $locale]),
        'contactUrl' => route('contact', ['locale' => $locale]),
        'styles' => [asset('vendor/industro/css/bootstrap.min.css'), asset('style.css'), asset('website.css'), asset('showcase.css')],
    ]) !!}</script>
    <div id="page-editor"></div>
</body>
</html>
