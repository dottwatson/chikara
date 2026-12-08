@extends('chikara::layouts.panel')

@section('title', __('chikara::chikara.auth.login'))

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">{{ config('chikara.name') }}</h1>
                    <form method="POST" action="{{ route('chikara.login.store') }}">
                        @csrf
                        <x-chikara::form.input name="email" type="email" :label="__('chikara::chikara.auth.email')" :value="old('email')" required />
                        <x-chikara::form.input name="password" type="password" :label="__('chikara::chikara.auth.password')" required />
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                            <label class="form-check-label" for="remember">{{ __('chikara::chikara.auth.remember') }}</label>
                        </div>
                        <div class="d-flex w-100 flex-wrap justify-content-end align-items-center gap-2">
                            <a href="{{ route('chikara.password.request') }}">{{ __('chikara::chikara.auth.forgot') }}</a>
                            <button class="btn btn-primary" type="submit">{{ __('chikara::chikara.auth.login') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
