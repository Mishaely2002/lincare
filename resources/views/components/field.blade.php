@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'autocomplete' => null])
@php $id = 'f_'.str_replace(['[', ']', '.'], '_', $name); $err = $errors->first($name); @endphp
<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="field-label">{{ $label }} @if ($required)<span class="text-red" aria-hidden="true">*</span>@endif</label>
    @if ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="3" @class(['field', 'is-invalid' => $err]) @required($required)
            @if ($err) aria-invalid="true" aria-describedby="{{ $id }}_err" @endif {{ $attributes->except('class') }}>{{ old($name, $value) }}</textarea>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
            @class(['field', 'is-invalid' => $err]) @required($required) @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
            @if ($err) aria-invalid="true" aria-describedby="{{ $id }}_err" @endif {{ $attributes->except('class') }}>
    @endif
    @if ($hint && ! $err)<p class="mt-1 text-sm text-muted">{{ $hint }}</p>@endif
    @if ($err)<p id="{{ $id }}_err" class="field-error">{{ $err }}</p>@endif
</div>
