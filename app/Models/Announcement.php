<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class Announcement extends Model
{
    protected $fillable = ['title', 'body', 'link_url', 'link_label', 'roles', 'status', 'starts_at', 'ends_at'];

    protected $attributes = ['version' => 1];

    protected $casts = ['roles' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_read' => 'boolean'];

    /** Semua versi. Isi yang diubah harus dibaca ulang, jadi saring dengan pivot version. */
    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_receipts')->withPivot('version', 'accepted_at');
    }

    /** Pengumuman yang sedang tayang untuk peran pengguna, lengkap dengan tanda is_read. */
    public static function visibleTo(User $user): Collection
    {
        $now = now();

        return static::select('announcements.*')
            ->addSelect(['is_read' => DB::table('announcement_receipts')->selectRaw('1')
                ->whereColumn('announcement_id', 'announcements.id')
                ->whereColumn('announcement_receipts.version', 'announcements.version')
                ->where('user_id', $user->id)
                ->limit(1)])
            ->where('status', 'aktif')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->latest('id')
            ->get()
            ->filter(fn (self $item) => ! $item->roles || in_array($user->role, $item->roles, true))
            ->values();
    }
}
