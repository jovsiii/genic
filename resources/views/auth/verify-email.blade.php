@extends('auth.layout')

@section('title', 'Verify your email')
@section('heading')Check your <em>inbox.</em>@endsection
@section('intro', 'Enter the six-digit code we sent to your email address.')

@section('form')
    @if (session('status'))
        <p class="field-help" role="status">{{ session('status') }}</p>
    @endif
    <p class="field-help">{{ $email }}</p>
    @error('email') <p class="field-error" role="alert">{{ $message }}</p> @enderror
    <form method="POST" action="{{ route('verification.code.verify') }}" class="auth-form">
        @csrf
        <label for="code">SIX-DIGIT CODE</label>
        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}" @error('code') aria-describedby="code-error" @enderror>
        @error('code') <p class="field-error" id="code-error" role="alert">{{ $message }}</p> @enderror
        <p class="field-help">Your code expires in 10 minutes.</p>
        <button class="button button-dark auth-submit" type="submit">VERIFY EMAIL <span aria-hidden="true">↗</span></button>
    </form>
    <form method="POST" action="{{ route('verification.code.resend') }}" class="auth-form">
        @csrf
        <button class="button button-dark auth-submit" type="submit">RESEND CODE</button>
    </form>
    <p class="auth-switch">Wrong email? <a href="{{ route('register') }}">Create a new account ↗</a></p>
@endsection
