<?php

namespace Tests\Fixtures\Policies;

use App\Enums\Module;
use App\Policies\CompanyScopedPolicy;

class ProbePolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Tenders;
    }
}
