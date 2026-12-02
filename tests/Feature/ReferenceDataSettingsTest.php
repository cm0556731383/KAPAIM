<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\StatusDefinition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReferenceDataSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $fullAccess = Role::create(['name' => 'גישה מלאה', 'is_active' => true]);
        $fullAccess->permissions()->create(['resource' => '*', 'action' => '*', 'is_allowed' => true]);

        $this->owner = User::create([
            'name' => 'בעלת העסק', 'email' => 'owner@kapaim.test', 'password' => 'password',
            'role_id' => $fullAccess->id, 'is_active' => true,
        ]);
    }

    public function test_lead_source_payment_method_and_email_template_can_be_edited(): void
    {
        $source = \App\Models\LeadSource::create(['name' => 'פייסבוק', 'is_active' => true]);
        $method = PaymentMethod::create(['name' => 'העברה', 'type' => 'bank_transfer', 'is_active' => true]);
        $template = EmailTemplate::create(['name' => 'אישור', 'template_type' => 'lead_confirmation', 'subject' => 'ישן', 'content' => 'תוכן ישן', 'is_active' => true]);

        Livewire::actingAs($this->owner)->test('settings')
            ->call('editRecord', 'lead_source', $source->id)->set('editForm.name', 'אינסטגרם')->call('saveRecord')->assertHasNoErrors()
            ->call('editRecord', 'payment_method', $method->id)->set('editForm.name', 'העברה בנקאית')->call('saveRecord')->assertHasNoErrors()
            ->call('selectEmailTemplate', $template->id)->set('emailTemplateSubject', 'תודה על פנייתך')->set('emailTemplateContent', 'שלום {{name}}')->call('saveEmailTemplate')->assertHasNoErrors();

        $this->assertSame('אינסטגרם', $source->fresh()->name);
        $this->assertSame('העברה בנקאית', $method->fresh()->name);
        $this->assertSame('תודה על פנייתך', $template->fresh()->subject);
        $this->assertSame('שלום {{name}}', $template->fresh()->content);
    }

    public function test_a_lead_source_can_be_deactivated(): void
    {
        $source = \App\Models\LeadSource::create(['name' => 'פייסבוק', 'is_active' => true]);

        Livewire::actingAs($this->owner)->test('settings')->call('toggleLeadSource', $source->id);

        $this->assertFalse($source->fresh()->is_active);
    }

    public function test_the_settings_page_no_longer_manages_statuses(): void
    {
        $this->actingAs($this->owner)->get('/settings')->assertOk()->assertDontSee('סטטוס חדש');

        Livewire::actingAs($this->owner)->test('settings')
            ->call('editRecord', 'status', StatusDefinition::create(['scope' => 'lead', 'name' => 'חדש', 'is_active' => true, 'sort_order' => 1])->id)
            ->assertNotFound();
    }

    public function test_the_materials_reminder_template_is_edited_with_its_button_and_keeps_its_type(): void
    {
        $reminder = EmailTemplate::materialReminder();

        Livewire::actingAs($this->owner)->test('settings')
            ->set('activeTab', 'email-templates')
            ->assertSee('תזכורת חומרי לימוד')
            ->call('selectEmailTemplate', $reminder->id)
            ->assertSee('כפתור "קיבלתי את החומרים"')
            ->set('emailTemplateSubject', 'תזכורת {{תוכנית}}')
            ->assertSee('תזכורת אלול')
            ->call('saveEmailTemplate')
            ->assertHasNoErrors();

        $this->assertSame('תזכורת {{תוכנית}}', $reminder->fresh()->subject);
        $this->assertSame(EmailTemplate::MATERIAL_REMINDER, $reminder->fresh()->template_type);
    }

    public function test_the_materials_email_template_previews_with_its_two_buttons_and_cannot_be_disabled(): void
    {
        $materials = EmailTemplate::materialDelivery();

        $component = Livewire::actingAs($this->owner)->test('settings')
            ->set('activeTab', 'email-templates')
            ->call('selectEmailTemplate', $materials->id)
            ->assertDontSee('+ רשימת החומרים')
            ->assertDontSee('השבתה')
            ->set('emailTemplateSubject', 'החומרים של {{שם_בית_הספר}}')
            ->assertSee('החומרים של בית ספר אורות');
        $this->assertStringContainsString('להורדת החומרים', $component->instance()->emailTemplateMessage()->html);
        $this->assertStringContainsString('קיבלתי, תודה', $component->instance()->emailTemplateMessage()->html);

        $component
            ->call('saveEmailTemplate')
            ->assertHasNoErrors()
            ->call('toggleEmailTemplate', $materials->id)
            ->assertForbidden();

        $this->assertSame('החומרים של {{שם_בית_הספר}}', $materials->fresh()->subject);
        $this->assertTrue($materials->fresh()->is_active);
    }

    /** 2026-10-27: every email the system sends has its template in settings — the documents, payment links and morning reminders too. */
    public function test_the_system_emails_are_templates_in_settings_with_their_buttons(): void
    {
        $expected = [
            EmailTemplate::DOCUMENT_SEND => 'לצפייה במסמך, מילוי פרטים ואישור מקוון',
            EmailTemplate::DOCUMENTS_SEND => 'חוזה — לצפייה, מילוי פרטים ואישור מקוון',
            EmailTemplate::PAYMENT_LINK => 'לתשלום מאובטח בכרטיס אשראי',
            EmailTemplate::STANDING_ORDER_LINK => '12 חודשים',
            EmailTemplate::TASK_REMINDERS => 'להתקשר למנהלת',
        ];

        foreach ($expected as $type => $text) {
            $template = EmailTemplate::where('template_type', $type)->firstOrFail();
            $component = Livewire::actingAs($this->owner)->test('settings')
                ->set('activeTab', 'email-templates')
                ->assertSee($template->name)
                ->call('selectEmailTemplate', $template->id)
                ->assertDontSee('מחיקה');

            $this->assertStringContainsString($text, $component->instance()->emailTemplateMessage()->html, $type);
            $component->set('emailTemplateType', 'general')->call('saveEmailTemplate')->assertHasNoErrors();
            $this->assertSame($type, $template->fresh()->template_type);
        }

        $documents = EmailTemplate::where('template_type', EmailTemplate::DOCUMENT_SEND)->first();
        Livewire::actingAs($this->owner)->test('settings')->call('toggleEmailTemplate', $documents->id)->assertForbidden();
    }

    public function test_adding_a_lead_source_payment_method_or_business_entity_closes_its_window_only_on_success(): void
    {
        Livewire::actingAs($this->owner)->test('settings')
            ->set('activeTab', 'leads')
            ->assertSee('+ הוספת מקור ליד')
            ->call('addLeadSource')
            ->assertHasErrors('leadSourceName')
            ->assertNotDispatched('close-modals')
            ->set('leadSourceName', 'פייסבוק')
            ->call('addLeadSource')
            ->assertDispatched('close-modals')
            ->set('paymentMethodName', 'ביט')->set('paymentMethodType', 'other')
            ->call('addPaymentMethod')
            ->assertDispatched('close-modals');

        $this->assertDatabaseHas('lead_sources', ['name' => 'פייסבוק']);
        $this->assertDatabaseHas('payment_methods', ['name' => 'ביט']);
    }

    public function test_settings_page_requires_auth(): void
    {
        $this->get('/settings')->assertRedirect('/login');
    }

    public function test_owner_can_create_a_payment_method(): void
    {
        Livewire::actingAs($this->owner)->test('settings')
            ->set('paymentMethodName', 'ביט')
            ->set('paymentMethodType', 'other')
            ->call('addPaymentMethod');

        $this->assertDatabaseHas('payment_methods', ['name' => 'ביט', 'type' => 'other', 'is_active' => true]);
    }

    public function test_toggling_a_payment_method_never_deletes_it(): void
    {
        $method = PaymentMethod::create(['name' => 'אשראי', 'type' => 'card', 'is_active' => true]);
        $before = PaymentMethod::count();

        Livewire::actingAs($this->owner)->test('settings')->call('togglePaymentMethod', $method->id);

        $this->assertSame($before, PaymentMethod::count());
        $this->assertFalse($method->fresh()->is_active);
    }

    public function test_reference_data_actions_are_written_to_the_activity_log(): void
    {
        Livewire::actingAs($this->owner)->test('settings')
            ->set('leadSourceName', 'טלמיטינג')
            ->call('addLeadSource');

        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'lead_source.created',
            'user_id' => $this->owner->id,
        ]);
    }

    public function test_an_email_template_previews_as_the_real_email_from_the_editor(): void
    {
        $template = \App\Models\EmailTemplate::materialReminder();

        $preview = Livewire::actingAs($this->owner)->test('settings')
            ->set('activeTab', 'email-templates')
            ->call('selectEmailTemplate', $template->id)
            ->set('emailTemplateContent', "תזכורת ל{{שם_בית_הספר}}")
            ->call('previewEmailTemplateEmail')
            ->assertDispatched('open-modal', name: 'email-preview')
            ->get('emailPreview');

        $this->assertSame(\App\Support\EmailMessage::materialReminder($preview['subject'], 'תזכורת לבית ספר אורות', '#')->html, $preview['html']);
    }

    public function test_document_templates_cannot_be_created_from_the_screen(): void
    {
        $this->actingAs($this->owner)->get('/settings?tab=document-templates')->assertOk()->assertDontSee('+ תבנית חדשה');

        // Saving with no template open finds nothing to update — and creates nothing.
        try {
            Livewire::actingAs($this->owner)->test('document-templates')
                ->set('templateName', 'חדשה')->set('templateContent', 'תוכן')
                ->call('saveTemplate');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        }

        $this->assertDatabaseMissing('document_templates', ['name' => 'חדשה']);
    }

    public function test_the_email_templates_tab_lists_every_template_and_opens_the_chosen_one_with_a_preview(): void
    {
        $lead = EmailTemplate::create(['name' => 'אישור קליטת ליד', 'template_type' => 'lead_confirmation', 'subject' => 'שלום {{שם_איש_הקשר}}', 'content' => 'תודה, {{שם_בית_הספר}}', 'is_active' => true]);

        Livewire::actingAs($this->owner)->test('settings')
            ->set('activeTab', 'email-templates')
            ->assertSee('אישור קליטת ליד')
            ->assertDontSee('תצוגה מקדימה')
            ->assertDontSee('שדה מיזוג')
            ->call('selectEmailTemplate', $lead->id)
            ->assertSee('תצוגה מקדימה')
            ->assertSee('שלום רחל כהן')
            ->assertSee('+ שם בית הספר');
    }

    public function test_settings_page_renders_real_seeded_reference_data(): void
    {
        StatusDefinition::create(['scope' => 'lead', 'name' => 'חדש', 'is_active' => true, 'sort_order' => 1]);
        PaymentMethod::create(['name' => 'אשראי', 'type' => 'card', 'is_active' => true]);

        $response = $this->actingAs($this->owner)->get('/settings');

        $response->assertOk();
        $response->assertSee('חדש');

        $this->actingAs($this->owner)->get('/settings?tab=payment-methods')->assertSee('אשראי');
    }

    public function test_no_delete_route_exists_for_the_six_primary_reference_resources(): void
    {
        $routeUris = collect(app('router')->getRoutes())->map(fn ($route) => strtolower($route->uri()))->values();

        foreach (['statuses', 'status', 'lead-sources', 'payment-methods', 'business-entities', 'email-templates', 'integrations'] as $fragment) {
            $this->assertFalse(
                $routeUris->contains(fn ($uri) => str_contains($uri, $fragment) && str_contains($uri, 'delete')),
                "Unexpected delete route matching '{$fragment}'."
            );
        }
    }

    public function test_a_named_general_email_template_is_created_edited_as_html_and_deleted(): void
    {
        $this->actingAs($this->owner)->get('/settings?tab=email-templates')->assertOk()->assertSee('+ תבנית חדשה');

        $component = Livewire::actingAs($this->owner)->test('settings')
            ->set('activeTab', 'email-templates')
            ->call('newEmailTemplate')
            ->assertSet('selectedEmailTemplateId', 0)
            ->assertSee('יצירת התבנית')
            ->set('emailTemplateName', 'ניוזלטר חודשי')
            ->set('emailTemplateSubject', 'חדשות כפיים')
            ->set('emailTemplateContent', "שלום לכולן\n{{רשימת_החומרים}}")
            ->call('saveEmailTemplate')
            ->assertHasNoErrors();

        $template = EmailTemplate::where('name', 'ניוזלטר חודשי')->firstOrFail();
        $this->assertSame(EmailTemplate::GENERAL, $template->template_type);
        $this->assertFalse($template->isHtml());
        $component->assertSet('selectedEmailTemplateId', $template->id);

        // An uploaded HTML file becomes the content; the preview shows it as is.
        $html = '<html><body><h1>ניוזלטר</h1>{{רשימת_החומרים}}</body></html>';
        $component->set('emailTemplateFormat', 'html')
            ->set('emailTemplateHtmlFile', \Illuminate\Http\UploadedFile::fake()->createWithContent('news.html', $html))
            ->assertSet('emailTemplateContent', $html)
            ->assertSee('קוד ה-HTML');
        // Nothing is attached to a template on its own: no materials, and the token itself is dropped.
        $this->assertSame('<html><body><h1>ניוזלטר</h1></body></html>', $component->instance()->emailTemplateMessage()->html);
        $component->call('saveEmailTemplate')->assertHasNoErrors();
        $this->assertTrue($template->fresh()->isHtml());
        $this->assertSame($html, $template->fresh()->content);

        // Deleting asks first.
        $component->call('deleteEmailTemplate', $template->id);
        $this->assertNotNull($template->fresh());
        $component->call('deleteEmailTemplate', $template->id, true)->assertSet('selectedEmailTemplateId', null);
        $this->assertNull($template->fresh());
    }

    public function test_only_general_templates_can_be_deleted_and_only_general_or_materials_ones_can_be_html(): void
    {
        $lead = EmailTemplate::create(['name' => 'אישור', 'template_type' => 'lead_confirmation', 'subject' => 'ש', 'content' => 'ת', 'is_active' => true]);

        Livewire::actingAs($this->owner)->test('settings')
            ->call('deleteEmailTemplate', $lead->id, true)
            ->assertForbidden();
        $this->assertNotNull($lead->fresh());

        Livewire::actingAs($this->owner)->test('settings')
            ->call('selectEmailTemplate', $lead->id)
            ->set('emailTemplateFormat', 'html')
            ->set('emailTemplateContent', '<p>שלום</p>')
            ->call('saveEmailTemplate')
            ->assertHasErrors(['emailTemplateFormat']);
        $this->assertFalse($lead->fresh()->isHtml());
    }
}
