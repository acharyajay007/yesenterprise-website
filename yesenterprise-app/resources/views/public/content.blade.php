@extends('layouts.public', ['title' => $page->text('title'), 'description' => $page->text('seo_description')])
@section('content')
<div class="wrap section"><h1>{{ $page->text('title') }}</h1><p>{{ $page->text('description') }}</p></div>
@endsection
