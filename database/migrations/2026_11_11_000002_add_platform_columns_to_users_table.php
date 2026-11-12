<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('branch_id')
                ->nullable()
                ->after('id')
                ->constrained('plt_branches')
                ->restrictOnDelete();

            $table->string('status', 20)->default('active')->after('password');
            $table->string('locale', 10)->default('en')->after('status');
            $table->string('timezone', 64)->nullable()->after('locale');

            // Owned and encrypted by Filament's TOTP multi-factor provider.
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();

            $table->timestampTz('last_login_at')->nullable();

            $table->index(['status']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['branch_id']);
            $table->dropIndex(['status']);
            $table->dropIndex(['branch_id', 'status']);
            $table->dropColumn([
                'branch_id',
                'status',
                'locale',
                'timezone',
                'app_authentication_secret',
                'app_authentication_recovery_codes',
                'last_login_at',
            ]);
        });
    }
};
