@extends('layouts.app')

@section('title', 'Template event — Joinara')
@section('content')
    <h1>Template untuk semua event</h1>
    <p>Pilih arah visual sebelum membuat undangan. Semua template bisa dipakai untuk wedding, ulang tahun, komunitas, konser, kantor, dan acara lain.</p>
    <div class="card-grid">
        @foreach(\App\Http\Controllers\EventController::TEMPLATES as $key => $template)
            <article class="card">
                <div class="template-sample template-{{ $key }}" aria-hidden="true"><span>{{ $template['name'] }}</span></div>
                <h2>{{ $template['name'] }}</h2>
                <p>{{ $template['description'] }}</p>
                <a class="btn" href="{{ route('events.create', ['template_key' => $key, 'event_type' => $template['types'][0]]) }}">Pakai template</a>
            </article>
        @endforeach
    </div>
@endsection
