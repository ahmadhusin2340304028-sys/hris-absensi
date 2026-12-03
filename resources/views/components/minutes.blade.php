@props(['value'])@php($minutes = (int) $value){{ $minutes > 0 ? intdiv($minutes, 60).'j '.($minutes % 60).'m' : '-' }}
