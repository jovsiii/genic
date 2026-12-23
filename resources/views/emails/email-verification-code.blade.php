<x-mail::message>
# Verify your email

Hi {{ $name }},

Use this six-digit code to verify your GENIC account:

# {{ $code }}

The code expires in 10 minutes. If you did not request it, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
