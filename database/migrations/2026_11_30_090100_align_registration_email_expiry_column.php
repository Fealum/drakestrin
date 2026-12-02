<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('valid_emails', 'validuntil') && ! Schema::hasColumn('valid_emails', 'valid_until')) {
            Schema::table('valid_emails', function (Blueprint $table) {
                $table->renameColumn('validuntil', 'valid_until');
            });
        }
    }

    public function down(): void
    {
        // Earlier releases already use valid_until, including databases normalized before this migration.
    }
};
