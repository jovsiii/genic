@extends('auth.layout')

@section('title', 'Log in')
@section('heading')Welcome <em>back.</em>@endsection
@section('intro', 'Good to see you again. Log in to your GENIC account.')

@section('form')
    @if (session('status'))
        <p class="field-help" role="status">{{ session('status') }}</p>
    @endif
    <form method="POST" action="{{ route('login.store') }}" class="auth-form">
        @csrf
        <label for="email">EMAIL ADDRESS</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @error('email') aria-describedby="email-error" @enderror>
        @error('email') <p class="field-error" id="email-error" role="alert">{{ $message }}</p> @enderror
        <label for="password">PASSWORD</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" @error('password') aria-describedby="password-error" @enderror>
        @error('password') <p class="field-error" id="password-error" role="alert">{{ $message }}</p> @enderror
        <label class="remember-label"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Remember me</label>
        <button class="button button-dark auth-submit" type="submit">LOG IN <span aria-hidden="true">↗</span></button>
    </form>
    <p class="auth-switch">New to GENIC? <a href="{{ route('register') }}">Create an account ↗</a></p>
@endsection
