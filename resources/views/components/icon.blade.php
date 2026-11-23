@props(['name'])

<i data-lucide="{{ $name }}" {{ $attributes->class([
    'lucide-icon inline-flex shrink-0',
    'size-4' => ! $attributes->has('class'),
]) }} aria-hidden="true"></i>
