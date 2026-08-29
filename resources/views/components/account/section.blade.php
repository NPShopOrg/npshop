@props(['title'])

<section {{ $attributes->class(['account-section', 'mb-4']) }}>
    <div class="section-heading">
        <h5 class="section-title mb-0">{{ $title }}</h5>
    </div>

    <div class="section-content">
        {{ $slot }}
    </div>
</section>
