<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branch OIDC Configuration (ROADMAP Phase 5, ADR-007 §3.5)
 *
 * Each branch can have its own OIDC client credentials for single sign-on.
 * This enables multi-tenant institutes with different Moodle OIDC providers
 * per campus/branch.
 *
 * The configuration is keyed by branch_id, so an institute-level actor can
 * configure OIDC for any branch, while a branch actor only sees their own.
 */

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plt_branch_oidc_configs', function (Blueprint $table): void
        {
            $table->id();

            // Branch this config belongs to (indexed for fast lookups)
            $table->foreignId('branch_id')
                ->constrained('plt_branches')
                ->unique(); // One config per branch

            // OIDC Issuer URL (Moodle site's OIDC provider base URL)
            $table->string('issuer')->nullable();

            // OIDC Client ID (registered with Moodle OIDC provider)
            $table->string('client_id')->nullable();

            // OIDC Client Secret (registered with Moodle OIDC provider)
            $table->string('client_secret')->nullable();

            // Redirect URI that Moodle must call after authentication
            $table->string('redirect_uri')->nullable();

            // Scope to request from the OIDC provider
            $table->string('scope')->nullable();

            // Token expiry in seconds
            $table->integer('token_expiry')->nullable();

            $table->timestamps();

            // Index for branch-level lookups
            $table->index(['branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plt_branch_oidc_configs');
    }
};
