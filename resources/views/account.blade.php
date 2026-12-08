@extends('chikara::layouts.panel')

@section('title', __('chikara::chikara.account'))

@section('content')
    <x-chikara::page-heading :title="__('chikara::chikara.account')">
        <x-slot:actions>
            <a class="btn btn-outline-secondary" href="{{ route('chikara.dashboard') }}">{{ __('chikara::chikara.cancel') }}</a>
            <button class="btn btn-primary" type="submit" form="chikara-account">{{ __('chikara::chikara.save') }}</button>
        </x-slot:actions>
    </x-chikara::page-heading>
    <form id="chikara-account" method="POST" action="{{ route('chikara.account.update') }}" class="col-lg-6">
        @csrf
        @method('PUT')
        <x-chikara::form.input name="name" :label="__('chikara::chikara.name')" :value="old('name', $user->name)" required />
        <x-chikara::form.input name="email" type="email" :label="__('chikara::chikara.auth.email')" :value="old('email', $user->email)" required />
        <x-chikara::form.input name="current_password" type="password" :label="__('chikara::chikara.auth.current_password')" />
        <x-chikara::form.input name="password" type="password" :label="__('chikara::chikara.auth.password')" />
        <x-chikara::form.input name="password_confirmation" type="password" :label="__('chikara::chikara.auth.confirm_password')" />
        <div class="d-flex w-100 flex-wrap justify-content-end align-items-center gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('chikara.dashboard') }}">{{ __('chikara::chikara.cancel') }}</a>
            <button class="btn btn-primary" type="submit">{{ __('chikara::chikara.save') }}</button>
        </div>
    </form>
@endsection
