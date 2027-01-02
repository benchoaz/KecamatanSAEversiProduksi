@extends('layouts.kecamatan')

@section('title', 'Tulis Berita Baru')

@section('content')
<div class="container-fluid px-4 py-4">
    @include('kecamatan.berita.partials._form-workspace')
</div>
@endsection

@section('modal')
    @include('kecamatan.partials.social_studio._audio-library-modal')
@endsection
