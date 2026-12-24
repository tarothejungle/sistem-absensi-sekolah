<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('push_subscriptions') || Schema::hasColumn('push_subscriptions', 'subscribable_type')) {
            return;
        }

        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->string('subscribable_type')->nullable()->after('id');
            $table->unsignedBigInteger('subscribable_id')->nullable()->after('subscribable_type');
        });

        DB::table('push_subscriptions')->update([
            'subscribable_type' => (new User)->getMorphClass(),
            'subscribable_id' => DB::raw('user_id'),
        ]);

        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->string('subscribable_type')->nullable(false)->change();
            $table->unsignedBigInteger('subscribable_id')->nullable(false)->change();
            $table->index(['subscribable_type', 'subscribable_id'], 'push_subscriptions_subscribable_morph_idx');
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('push_subscriptions', 'subscribable_type')) {
            return;
        }

        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->after('id');
        });

        DB::table('push_subscriptions')
            ->where('subscribable_type', (new User)->getMorphClass())
            ->update(['user_id' => DB::raw('subscribable_id')]);

        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->dropIndex('push_subscriptions_subscribable_morph_idx');
            $table->dropColumn(['subscribable_type', 'subscribable_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
