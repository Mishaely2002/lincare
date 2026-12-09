<?php

namespace App\Policies;

class SearchSynonymPolicy extends PermissionPolicy
{
    protected ?string $view = 'synonyms.manage';
    protected ?string $manage = 'synonyms.manage';
    protected ?string $delete = 'synonyms.manage';
}
