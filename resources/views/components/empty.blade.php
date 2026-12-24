@props(['icon' => 'inbox', 'title'])
<div class="empty">
    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
    <p><strong>{{ $title }}</strong></p>
    {{ $slot }}
</div>
