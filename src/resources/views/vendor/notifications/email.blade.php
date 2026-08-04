<x-mail::message>
{{-- Greeting --}}
@if (! empty($greeting))
# {{ $greeting }}
@elseif ($level === 'error')
# Có một việc cần bạn kiểm tra
@else
# Xin chào,
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@else
Thân mến,<br>
Nestify
@endif

{{-- Accessible fallback for clients that block styled buttons --}}
@isset($actionText)
<x-slot:subcopy>
Nếu nút “{{ $actionText }}” không hoạt động, hãy chạm vào liên kết bên dưới hoặc sao chép nó vào trình duyệt:<br><br>
<a href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; min-height: 44px; line-height: 22px; overflow-wrap: anywhere; word-break: break-word;">{{ $displayableActionUrl }}</a>
</x-slot:subcopy>
@endisset
</x-mail::message>
