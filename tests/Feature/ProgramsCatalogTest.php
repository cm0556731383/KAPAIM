<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Program;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProgramsCatalogTest extends TestCase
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

    public function test_a_program_and_a_bundle_can_be_edited(): void
    {
        $program = Program::create(['name' => 'ישן', 'price' => 100, 'is_premium' => false, 'is_active' => true]);
        $bundle = Bundle::create(['name' => 'מארז ישן', 'price' => 900, 'is_subscription_type' => false, 'is_active' => true]);

        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->call('editItem', 'program', $program->id)
            ->set('editName', 'חדש')->set('editPrice', '150')->set('editFlag', true)
            ->set('editProgramType', 'סדנה')->set('editDuration', ' 6 מפגשים ')->set('editHavara', 'אשכנזית')
            ->call('saveItem')->assertHasNoErrors()
            ->call('editItem', 'bundle', $bundle->id)
            ->set('editName', 'מארז חדש')->set('editDescription', 'תיאור')
            ->call('saveItem')->assertHasNoErrors();

        $this->assertSame('חדש', $program->fresh()->name);
        $this->assertEquals(150, (float) $program->fresh()->price);
        $this->assertTrue($program->fresh()->is_premium);
        $this->assertSame(['סדנה', '6 מפגשים', 'אשכנזית'], [$program->fresh()->program_type, $program->fresh()->duration, $program->fresh()->havara]);
        $this->assertSame('מארז חדש', $bundle->fresh()->name);
        $this->assertSame('תיאור', $bundle->fresh()->description);
    }

    /** 2026-11-24: one subscription bundle per school year — several may be active at once. */
    public function test_several_subscription_bundles_can_be_active_at_once(): void
    {
        Bundle::create(['name' => 'מנוי תשפ"ו', 'price' => 4000, 'is_subscription_type' => true, 'is_active' => true]);
        $other = Bundle::create(['name' => 'מארז', 'price' => 900, 'is_subscription_type' => false, 'is_active' => true]);
        $inactive = Bundle::create(['name' => 'מנוי ישן', 'price' => 3000, 'is_subscription_type' => true, 'is_active' => false]);

        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->call('editItem', 'bundle', $other->id)
            ->set('editFlag', true)
            ->set('editSchoolYear', '5788')
            ->call('saveItem')
            ->assertHasNoErrors()
            ->assertSet('catalogError', null)
            ->tap(fn () => $this->assertFalse($other->fresh()->is_subscription_type)) // a bundle can't become a subscription
            ->tap(fn () => $this->assertNull($other->fresh()->school_year))
            ->set('bundleName', 'מנוי תשפ"ז')
            ->set('bundlePrice', '4500')
            ->set('bundleIsSubscriptionType', true)
            ->set('bundleSchoolYear', '5787')
            ->call('addBundle')
            ->assertHasNoErrors()
            ->assertSet('catalogError', null)
            ->call('toggleBundle', $inactive->id)
            ->assertSet('catalogError', null);

        $this->assertTrue($inactive->fresh()->is_active);
        $this->assertSame(3, Bundle::where('is_subscription_type', true)->where('is_active', true)->count());
    }

    public function test_catalog_page_requires_auth(): void
    {
        $this->get('/programs-catalog')->assertRedirect('/login');
    }

    public function test_owner_can_create_a_program(): void
    {
        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->set('programName', 'תוכנית בדיקה')
            ->set('programPrice', '199')
            ->call('addProgram');

        $this->assertDatabaseHas('programs', [
            'name' => 'תוכנית בדיקה', 'is_active' => true,
        ]);
    }

    public function test_program_price_must_be_greater_than_zero(): void
    {
        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->set('programName', 'תוכנית מחיר שגוי')
            ->set('programPrice', '0')
            ->call('addProgram')
            ->assertHasErrors(['programPrice']);

        $this->assertDatabaseMissing('programs', ['name' => 'תוכנית מחיר שגוי']);
    }

    public function test_bundle_price_must_be_greater_than_zero(): void
    {
        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->set('bundleName', 'מארז מחיר שגוי')
            ->set('bundlePrice', '-10')
            ->call('addBundle')
            ->assertHasErrors(['bundlePrice']);

        $this->assertDatabaseMissing('bundles', ['name' => 'מארז מחיר שגוי']);
    }

    public function test_toggling_a_program_never_deletes_it(): void
    {
        $program = Program::create(['name' => 'תוכנית קבועה', 'price' => 100, 'is_active' => true]);
        $before = Program::count();

        Livewire::actingAs($this->owner)->test('programs-catalog')->call('toggleProgram', $program->id);

        $this->assertSame($before, Program::count());
        $this->assertFalse($program->fresh()->is_active);
    }

    public function test_bundle_program_membership_can_be_added_and_removed(): void
    {
        $bundle = Bundle::create(['name' => 'מארז בדיקה', 'price' => 300, 'is_active' => true]);
        $program = Program::create(['name' => 'תוכנית למארז', 'price' => 150, 'is_active' => true]);

        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->set('membershipBundleId', $bundle->id)
            ->set('membershipProgramId', $program->id)
            ->call('addBundleProgram');

        $this->assertTrue($bundle->fresh()->programs->contains($program->id));

        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->call('removeBundleProgram', $bundle->id, $program->id);

        $this->assertFalse($bundle->fresh()->programs->contains($program->id));
        $this->assertDatabaseHas('bundles', ['id' => $bundle->id]);
        $this->assertDatabaseHas('programs', ['id' => $program->id]);
    }

    /** 2026-11-29: סוג תכנית, אורך, הברה — optional free text, shown in the programs table. */
    public function test_a_new_program_has_optional_type_duration_and_havara(): void
    {
        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->set('programName', 'עם פרטים')->set('programPrice', '100')
            ->set('programType', 'הרצאה')->set('programDuration', 'שעה')->set('programHavara', 'ספרדית')
            ->call('addProgram')->assertHasNoErrors()
            ->set('programName', 'בלי פרטים')->set('programPrice', '100')
            ->call('addProgram')->assertHasNoErrors()
            ->assertSet('programType', '');

        $this->assertDatabaseHas('programs', ['name' => 'עם פרטים', 'program_type' => 'הרצאה', 'duration' => 'שעה', 'havara' => 'ספרדית']);
        $this->assertDatabaseHas('programs', ['name' => 'בלי פרטים', 'program_type' => null, 'duration' => null, 'havara' => null]);

        $this->actingAs($this->owner)->get('/programs-catalog')->assertOk()
            ->assertSeeInOrder(['<th>סוג תכנית</th>', '<th>אורך</th>', '<th>הברה</th>'], false)
            ->assertSeeInOrder(['עם פרטים', 'הרצאה', 'שעה', 'ספרדית']);
    }

    /** 2026-11-29: מתאים לכיתות (free text) and קבצים נלווים (uploaded per program). */
    public function test_a_program_has_suitable_grades_and_accompanying_files(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $program = Program::create(['name' => 'עם קבצים', 'price' => 100, 'is_active' => true]);

        $component = Livewire::actingAs($this->owner)->test('programs-catalog')
            ->call('editItem', 'program', $program->id)
            ->set('editGrades', 'א׳–ג׳')
            ->call('saveItem')->assertHasNoErrors()
            ->call('openProgramFiles', $program->id)
            ->set('programUploads', [
                \Illuminate\Http\UploadedFile::fake()->create('מערך שיעור.pdf', 200, 'application/pdf'),
                \Illuminate\Http\UploadedFile::fake()->create('מצגת.pptx', 300, 'application/vnd.openxmlformats-officedocument.presentationml.presentation'),
            ])
            ->assertHasNoErrors()
            ->assertSee('מערך שיעור.pdf')
            ->assertSee('מצגת.pptx');

        $this->assertSame('א׳–ג׳', $program->fresh()->suitable_grades);
        $files = $program->files()->get();
        $this->assertCount(2, $files);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($files[0]->path);

        $this->actingAs($this->owner)->get(route('programs.files.show', [$program, $files[0]]))
            ->assertOk();
        $this->assertStringStartsWith('inline', $this->get(route('programs.files.show', [$program, $files[0]]))->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get(route('programs.files.show', [$program, $files[1]]))->headers->get('Content-Disposition'));
        $other = Program::create(['name' => 'אחרת', 'price' => 1, 'is_active' => true]);
        $this->get(route('programs.files.show', [$other, $files[0]]))->assertNotFound();

        $component->set('programUploads', [\Illuminate\Http\UploadedFile::fake()->create('script.exe', 10)])
            ->assertHasErrors('programUploads.0');

        $component->call('deleteProgramFile', $files[0]->id);
        $this->assertCount(1, $program->files()->get());
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($files[0]->path);

        $this->get('/programs-catalog')->assertSee('א׳–ג׳')->assertSee('📎 1');
    }

    public function test_a_view_only_user_cannot_upload_or_delete_program_files(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $program = Program::create(['name' => 'ת', 'price' => 100, 'is_active' => true]);
        $file = \App\Models\ProgramFile::attachTo($program, \Illuminate\Http\UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'));
        $role = Role::create(['name' => 'צפייה', 'is_active' => true]);
        $role->permissions()->create(['resource' => 'catalog', 'action' => 'view', 'is_allowed' => true]);
        $viewer = User::create(['name' => 'צופה', 'email' => 'v@kapaim.test', 'password' => 'password', 'role_id' => $role->id, 'is_active' => true]);

        Livewire::actingAs($viewer)->test('programs-catalog')
            ->call('openProgramFiles', $program->id)
            ->set('programUploads', [\Illuminate\Http\UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')])
            ->call('deleteProgramFile', $file->id);

        $this->assertSame(['a.pdf'], $program->files()->pluck('original_name')->all());
        $this->actingAs($viewer)->get(route('programs.files.show', [$program, $file]))->assertOk();
    }

    public function test_catalog_actions_are_written_to_the_activity_log(): void
    {
        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->set('programName', 'תוכנית ליומן')
            ->set('programPrice', '250')
            ->call('addProgram');

        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'program.created', 'user_id' => $this->owner->id,
        ]);
    }

    public function test_catalog_page_renders_real_seeded_data(): void
    {
        Program::create(['name' => 'תוכנית מוצגת', 'price' => 100, 'is_active' => true]);
        Bundle::create(['name' => 'מארז מוצג', 'price' => 200, 'is_active' => true]);

        $response = $this->actingAs($this->owner)->get('/programs-catalog');

        $response->assertOk();
        $response->assertSee('תוכנית מוצגת');
        $response->assertSee('מארז מוצג');
    }

    /** 2026-11-29: the page has three sections — תוכניות, מארזים, מנויים — each with its own "new" window. */
    public function test_bundles_and_subscriptions_are_listed_and_created_in_separate_sections(): void
    {
        Bundle::create(['name' => 'מארז רגיל', 'price' => 200, 'is_active' => true]);
        Bundle::create(['name' => 'מנוי תשפ"ז', 'price' => 4000, 'is_subscription_type' => true, 'school_year' => 5787, 'is_active' => true]);

        $html = $this->actingAs($this->owner)->get('/programs-catalog')->assertOk()
            ->assertSee('+ מארז חדש')->assertSee('+ מנוי חדש')->getContent();
        $bundles = mb_strpos($html, '<h2>מארזים</h2>');
        $subscriptions = mb_strpos($html, '<h2>מנויים</h2>');
        $this->assertNotFalse($bundles);
        $this->assertNotFalse($subscriptions);
        $this->assertTrue($bundles < mb_strpos($html, 'מארז רגיל') && mb_strpos($html, 'מארז רגיל') < $subscriptions);
        $this->assertGreaterThan($subscriptions, mb_strpos($html, 'מנוי תשפ&quot;ז') ?: mb_strpos($html, 'מנוי תשפ"ז'));

        Livewire::actingAs($this->owner)->test('programs-catalog')
            ->set('bundleName', 'מנוי חדש')->set('bundlePrice', '4500')
            ->call('addBundle', true)
            ->assertHasErrors('bundleSchoolYear')
            ->set('bundleSchoolYear', '5788')
            ->call('addBundle', true)
            ->assertHasNoErrors()
            ->set('bundleName', 'מארז חדש')->set('bundlePrice', '500')
            ->call('addBundle', false)
            ->assertHasNoErrors();

        $this->assertSame(5788, Bundle::where('name', 'מנוי חדש')->where('is_subscription_type', true)->value('school_year'));
        $this->assertDatabaseHas('bundles', ['name' => 'מארז חדש', 'is_subscription_type' => false, 'school_year' => null]);
    }

    public function test_no_delete_route_exists_for_programs_or_bundles(): void
    {
        $routeUris = collect(app('router')->getRoutes())->map(fn ($route) => strtolower($route->uri()))->values();

        foreach (['programs', 'bundles'] as $fragment) {
            $this->assertFalse(
                $routeUris->contains(fn ($uri) => str_contains($uri, $fragment) && str_contains($uri, 'delete')),
                "Unexpected delete route matching '{$fragment}'."
            );
        }
    }
}
