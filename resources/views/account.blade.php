@extends('chikara::layouts.panel')

@section('title', __('chikara::chikara.account'))

@section('content')
    <h1 class="h3 mb-3">{{ __('chikara::chikara.account') }}</h1>
    <form method="POST" action="{{ route('chikara.account.update') }}" class="col-lg-6">
        @csrf
        @method('PUT')
        <x-form.input name="name" :label="__('chikara::chikara.name')" :value="old('name', $user->name)" required />
        <x-form.input name="email" type="email" :label="__('chikara::chikara.auth.email')" :value="old('email', $user->email)" required />
        <x-form.input name="password" type="password" :label="__('chikara::chikara.auth.password')" />
        <x-form.input name="password_confirmation" type="password" :label="__('chikara::chikara.auth.confirm_password')" />
        <button class="btn btn-primary" type="submit">{{ __('chikara::chikara.save') }}</button>
    </form>
@endsection
