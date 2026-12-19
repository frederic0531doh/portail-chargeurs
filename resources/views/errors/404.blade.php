{{-- Administration : page d'origine de Laravel, inchangée. Ailleurs : page du portail. --}}
@extends(request()->is('admin', 'admin/*') ? 'errors::minimal' : 'portail.errors.show')

@section('title', __('Not Found'))
@section('code', '404')
@section('message', __('Not Found'))
