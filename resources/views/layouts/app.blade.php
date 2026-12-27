<!DOCTYPE html>
<html lang="he" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'כפיים' }}</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="512x512" href="{{ asset('images/favicon-512.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-180.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Heebo:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-background text-text-primary font-body">

<svg width="0" height="0" style="position:absolute">

    <g id="icon-defs">
        <symbol id="icon-dashboard" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/>
            <rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/>
            <rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/>
            <rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>
        </symbol>
        <symbol id="icon-leads" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 4h16l-6.5 8.5v6L10.5 20v-7.5z"/>
        </symbol>
        <symbol id="icon-customers" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4.5 21V10l7.5-5 7.5 5v11"/>
            <path d="M4 21h16"/>
            <rect x="10" y="14" width="4" height="7"/>
        </symbol>
        <symbol id="icon-payments" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="6" width="18" height="13" rx="2.5"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
            <line x1="6" y1="15" x2="10.5" y2="15"/>
        </symbol>
        <symbol id="icon-mailing" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="5" width="18" height="14" rx="2"/>
            <path d="M3.5 6.5 12 13 20.5 6.5"/>
        </symbol>
        <symbol id="icon-suppliers" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 9.3 5 4h14l1 5.3"/>
            <path d="M3.5 9.3h17l-.6 2.2a2.2 2.2 0 0 1-4.3.2 2.2 2.2 0 0 1-4.3 0 2.2 2.2 0 0 1-4.3 0 2.2 2.2 0 0 1-4.3-.2Z"/>
            <path d="M5.3 11.8V20h13.4v-8.2"/>
            <path d="M10 20v-5h4v5"/>
        </symbol>
        <symbol id="icon-catalog" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 5.3c0-1 .8-1.5 1.9-1.3l5.1 1v14l-5.1-1c-1.1-.2-1.9-.5-1.9-1.5Z"/>
            <path d="M20 5.3c0-1-.8-1.5-1.9-1.3l-5.1 1v14l5.1-1c1.1-.2 1.9-.5 1.9-1.5Z"/>
            <line x1="11" y1="5" x2="11" y2="19"/>
        </symbol>
        <symbol id="icon-documents" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M7 3h6.5L18 7.5V20a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/>
            <path d="M13.5 3v4.5H18"/>
            <line x1="9" y1="13" x2="15" y2="13"/>
            <line x1="9" y1="16.5" x2="15" y2="16.5"/>
        </symbol>
        <symbol id="icon-settings" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <line x1="4" y1="6" x2="20" y2="6"/><circle cx="9" cy="6" r="2"/>
            <line x1="4" y1="12" x2="20" y2="12"/><circle cx="15" cy="12" r="2"/>
            <line x1="4" y1="18" x2="20" y2="18"/><circle cx="10" cy="18" r="2"/>
        </symbol>
        <symbol id="icon-integrations" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 2.5v4"/><path d="M15 2.5v4"/>
            <path d="M6 6.5h12v3a6 6 0 0 1-12 0Z"/>
            <path d="M12 15.5v6"/>
        </symbol>
        <symbol id="icon-users" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="8.5" cy="8" r="3"/>
            <path d="M3 20c0-3.3 2.5-5.7 5.5-5.7s5.5 2.4 5.5 5.7"/>
            <circle cx="17" cy="9" r="2.3"/>
            <path d="M15 14.7c2.5.3 4.5 2.6 4.5 5.3"/>
        </symbol>
        <symbol id="icon-activity" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 7v5l3.5 2"/>
        </symbol>
        <symbol id="icon-import" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3v11"/>
            <path d="M8 10l4 4 4-4"/>
            <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>
        </symbol>
        <symbol id="icon-search" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="10.5" cy="10.5" r="6.5"/>
            <line x1="20" y1="20" x2="15.3" y2="15.3"/>
        </symbol>
        <symbol id="icon-logout" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M15 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h9"/>
            <path d="M10 12h11m0 0-3.5-3.5M21 12l-3.5 3.5"/>
        </symbol>
        {{-- Build-plan 15 (dashboard) — ported from docs/storyboard/dashboard.html --}}
        <symbol id="icon-phone" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 3h3l2 5-2.5 1.5a12 12 0 0 0 5 5L15 12l5 2v3a2 2 0 0 1-2 2C10.5 19 5 13.5 5 6a2 2 0 0 1 1-3Z"/>
        </symbol>
        <symbol id="icon-check" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="8.5"/>
            <path d="M8.2 12.3l2.6 2.6 5-5.2"/>
        </symbol>
        <symbol id="icon-star" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6.5 3.5h11a1 1 0 0 1 1 1V21l-6.5-4-6.5 4V4.5a1 1 0 0 1 1-1Z"/>
        </symbol>
        <symbol id="icon-home" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 10.5 12 4l8 6.5"/>
            <path d="M6 9v10.5h12V9"/>
        </symbol>
        <symbol id="icon-chevron" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M14.5 6 8.5 12l6 6"/>
        </symbol>
        <symbol id="icon-deals" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="8" width="18" height="12" rx="2"/>
            <path d="M8.5 8V6.5a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2V8"/>
            <line x1="3" y1="13.5" x2="21" y2="13.5"/>
        </symbol>
    </g>
