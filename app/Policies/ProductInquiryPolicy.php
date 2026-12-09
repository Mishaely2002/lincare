<?php

namespace App\Policies;

class ProductInquiryPolicy extends PermissionPolicy
{
    protected ?string $view = 'inquiries.manage';
    protected ?string $manage = 'inquiries.manage';
    protected ?string $delete = 'inquiries.manage';
}
