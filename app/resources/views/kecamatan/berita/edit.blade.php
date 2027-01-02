@extends('layouts.kecamatan')

@section('title', 'Edit Berita')

@section('content')
<div class="container-fluid px-4 py-4">
    @if(session('success'))
        <div class="alert alert-success border rounded-3 small mb-3" style="border-color:#bbf7d0;">
            <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border rounded-3 small mb-3">
            <i class="fas fa-exclamation-triangle me-2"></i> {{ session('error') }}
        </div>
    @endif

    @include('kecamatan.berita.partials._form-workspace')
</div>
@endsection

@section('modal')
    @include('kecamatan.partials.social_studio._video-studio-modal')
    @include('kecamatan.partials.social_studio._audio-library-modal')
@endsection