</svg>

{{--
    Build-plan 16 — shared toast listener (FR-7.21/FR-7.22/FR-7.23). Any
    component fires `$this->dispatch('notify', type: 'success'|'info'|
    'warning'|'error', message: '...', sticky: bool)` (see
    App\Concerns\Notifies); Livewire turns that into a `notify` browser
    event this single Alpine listener catches, queues, and auto-dismisses —
    except a sticky one (a business error, FR-7.25, or a rule warning),
    which stays until closed.
--}}
<div
    x-data="{
        toasts: [],
        add(toast) {
            const id = Date.now() + Math.random();
            const type = toast.type ?? 'info';
            this.toasts = this.toasts.filter(t => t.message !== toast.message);
            this.toasts.push({ id, type, message: toast.message ?? '' });
            if (! toast.sticky) setTimeout(() => this.remove(id), 5000);
        },
        remove(id) {
            this.toasts = this.toasts.filter(t => t.id !== id);
        },
    }"
    @notify.window="add($event.detail)"
    class="toast-stack"
    aria-live="polite"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div class="toast" :class="'toast-' + toast.type" :role="toast.type === 'error' ? 'alert' : 'status'">
            <span class="toast-icon" x-text="{ success: '✓', info: 'i', warning: '!', error: '!' }[toast.type] ?? 'i'"></span>
            <span class="toast-message" x-text="toast.message"></span>
            <button type="button" class="toast-close" @click="remove(toast.id)" aria-label="סגירה">×</button>
        </div>
    </template>
</div>

