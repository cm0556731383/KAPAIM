<?php

namespace App\Concerns;

use App\Services\CustomerImport;

/**
 * For Livewire forms: an email pasted from Hebrew text (WhatsApp, Gmail, Word)
 * can carry invisible direction marks or stray spaces that look fine on screen
 * but fail the email check. Call before validate() — the cleaned value is also
 * what the field then shows and what gets saved. Same cleanup as the import
 * (CustomerImport::clean()).
 */
trait CleansEmails
{
    /** Property names, dot paths allowed (e.g. 'editForm.email', 'newContacts.0.email'). */
    protected function cleanEmails(string ...$properties): void
    {
        foreach ($properties as $property) {
            $value = data_get($this, $property);

            if (is_string($value)) {
                data_set($this, $property, CustomerImport::clean($value, 'email'));
            }
        }
    }
}
