<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `group_user` ENGINE=InnoDB');
        DB::statement('ALTER TABLE `valid_emails` ENGINE=InnoDB');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `valid_emails` ENGINE=MyISAM');
        DB::statement('ALTER TABLE `group_user` ENGINE=MyISAM');
    }
};
