<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Product;
use App\Models\User;
use App\Support\Access;
use Livewire\Livewire;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    public function test_staff_roles_can_reach_the_admin_panel(): void
    {
        foreach (Access::STAFF_PANEL_ROLES as $role) {
            $this->actingAs($this->userWithRole($role))->get('/admin')->assertOk();
        }
    }

    public function test_customers_and_inactive_staff_cannot_reach_the_admin_panel(): void
    {
        $this->actingAs($this->userWithRole(Access::CUSTOMER))->get('/admin')->assertForbidden();
        $this->actingAs($this->userWithRole(Access::SUPER_ADMIN, ['is_active' => false]))->get('/admin')->assertForbidden();
        auth()->logout();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_resource_access_follows_permissions(): void
    {
        $inventory = $this->userWithRole(Access::INVENTORY_MANAGER);
        $this->actingAs($inventory)->get('/admin/inventories')->assertOk();
        $this->actingAs($inventory)->get('/admin/products/create')->assertForbidden();
        $this->actingAs($inventory)->get('/admin/users')->assertForbidden();
        $this->actingAs($inventory)->get('/admin/product-imports')->assertForbidden();

        $products = $this->userWithRole(Access::PRODUCT_MANAGER);
        $this->actingAs($products)->get('/admin/products/create')->assertOk();
        $this->actingAs($products)->get('/admin/users')->assertForbidden();
        $this->actingAs($products)->get('/admin/audit-logs')->assertForbidden();

        $admin = $this->userWithRole(Access::SUPER_ADMIN);
        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/audit-logs')->assertOk();
    }

    public function test_inventory_manager_cannot_change_prices(): void
    {
        $inventory = $this->userWithRole(Access::INVENTORY_MANAGER);
        $product = Product::factory()->create(['price' => 1000]);

        $this->assertFalse($inventory->can('update', $product));
        $this->assertFalse($inventory->can('products.price'));
        $this->actingAs($inventory)->get("/admin/products/{$product->id}/edit")->assertForbidden();
    }

    public function test_non_super_admin_cannot_grant_super_admin(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole(Access::INVENTORY_MANAGER);
        \Spatie\Permission\Models\Role::findByName(Access::INVENTORY_MANAGER)->givePermissionTo('users.manage');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $target = $this->userWithRole(Access::CUSTOMER);

        $page = Livewire::actingAs($manager->fresh())->test(EditUser::class, ['record' => $target->getRouteKey()]);

        // Super-admin is not an offered option, so submitting it is rejected outright.
        $page->set('data.role_names', [Access::SUPER_ADMIN, Access::PRODUCT_MANAGER])
            ->call('save')
            ->assertHasFormErrors(['role_names.0']);
        $this->assertFalse($target->fresh()->hasRole(Access::SUPER_ADMIN));

        $page->set('data.role_names', [Access::PRODUCT_MANAGER])
            ->call('save')
            ->assertHasNoFormErrors();

        $target->refresh();
        $this->assertFalse($target->hasRole(Access::SUPER_ADMIN));
        $this->assertTrue($target->hasRole(Access::PRODUCT_MANAGER));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.roles_changed', 'auditable_id' => $target->id]);
    }
}
