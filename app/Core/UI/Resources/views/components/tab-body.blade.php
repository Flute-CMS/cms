@aware(['name' => null])
<div {{ $attributes->merge(['class' => 'tabs__content']) }} data-name="tab__{{ preg_replace('/[^\w-]/', '_', (string) $name) }}">
    {{ $slot }}
</div>
