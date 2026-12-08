@extends('chikara::layouts.panel')

@section('title', __('chikara::chikara.auth.reset'))

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">{{ __('chikara::chikara.auth.reset') }}</h1>
                    <form method="POST" action="{{ route('chikara.password.update') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <x-chikara::form.input name="email" type="email" :label="__('chikara::chikara.auth.email')" :value="old('email', request('email'))" required />
                        <x-chikara::form.input name="password" type="password" :label="__('chikara::chikara.auth.password')" required />
                        <x-chikara::form.input name="password_confirmation" type="password" :label="__('chikara::chikara.auth.confirm_password')" required />
                        <div class="d-flex w-100 flex-wrap justify-content-end align-items-center gap-2">
                            <button class="btn btn-primary" type="submit">{{ __('chikara::chikara.auth.reset') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
