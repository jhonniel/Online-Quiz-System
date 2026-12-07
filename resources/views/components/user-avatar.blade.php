@props([
    'user',
    'size' => 'md',
    'alt' => null,
])

@php
    $sizes = [
        'xs' => 'w-6 h-6',
        'sm' => 'w-8 h-8',
        'md' => 'w-10 h-10',
        'lg' => 'w-12 h-12',
        'xl' => 'w-16 h-16',
    ];
    $sizeClass = $sizes[$size] ?? $sizes['md'];
    $label = $alt ?? ($user->name ?? 'User');
@endphp

<img {{ $attributes->merge([
    'src' => $user->getProfilePictureUrl(),
    'alt' => $label,
    'class' => $sizeClass.' rounded-full object-cover bg-indigo-100 flex-shrink-0',
]) }}>
