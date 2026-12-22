@extends('auth.layout')

@section('title', 'Register')
@section('heading')Join the <em>club.</em>@endsection
@section('intro', 'Create your GENIC account and make yourself at home.')

@section('form')
    <form method="POST" action="{{ route('register.store') }}" class="auth-form">
        @csrf
        <label for="name">NAME</label>
        <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" maxlength="255" required autofocus aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" @error('name') aria-describedby="name-error" @enderror>
        @error('name') <p class="field-error" id="name-error" role="alert">{{ $message }}</p> @enderror
        <label for="email">EMAIL ADDRESS</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" maxlength="255" required aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @error('email') aria-describedby="email-error" @enderror>
        @error('email') <p class="field-error" id="email-error" role="alert">{{ $message }}</p> @enderror
        <label for="password">PASSWORD</label>
        <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" aria-describedby="password-help @error('password') password-error @enderror">
        <p class="field-help" id="password-help">At least 8 characters.</p>
        @error('password') <p class="field-error" id="password-error" role="alert">{{ $message }}</p> @enderror
        <label for="password_confirmation">CONFIRM PASSWORD</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        <label class="remember-label" id="show-passwords-label" hidden><input id="show-passwords" type="checkbox" aria-controls="password password_confirmation"> Show passwords</label>
        <button class="button button-dark auth-submit" type="submit">CREATE ACCOUNT <span aria-hidden="true">↗</span></button>
    </form>
    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Log in ↗</a></p>
    <script src="{{ asset('js/register.js').'?v='.filemtime(public_path('js/register.js')) }}" defer></script>
@endsection
