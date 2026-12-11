@props(['title' => null])

@extends('layout.master_layout')

@section('body-attributes') class="material-menu" id="top" @endsection

@section('content')
    @include('layout.main_nav_header')
    @include('layout.main_sidebar')
    <section class="main-container" role="main">
        @if($title)
            <div class="header">
                <div class="header-content"><h1 class="page-title">{{ $title }}</h1></div>
            </div>
        @endif
        <div class="container-fluid page-content">
            @if(session('hr_status'))
                <div class="alert alert-success" role="status">{{ session('hr_status') }}</div>
            @endif
            {{ $slot }}
        </div>
    </section>
    @include('includes.scroll_top')
@endsection
