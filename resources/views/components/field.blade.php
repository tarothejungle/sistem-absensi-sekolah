{{-- Label, isian, petunjuk, dan pesan salah selalu satu paket. Isi slot dipakai untuk select atau textarea ber-id sama. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'id' => null, 'strong' => false])
@php
    $id ??= $name;
    // Aturan yang sama dengan App\Support\PasswordPolicy, supaya ketahuan sebelum dikirim.
    $strength = $strong ? ['pattern' => '(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{8,}', 'title' => 'Minimal 8 karakter, campuran huruf besar, huruf kecil, angka, dan simbol.', 'autocomplete' => 'new-password'] : [];
    $hint ??= $strength['title'] ?? null;
    $errorKey = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $describedBy = trim(($hint ? $id.'-hint ' : '').($errors->has($errorKey) ? $id.'-error' : ''));
    $extra = array_filter([
        'aria-describedby' => $describedBy ?: null,
        'aria-invalid' => $errors->has($errorKey) ? 'true' : null,
    ]);
@endphp
<div class="f">
    <label for="{{ $id }}">{{ $label }}</label>
    @if ($slot->isNotEmpty())
        {{ $slot }}
    @elseif ($type === 'password')
        <div class="pw">
            <input {{ $attributes->merge(['type' => 'password', 'id' => $id, 'name' => $name] + $strength + $extra) }}>
            <button type="button" class="eye" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
    @else
        <input {{ $attributes->merge(['type' => $type, 'id' => $id, 'name' => $name] + ($type === 'file' ? [] : ['value' => $value]) + $extra) }}>
    @endif
    @if ($hint)
        <small id="{{ $id }}-hint">{{ $hint }}</small>
    @endif
    @error($errorKey)
        <p class="err" id="{{ $id }}-error">{{ $message }}</p>
    @enderror
</div>
