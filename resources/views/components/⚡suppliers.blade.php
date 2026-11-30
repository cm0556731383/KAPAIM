<?php

use App\Concerns\CleansEmails;
use App\Concerns\Notifies;
use App\Models\Supplier;
use App\Services\ActivityLogger;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Build-plan 11 — מסך ספקים (US-017, FR-6.14/FR-6.15). Mirrors
 * ⚡programs-catalog.blade.php's list+form CRUD shape. "עריכה" loads a row
 * back into the same form for an in-place update; a supplier with no
 * expenses at all (deleted ones included — they still reference it) can be
 * deleted, one with expenses stays as their history.
 */
new
#[Layout('layouts.app', ['title' => 'ספקים — כפיים'])]
class extends Component
{
    use CleansEmails;
    use Notifies;

    /** Set while editing an existing supplier; null while creating a new one. */
    public ?int $editingSupplierId = null;

    public string $name = '';
    public string $companyNumber = '';
    public string $classification = 'עוסק פטור';
    public string $phone = '';
    public string $email = '';
    public string $notes = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('suppliers.view'), 403);
    }

    public function saveSupplier(ActivityLogger $activityLogger, bool $duplicateConfirmed = false): void
    {
        $this->cleanEmails('email');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'companyNumber' => ['nullable', 'string', 'max:255'],
            'classification' => ['required', 'in:'.implode(',', Supplier::CLASSIFICATIONS)],
            'phone' => ['nullable', 'string', 'max:255', new \App\Rules\Phone],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string'],
        ], [], ['name' => 'שם הספק', 'companyNumber' => 'מספר חברה']);

        // Two suppliers by the same name are allowed (it can really happen),
        // but usually it's the same one entered twice — ask first.
        $sameName = $duplicateConfirmed ? null : Supplier::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($data['name']))])
            ->when($this->editingSupplierId, fn ($q) => $q->whereKeyNot($this->editingSupplierId))
            ->first();

        if ($sameName) {
            $warning = "קיים כבר ספק בשם \"{$sameName->name}\"".($sameName->company_number ? " (מספר חברה {$sameName->company_number})" : '').'. לשמור בכל זאת ספק נוסף באותו שם?';
            $this->js('confirmDialog('.json_encode($warning, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).').then((ok) => ok && $wire.saveSupplier(true))');

            return;
        }

        $attributes = [
            'name' => $data['name'],
            'company_number' => $data['companyNumber'] ?: null,
            'classification' => $data['classification'],
            'phone' => $data['phone'] ?: null,
            'email' => $data['email'] ?: null,
            'notes' => $data['notes'] ?: null,
        ];

        if ($this->editingSupplierId) {
            $supplier = Supplier::findOrFail($this->editingSupplierId);
            $supplier->update($attributes);

            // Keeps the Smove contact's email/name current after an edit —
            // same idempotent re-push pattern as leads/customers.
            $supplier->joinSuppliersMailingList();

            $activityLogger->log('supplier.updated', "עודכן ספק: {$supplier->name}", ['metadata' => ['supplier_id' => $supplier->id]]);

            $this->notifySuccess("הספק \"{$supplier->name}\" עודכן בהצלחה.");
        } else {
            $supplier = Supplier::create($attributes);

            // FR-5.26/FR-6.14-15 — see Supplier::joinSuppliersMailingList().
            $supplier->joinSuppliersMailingList();

            $activityLogger->log('supplier.created', "נוצר ספק חדש: {$supplier->name}", ['metadata' => ['supplier_id' => $supplier->id]]);

            $this->notifySuccess("הספק \"{$supplier->name}\" נוצר בהצלחה.");
        }

        $this->cancelEdit();
        unset($this->suppliers);

        $this->dispatch('close-modals');
    }

    public function editSupplier(int $id): void
    {
        $supplier = Supplier::findOrFail($id);

        $this->editingSupplierId = $supplier->id;
        $this->name = $supplier->name;
        $this->companyNumber = (string) $supplier->company_number;
        $this->classification = $supplier->classification;
        $this->phone = (string) $supplier->phone;
        $this->email = (string) $supplier->email;
        $this->notes = (string) $supplier->notes;

        $this->dispatch('open-modal', name: 'supplier');
    }

    public function cancelEdit(): void
    {
        $this->reset(['editingSupplierId', 'name', 'companyNumber', 'phone', 'email', 'notes']);
        $this->classification = 'עוסק פטור';
        $this->resetErrorBag();
        $this->dispatch('close-modals');
    }

    public function deleteSupplier(int $id, ActivityLogger $activityLogger): void
    {
        $supplier = Supplier::findOrFail($id);

        if (\App\Models\Expense::withTrashed()->where('supplier_id', $supplier->id)->exists()) {
            $this->notifyWarning("לא ניתן למחוק את הספק \"{$supplier->name}\" — רשומות עבורו הוצאות.");

            return;
        }

        \App\Models\MailingMembership::removeSupplier(\App\Models\MailingList::suppliersList(), $supplier);
        $supplier->delete();

        $activityLogger->log('supplier.deleted', "נמחק ספק: {$supplier->name}", ['metadata' => ['supplier_id' => $supplier->id]]);

        unset($this->suppliers);
        $this->notifySuccess("הספק \"{$supplier->name}\" נמחק.");
    }

    #[Computed]
    public function suppliers()
    {
        return Supplier::withCount(['expenses' => fn ($q) => $q->withTrashed()])->orderBy('name')->get();
    }

    #[Computed]
    public function classifications(): array
    {
        return Supplier::CLASSIFICATIONS;
    }
};
?>

