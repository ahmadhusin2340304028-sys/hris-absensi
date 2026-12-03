@props(['status'])

@php
    $value = $status instanceof \BackedEnum ? $status->value : (string) $status;
    $label = is_object($status) && method_exists($status, 'label') ? $status->label() : ucfirst($value);
    $tone = [
        'present' => 'success', 'approved' => 'success',
        'late' => 'warning', 'pending' => 'warning',
        'leave' => 'info', 'permission' => 'info', 'sick' => 'info',
        'absent' => 'danger', 'rejected' => 'danger',
        'holiday' => 'secondary', 'cancelled' => 'secondary',
    ][$value] ?? 'secondary';
@endphp

<span class="badge rounded-pill bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis">{{ $label }}</span>
