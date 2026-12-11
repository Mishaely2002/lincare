<?php

namespace Tests\Feature;

use Tests\TestCase;

class ComingSoonTest extends TestCase
{
    public function test_each_unavailable_service_has_its_own_under_development_page(): void
    {
        foreach (['car-wash' => 'Car Wash Booking', 'barber' => 'Barber Shop Booking', 'real-estate' => 'LinCare Real Estate'] as $key => $title) {
            $this->get(route('services.coming-soon', $key))
                ->assertOk()
                ->assertSee("<title>{$title} — Coming Soon", false)
                ->assertSee('Under')->assertSee('Development')
                ->assertSee('Something Great Is')
                ->assertSee('Stay Tuned!')
                ->assertSee('Back to Homepage')
                ->assertSee('href="'.route('home').'"', false);
        }
    }

    public function test_unknown_service_and_the_supermarket_are_not_coming_soon_pages(): void
    {
        $this->get('/services/supermarket')->assertNotFound();
        $this->get('/services/nope')->assertNotFound();
    }

    public function test_home_page_and_menu_link_unavailable_services_to_their_pages(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('services.coming-soon', 'car-wash'), false)
            ->assertSee(route('services.coming-soon', 'barber'), false)
            ->assertSee(route('services.coming-soon', 'real-estate'), false)
            ->assertSee(route('shop.home'), false);
    }
}
