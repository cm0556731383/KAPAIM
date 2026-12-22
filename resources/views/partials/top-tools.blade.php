{{-- Global search + the bell (2026-12-22): every page's top bar and the work screen's greeting band. --}}
<div class="top-tools">
    @can('search.view')
        <div class="search-pop" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
            <button type="button" class="tool-btn" @click="open = ! open; $nextTick(() => open && $refs.q.focus())" :aria-expanded="open" aria-label="חיפוש גלובלי" title="חיפוש גלובלי">
                <svg aria-hidden="true"><use href="#icon-search"></use></svg>
            </button>
            <form class="search-pop-panel" method="GET" action="{{ route('search') }}" x-show="open" x-cloak x-transition.origin.top style="display:none" role="search">
                <input type="search" name="q" x-ref="q" placeholder="שם, טלפון, מייל או בית ספר" aria-label="חיפוש" autocomplete="off">
                <button type="submit" class="btn btn-primary btn-sm">חיפוש</button>
            </form>
        </div>
    @endcan
    <livewire:notifications-bell />
</div>
