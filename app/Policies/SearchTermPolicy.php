<?php

namespace App\Policies;

class SearchTermPolicy extends PermissionPolicy
{
    protected ?string $view = 'synonyms.manage';
    protected ?string $manage = null;
    protected ?string $delete = 'synonyms.manage';
}
