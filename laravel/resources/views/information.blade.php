@extends('layout')
@section('content')
<article class="panel"><h1>{{ $page['title'] }}</h1>
@foreach ($page['sections'] as [$heading, $body])
<h2>{{ $heading }}</h2><p>{{ $body }}</p>
@endforeach
</article>
@endsection
