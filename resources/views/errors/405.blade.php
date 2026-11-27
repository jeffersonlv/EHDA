@extends('errors.minimal')

@section('code', $exception->getStatusCode())
@section('message', __('app.errors.405'))
