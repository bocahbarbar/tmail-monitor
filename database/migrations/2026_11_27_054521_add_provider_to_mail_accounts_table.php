<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_accounts', function (Blueprint $table) {
            // 'tempmail' = temp-mail.io (default lama)
            // 'cloudflare' = Cloud Mail Flare (@elnusatour.id)
            $table->string('provider', 20)->default('tempmail')->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->dropColumn('provider');
        });
    }
};
