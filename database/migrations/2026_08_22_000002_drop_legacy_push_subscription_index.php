<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'push_subscriptions_user_id_updated_at_index';

    public function up(): void
    {
        if ($this->hasIndex()) {
            Schema::table('push_subscriptions', fn ($table) => $table->dropIndex(self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('push_subscriptions') && ! $this->hasIndex()) {
            Schema::table('push_subscriptions', fn ($table) => $table->index('updated_at', self::INDEX));
        }
    }

    private function hasIndex(): bool
    {
        if (! Schema::hasTable('push_subscriptions') || DB::getDriverName() !== 'mysql') {
            return false;
        }

        return DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'push_subscriptions')
            ->where('INDEX_NAME', self::INDEX)
            ->exists();
    }
};
