{{-- Administration : page d'origine de Laravel, inchangée. Portail : message clair et délai d'attente. --}}
@extends(request()->is('admin', 'admin/*') ? 'errors::minimal' : 'portail.auth.throttled')

@section('title', __('Too Many Requests'))
@section('code', '429')
@section('message', __('Too Many Requests'))
