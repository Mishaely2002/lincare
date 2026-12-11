<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** Customer Care has confirmed the delivery location by phone (required before dispatch). */
    protected function confirmLocation(\App\Models\Order $order): void
    {
        \App\Models\DeliveryLocationConfirmation::updateOrCreate(['order_id' => $order->id], [
            'location_confirmation_status' => 'location_confirmed',
            'confirmed_address' => 'Plot 12, Mwai Kibaki Road',
            'landmark' => 'Opposite the blue mosque',
            'additional_directions' => 'Second gate on the left',
            'confirmed_at' => now(),
        ]);
        $order->unsetRelation('locationConfirmation');
    }

    /**
     * A new customer registers, opens the activation link from the email, then signs in.
     * Returns the sign-in response (it redirects to where they were going).
     */
    protected function registerActivateAndSignIn(array $data): \Illuminate\Testing\TestResponse
    {
        $this->post(route('register'), $data + ['password_confirmation' => $data['password']])
            ->assertRedirect(route('verification.notice'));
        $this->assertGuest();

        $user = User::where('email', $data['email'])->firstOrFail();
        $this->get($user->activationUrl())->assertRedirect(route('login'));

        return $this->post(route('login'), ['email' => $data['email'], 'password' => $data['password']]);
    }

    protected function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}
