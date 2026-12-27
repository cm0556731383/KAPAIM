{{-- The small icon beside a task: opens ⚡postpone-task's window for it. $item: see App\Services\TaskPostponer. --}}
@props(['item', 'title', 'date' => null])
@php
    $due = $date ? \Illuminate\Support\Carbon::parse($date) : null;
    $detail = ['item' => $item, 'title' => $title, 'date' => $due && $due->gte(today()) ? $due->toDateString() : ''];
@endphp
<button type="button" {{ $attributes->class('postpone-btn') }} x-data @click.prevent.stop="$dispatch('postpone-task', {{ \Illuminate\Support\Js::from($detail) }})" title="דחייה או סימון כטופל" aria-label="דחייה או סימון כטופל: {{ $title }}">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11V7a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h6"/><path d="M8 3v4M16 3v4M4 10h16"/><path d="M21 17h-6m0 0 2.5-2.5M15 17l2.5 2.5"/></svg>
</button>
