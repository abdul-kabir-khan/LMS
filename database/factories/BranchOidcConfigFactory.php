<?php

declare(strict_types=1);

use App\Modules\Platform\Models\BranchOidcConfig;
use App\Modules\Platform\Models\Branch;
use Illuminate\Database\Eloquent\Factory;

/**
 * Factory for BranchOidcConfig model.
 */
class BranchOidcConfigFactory extends Factory
{
    protected $model = BranchOidcConfig::class;

    /** Define the model's default state. */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'issuer' => null,
            'client_id' => null,
            'client_secret' => null,
            'redirect_uri' => null,
            'scope' => null,
            'token_expiry' => null,
        ];
    }
}
