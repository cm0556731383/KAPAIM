<?php

use App\Models\ExternalOperation;
use App\Services\DashboardMetrics;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The bell (2026-12-22): process alerts — integration failures, contacts
 * missing in Smove, documents that didn't go out (DashboardMetrics::alerts()). Shown in the top bar of every page
 * and on the work screen's greeting band; refreshes itself every minute.
 */
new class extends Component
{
    /** A task was put off in ⚡postpone-task's window: rendering again reads the lists anew. */
    #[On('task-postponed')]
    public function refreshTasks(): void {}

    #[Computed]
    public function alerts()
    {
        return app(DashboardMetrics::class)->alerts(auth()->user());
    }

    /** "טופל" on an integration failure — hidden from the bell from now on. */
    public function dismiss(string $key): void
    {
        abort_unless(auth()->user()->can('settings.view'), 403);

        if (preg_match('/^op-(\d+)$/', $key, $m)) {
            ExternalOperation::whereKey((int) $m[1])->where('status', ExternalOperation::STATUS_FAILED)->update(['dismissed_at' => now()]);
        }

        unset($this->alerts);
    }
};
?>

<div class="bell" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false" wire:poll.60s.visible>
    @php $count = $this->alerts->count(); @endphp
    <button type="button" class="tool-btn" @click="open = ! open" :aria-expanded="open"
        aria-label="{{ $count ? "התרעות: {$count}" : 'התרעות — אין חדשות' }}" title="התרעות">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9a6 6 0 1 1 12 0c0 4.5 1.6 6.4 2.4 7.2a.5.5 0 0 1-.4.8H4a.5.5 0 0 1-.4-.8C4.4 15.4 6 13.5 6 9Z"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>
        @if ($count)
            <span class="bell-count ltr-num {{ $this->alerts->contains('level', 'error') ? 'is-error' : '' }}">{{ $count > 99 ? '99+' : $count }}</span>
        @endif
    </button>

    <div class="bell-panel" x-show="open" x-cloak x-transition.origin.top style="display:none" role="dialog" aria-label="התרעות">
        <div class="bell-head">
            <strong>התרעות</strong>
            <span>{{ $count ? $count.' פתוחות' : '' }}</span>
        </div>
        @forelse ($this->alerts as $alert)
            <div class="bell-item is-{{ $alert['level'] }}" wire:key="alert-{{ $alert['key'] }}">
                <a href="{{ $alert['url'] }}">
                    <span class="bell-item-label">{{ $alert['label'] }}</span>
                    @if ($alert['subtitle'])<span class="bell-item-sub">{{ $alert['subtitle'] }}</span>@endif
                </a>
                @isset($alert['postpone'])
                    <x-postpone-button :item="$alert['postpone']" :title="$alert['label']" />
                @endisset
                @if ($alert['dismissible'])
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="dismiss('{{ $alert['key'] }}')">טופל</button>
                @endif
            </div>
        @empty
            <div class="bell-empty">הכול תקין. אין תקלות או עיכובים בתהליכים.</div>
        @endforelse
    </div>
</div>
