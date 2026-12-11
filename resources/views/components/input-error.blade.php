@props(['messages'])

@if ($messages)
    <ul role="alert" {{ $attributes->merge(['class' => 'text-xs font-medium text-red-600 space-y-1']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
