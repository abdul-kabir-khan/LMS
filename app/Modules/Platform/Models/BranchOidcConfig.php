<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch OIDC Configuration (ROADMAP Phase 5, ADR-007 §3.5)
 *
 * Each branch can have its own OIDC client credentials for single sign-on.
 * This enables multi-tenant institutes with different Moodle OIDC providers
 * per campus/branch.
 *
 * The configuration is keyed by branch_id, so an institute-level actor can
 * configure OIDC for any branch, while a branch actor only sees their own.
 *
 * @property int $id
 * @property int $branch_id
 * @property string|null $issuer
 * @property string|null $client_id
 * @property string|null $client_secret
 * @property string|null $redirect_uri
 * @property string|null $scope
 * @property int|null $token_expiry
 */
class BranchOidcConfig extends Model
{
    /** @use HasFactory<BranchOidcConfigFactory> */
    use HasFactory;

    protected $table = 'plt_branch_oidc_configs';

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'issuer',
        'client_id',
        'client_secret',
        'redirect_uri',
        'scope',
        'token_expiry',
    ];

    /** @var list<string> */
    protected $casts = [
        'token_expiry' => 'integer',
    ];

    /**
     * The branch this OIDC config belongs to.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}

/** @factory-class App\Modules\Platform\Database\Factories\BranchOidcConfigFactory */
