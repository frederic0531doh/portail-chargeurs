{{-- Administration : page d'origine de Laravel, inchangée. Ailleurs : page du portail. --}}
@extends(request()->is('admin', 'admin/*') ? 'errors::minimal' : 'portail.errors.show')

@section('title', __('Page Expired'))
@section('code', '419')
@section('message', __('Page Expired'))