{{--
    Build-plan 17 — mobile sidebar toggle (FR-8.20). Below the 768px
    breakpoint the sidebar is hidden off-canvas (see .sidebar / .sidebar.is-open
    in layout.css) and this hamburger bar takes its place; above it, both the
    toggle bar and the backdrop stay hidden and `sidebarOpen` is simply
    unused. Same lightweight x-data pattern as the build-plan 16 toast
    listener above — no new JS file needed.
--}}
<div class="app" x-data="{ sidebarOpen: false }">
    <button type="button" class="mobile-topbar-toggle" @click="sidebarOpen = ! sidebarOpen" aria-label="פתיחת/סגירת תפריט">
        <svg viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="20" y2="17"/></svg>
        <span class="mobile-topbar-brand"><img src="{{ asset('images/logo-transparent.png') }}" alt="כפיים"></span>
    </button>

    <div class="sidebar-backdrop" :class="{ 'is-visible': sidebarOpen }" @click="sidebarOpen = false"></div>

    <aside class="sidebar" :class="{ 'is-open': sidebarOpen }">
        <a href="{{ url('/') }}" class="brand"><img src="{{ asset('images/logo-transparent.png') }}" alt="כפיים — חווית תוכן מהדהדת"></a>

        <div class="sidebar-scroll">
            <nav>
                @can('dashboard.view')
                <a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}"><svg><use href="#icon-dashboard"></use></svg>מסך עבודה</a>
                @endcan
                @can('leads.view')
                <a href="{{ route('leads') }}" class="{{ request()->routeIs('leads') || request()->routeIs('lead-detail') ? 'active' : '' }}"><svg><use href="#icon-leads"></use></svg>לידים</a>
                @endcan
                @can('customers.view')
                <a href="{{ route('customers') }}" class="{{ request()->routeIs('customers') || request()->routeIs('customer-detail') ? 'active' : '' }}"><svg><use href="#icon-customers"></use></svg>לקוחות</a>
                @endcan
                @can('payments.view')
                <a href="{{ route('collections') }}" class="{{ request()->routeIs('collections') ? 'active' : '' }}"><svg><use href="#icon-payments"></use></svg>גבייה ותשלומים</a>
                @endcan
                @can('mailing-lists.view')
                <a href="{{ route('mailing-lists') }}" class="{{ request()->routeIs('mailing-lists') ? 'active' : '' }}"><svg><use href="#icon-mailing"></use></svg>רשימות תפוצה</a>
                @endcan
                @can('finance.view')
                <a href="{{ route('suppliers') }}" class="{{ request()->routeIs('suppliers') || request()->routeIs('expenses') || request()->routeIs('cashflow-report') ? 'active' : '' }}"><svg><use href="#icon-suppliers"></use></svg>ספקים והוצאות</a>
                @endcan
            </nav>
            <nav>
                @can('catalog.view')
                <a href="{{ route('programs-catalog') }}" class="{{ request()->routeIs('programs-catalog') ? 'active' : '' }}"><svg><use href="#icon-catalog"></use></svg>קטלוג תוכניות</a>
                @endcan
                @can('settings.view')
                <a href="{{ route('settings') }}" class="{{ request()->routeIs('settings') ? 'active' : '' }}"><svg><use href="#icon-settings"></use></svg>הגדרות מערכת</a>
                @endcan
                @can('users.view')
                <a href="{{ route('users-roles') }}" class="{{ request()->routeIs('users-roles') ? 'active' : '' }}"><svg><use href="#icon-users"></use></svg>משתמשות והרשאות</a>
                @endcan
                @can('activity-log.view')
                <a href="{{ route('activity-log') }}" class="{{ request()->routeIs('activity-log') ? 'active' : '' }}"><svg><use href="#icon-activity"></use></svg>יומן פעילות</a>
                @endcan
                @can('search.view')
                <a href="{{ route('search') }}" class="{{ request()->routeIs('search') ? 'active' : '' }}"><svg><use href="#icon-search"></use></svg>חיפוש גלובלי</a>
                @endcan
            </nav>
        </div>
    </aside>

    <main style="display:flex; flex-direction:column; min-height:100vh;">
        <div style="flex:1; min-width:0;">
        {{-- A page whose own header carries the user and "יציאה" (the work screen) passes hideUserBar. --}}
        @if (auth()->check() && ! ($hideUserBar ?? false))
            @php($breadcrumbs = \App\Support\Breadcrumbs::for(request()))
            <div class="topbar-user" style="margin-bottom: var(--sp-md);">
                @if ($breadcrumbs)
                    <nav class="breadcrumbs" aria-label="ניווט">
                        <ol>
                            <li>
                                @can('dashboard.view')
                                    <a href="{{ url('/') }}" class="breadcrumbs-home" title="מסך עבודה" aria-label="מסך עבודה"><svg><use href="#icon-home"></use></svg></a>
                                @else
                                    <span class="breadcrumbs-home"><svg><use href="#icon-home"></use></svg></span>
                                @endcan
                            </li>
                            @foreach ($breadcrumbs as $step)
                                <li>
                                    <svg class="breadcrumbs-sep" aria-hidden="true"><use href="#icon-chevron"></use></svg>
                                    @if ($loop->last)
                                        <span aria-current="page" title="{{ $step['label'] }}">{{ $step['label'] }}</span>
                                    @elseif ($step['url'])
                                        <a href="{{ $step['url'] }}" title="{{ $step['label'] }}">{{ $step['label'] }}</a>
                                    @else
                                        <span title="{{ $step['label'] }}">{{ $step['label'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </nav>
                @endif
                <div class="topbar-user-account">
                    @include('partials.top-tools')
                    <span>{{ auth()->user()->name }} · {{ auth()->user()->role?->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost" style="padding:6px 12px;"><svg style="width:15px;height:15px;"><use href="#icon-logout"></use></svg>יציאה</button>
                    </form>
                </div>
            </div>
        @endif

        {{ $slot }}
        </div>

        @include('partials.site-credit')
    </main>
</div>

@auth
    <livewire:postpone-task />
@endauth

{{-- Back to top: appears once the page is scrolled down, on every screen using this layout. --}}
<button
    type="button"
    class="back-to-top"
    x-data="{ shown: false }"
    x-on:scroll.window.throttle.100ms="shown = window.scrollY > 400"
    x-show="shown"
    x-transition.opacity
    x-cloak
    @click="window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })"
    aria-label="חזרה לראש הדף"
    title="חזרה לראש הדף"
    style="display:none"
>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/></svg>
</button>

{{-- The weekly backup downloads by itself the first time its recipient opens the system after it was made (App\Services\WeeklyBackup). --}}
@auth
    @if (app(\App\Services\WeeklyBackup::class)->pendingFor(auth()->user()))
        <script>
            window.addEventListener('load', () => {
                const link = document.createElement('a');
                link.href = @js(route('backups.weekly.download'));
                link.download = '';
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'info', message: 'הגיבוי השבועי של המערכת יורד עכשיו לתיקיית ההורדות שלך.', sticky: true } }));
            });
        </script>
    @endif
@endauth
@livewireScripts
</body>
</html>
