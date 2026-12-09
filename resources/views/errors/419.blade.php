@extends('errors.minimal')

@section('code', '419')
@section('message', __('app.errors.419'))
@section('actions')
    <a class="btn btn-primary" href="{{ route('login') }}">{{ __('app.ux.login_again') }}</a>
@endsection
