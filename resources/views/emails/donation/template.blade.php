@props([
    'title',
    'preheader',
    'ctaUrl',
    'ctaLabel',
    'body'
])

<x-emails.donation-layout
    :title="$title"
    :preheader="$preheader"
    :cta-url="$ctaUrl"
    :cta-label="$ctaLabel"
>
    {!! $body !!}
</x-emails.donation-layout>
