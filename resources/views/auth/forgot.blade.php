@extends('chikara::layouts.panel')

@section('title', __('chikara::chikara.auth.forgot'))

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">{{ __('chikara::chikara.auth.forgot') }}</h1>
                    <form method="POST" action="{{ route('chikara.password.email') }}">
                        @csrf
                        <x-chikara::form.input name="email" type="email" :label="__('chikara::chikara.auth.email')" :value="old('email')" required />
                        <div class="d-flex w-100 flex-wrap justify-content-end align-items-center gap-2">
                            <button class="btn btn-primary" type="submit">{{ __('chikara::chikara.auth.send_link') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
