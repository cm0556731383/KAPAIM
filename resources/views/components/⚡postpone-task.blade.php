<?php

use App\Concerns\Notifies;
use App\Services\TaskPostponer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

/**
 * The small window that puts a task off or marks it handled, once per page (layouts/app). Opened by
 * any <x-postpone-button>; when saved, pages listening to "task-postponed"
 * refresh their lists.
 */
new class extends Component
{
    use Notifies;

    /** @return bool whether it was saved (the window closes) */
    public function postpone(string $item, string $date): bool
    {
        if ($date === 'tomorrow') {
            $date = Carbon::tomorrow()->toDateString();
        }

        if (Validator::make(['date' => $date], ['date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']])->fails()) {
            $this->notifyWarning('יש לבחור תאריך מהיום והלאה.');

            return false;
        }

        return $this->run(
            fn (TaskPostponer $tasks) => $tasks->postpone(auth()->user(), $item, Carbon::parse($date)),
            'המשימה נדחתה ל-'.Carbon::parse($date)->format('d/m/Y').'.',
        );
    }

    /** "טופל": the task never shows again. */
    public function handle(string $item): bool
    {
        return $this->run(fn (TaskPostponer $tasks) => $tasks->handle(auth()->user(), $item), 'המשימה סומנה כטופלה.');
    }

    private function run(\Closure $action, string $success): bool
    {
        try {
            $action(app(TaskPostponer::class));
        } catch (AuthorizationException $e) {
            $this->notifyWarning($e->getMessage());

            return false;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->notifyInfo('המשימה כבר טופלה.');
            $this->dispatch('task-postponed');

            return true;
        }

        $this->dispatch('task-postponed');
        $this->notifySuccess($success);

        return true;
    }
};
?>

<div
    x-data="{
        open: false, item: '', title: '', date: '', busy: false,
        show(detail) {
            this.item = detail.item; this.title = detail.title; this.date = detail.date; this.open = true;
            this.$nextTick(() => this.$refs.tomorrow.focus());
        },
        async send(action) {
            if (this.busy) return;
            this.busy = true;
            try { if (await action()) this.open = false; } finally { this.busy = false; }
        },
    }"
    @postpone-task.window="show($event.detail)"
    @keydown.escape.window="open = false"
>
    <div class="modal-overlay postpone-overlay" x-show="open" x-cloak @click.self="open = false" style="display:none">
        <div class="modal-panel postpone-panel" role="dialog" aria-modal="true" aria-label="עדכון משימה">
            <div class="modal-header">
                <h2>עדכון משימה</h2>
                <button type="button" class="modal-close" @click="open = false" aria-label="סגירה">&times;</button>
            </div>
            <p class="postpone-title" x-text="title"></p>
            <button type="button" class="btn btn-primary postpone-tomorrow" x-ref="tomorrow" @click="send(() => $wire.postpone(item, 'tomorrow'))" :disabled="busy">דחייה למחר</button>
            <form class="postpone-date" @submit.prevent="send(() => $wire.postpone(item, date))">
                <label for="postponeDate">תאריך יעד אחר</label>
                <div>
                    <input type="date" id="postponeDate" x-model="date" min="{{ now()->toDateString() }}" required>
                    <button type="submit" class="btn btn-secondary" :disabled="busy">שמירה</button>
                </div>
            </form>
            <button type="button" class="btn btn-secondary postpone-handled" @click="send(() => $wire.handle(item))" :disabled="busy">✓ טופל</button>
        </div>
    </div>
</div>