<div>
    <div class="topbar">
        <div>
            <h1 style="margin-bottom:2px">ספקים</h1>
        </div>
        <x-modal name="supplier" trigger-label="+ ספק חדש" :title="$editingSupplierId ? 'עריכת ספק' : 'ספק חדש'">
            <form wire:submit="saveSupplier" class="form-grid">
                <div class="full">
                    <label for="name">שם הספק</label>
                    <input type="text" id="name" wire:model="name" placeholder="למשל: דפוס הראל בע&quot;מ">
                    @error('name') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="companyNumber">מספר חברה</label>
                    <input type="text" id="companyNumber" wire:model="companyNumber" class="ltr-num" dir="ltr" placeholder="514392201">
                    @error('companyNumber') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="classification">סיווג עסקי</label>
                    <select id="classification" wire:model="classification">
                        @foreach ($this->classifications as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="phone">טלפון</label>
                    <input type="text" id="phone" wire:model="phone" class="ltr-num" dir="ltr" placeholder="03-1234567">
                    @error('phone') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div class="full">
                    <label for="email">דוא"ל</label>
                    <input type="email" id="email" wire:model="email" placeholder="supplier@example.com">
                    @error('email') <div style="color: var(--color-error); font-size: var(--fs-caption); margin-top: 4px;">{{ $message }}</div> @enderror
                </div>
                <div class="full">
                    <label for="notes">הערות</label>
                    <textarea id="notes" wire:model="notes" rows="3" placeholder="הערות חופשיות על הספק..."></textarea>
                </div>
                <div class="full" style="display:flex; gap:var(--sp-sm)">
                    <button type="submit" class="btn btn-primary">{{ $editingSupplierId ? 'עדכון ספק' : 'שמירת ספק' }}</button>
                    @if ($editingSupplierId)
                        <button type="button" wire:click="cancelEdit" class="btn btn-ghost">ביטול</button>
                    @endif
                </div>
            </form>
        </x-modal>
    </div>

    <div class="tabs">
        @can('suppliers.view')<a href="{{ route('suppliers') }}" class="active">ספקים</a>@endcan
        @can('expenses.view')<a href="{{ route('expenses') }}">הוצאות</a>@endcan
        @can('cashflow-report.view')<a href="{{ route('cashflow-report') }}">דוח הכנסות והוצאות</a>@endcan
    </div>

    <div class="card" style="padding:0; overflow:hidden; margin-bottom: var(--sp-xl)">
        <div class="table-scroll">
        <table>
            <thead>
                <tr>
                    <th>שם</th>
                    <th>מס' חברה</th>
                    <th>סיווג</th>
                    <th>טלפון</th>
                    <th>דוא"ל</th>
                    <th>הערות</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->suppliers as $supplier)
                    <tr>
                        <td>{{ $supplier->name }}</td>
                        <td class="ltr-num">{{ $supplier->company_number ?? '—' }}</td>
                        <td><span class="badge badge-info">{{ $supplier->classification }}</span></td>
                        <td class="ltr-num">{{ $supplier->phone ?? '—' }}</td>
                        <td>{{ $supplier->email ?? '—' }}</td>
                        <td style="color:var(--color-text-secondary)">{{ $supplier->notes ?: '—' }}</td>
                        <td>
                            <button type="button" wire:click="editSupplier({{ $supplier->id }})" class="btn btn-ghost">עריכה</button>
                            @if ($supplier->expenses_count === 0)
                                <button type="button" wire:click="deleteSupplier({{ $supplier->id }})" wire:confirm="למחוק את הספק?" class="btn btn-ghost" style="color:var(--color-error)">מחיקה</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty-state">עדיין לא נוספו ספקים.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

</div>
