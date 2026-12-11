<?php

namespace App\Support;

/**
 * Single source of truth for roles and permissions.
 * Seeded by Database\Seeders\RolesAndPermissionsSeeder (idempotent).
 * Every check is enforced on the server (policies, middleware, action guards).
 */
final class Access
{
    public const SUPER_ADMIN = 'super_admin';
    public const PRODUCT_MANAGER = 'product_manager';
    public const INVENTORY_MANAGER = 'inventory_manager';
    public const CUSTOMER_CARE = 'customer_care';
    public const MARKET_BOSS = 'market_boss';
    public const RIDER = 'rider';
    public const CUSTOMER = 'customer';

    /** Roles allowed into the /admin panel. Riders use /rider instead. */
    public const STAFF_PANEL_ROLES = [
        self::SUPER_ADMIN,
        self::PRODUCT_MANAGER,
        self::INVENTORY_MANAGER,
        self::CUSTOMER_CARE,
        self::MARKET_BOSS,
    ];

    public const PERMISSIONS = [
        'products.view' => 'View products',
        'products.manage' => 'Create and edit products',
        'products.publish' => 'Publish, unpublish and archive products',
        'products.price' => 'Set and change product prices',
        'categories.manage' => 'Manage categories and units',
        'inventory.view' => 'View stock levels and movements',
        'inventory.adjust' => 'Record stock receipts and adjustments',
        'imports.manage' => 'Import and export product catalogues',
        'synonyms.manage' => 'Manage search synonyms',
        'search.manage' => 'Manage the search engine (index, relevance settings, search analytics)',
        'promotions.manage' => 'Manage homepage promotions',
        'service_requests.manage' => 'Handle service requests',
        'orders.view' => 'View orders and customer delivery details',
        'orders.care' => 'Customer Care: confirm paid orders, add notes, flag and escalate',
        'orders.fulfil' => 'Prepare orders and mark them ready for dispatch',
        'orders.manage' => 'Manage orders: assign riders, cancel, complete',
        'payments.view' => 'View payment attempts and webhooks',
        'refunds.manage' => 'Record and complete refunds',
        'riders.manage' => 'Register and manage riders',
        'delivery.manage' => 'Manage delivery areas and charges',
        'inquiries.manage' => 'Manage product inquiries',
        'users.manage' => 'Manage staff, roles and permissions',
        'audit.view' => 'View audit logs',
        'settings.manage' => 'Manage store settings (delivery fees, support contacts)',
        'customers.view' => 'View customers and their saved addresses',
        'reports.view' => 'Market Boss: completed sales, revenue, payment and delivery reports',
    ];

    /** @return array<string, list<string>> */
    public static function rolePermissions(): array
    {
        return [
            self::SUPER_ADMIN => array_keys(self::PERMISSIONS),
            self::PRODUCT_MANAGER => [
                'products.view', 'products.manage', 'products.publish', 'products.price',
                'categories.manage', 'imports.manage', 'synonyms.manage', 'search.manage', 'promotions.manage',
                'inventory.view',
            ],
            self::INVENTORY_MANAGER => [
                'products.view', 'inventory.view', 'inventory.adjust',
                'orders.view', 'orders.fulfil',
            ],
            self::CUSTOMER_CARE => [
                'orders.view', 'orders.care', 'payments.view', 'inquiries.manage', 'customers.view', 'products.view',
            ],
            // Market Boss: business results — sales, payments, deliveries, daily reports.
            self::MARKET_BOSS => [
                'reports.view', 'orders.view', 'payments.view',
            ],
            self::RIDER => [],      // rider rights are "own assigned orders only", enforced in RiderController
            self::CUSTOMER => [],
        ];
    }

    public static function roleLabels(): array
    {
        return [
            self::SUPER_ADMIN => 'Super Administrator',
            self::PRODUCT_MANAGER => 'Product Manager',
            self::INVENTORY_MANAGER => 'Inventory Manager',
            self::CUSTOMER_CARE => 'Customer Care',
            self::MARKET_BOSS => 'Market Boss',
            self::RIDER => 'Rider',
            self::CUSTOMER => 'Customer',
        ];
    }
}
