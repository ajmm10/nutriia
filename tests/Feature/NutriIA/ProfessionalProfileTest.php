<?php

namespace Tests\Feature\NutriIA;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfessionalProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_nutritionist_can_save_professional_license(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('professional.edit'))->assertOk()->assertSee('Cédula profesional');

        Livewire::test('pages::profile.professional')
            ->set('professional_license', '87654321')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('87654321', $user->fresh()->professional_license);
    }

    public function test_license_rejects_invalid_characters(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::profile.professional')
            ->set('professional_license', '123 <b>')
            ->call('save')
            ->assertHasErrors(['professional_license']);
    }
}
