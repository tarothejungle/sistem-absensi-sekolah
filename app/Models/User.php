<?php

namespace App\Models;

use App\Support\PushEndpointValidator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable
{
    use HasPushSubscriptions, Notifiable;

    public const ATTENDANCE_ROLES = [
        'guru',
        'bendahara',
        'kepala_sekolah',
        'tenaga_kependidikan',
    ];

    // Catatan keamanan: 'role' dan 'status' sengaja TIDAK di-fillable agar tidak
    // pernah bisa diubah lewat mass-assignment (mis. $user->update($request->all())).
    // Keduanya hanya boleh diset eksplisit via forceFill() di endpoint admin.
    protected $fillable = ['username', 'name', 'email', 'profile_photo', 'instansi_mengajar', 'tempat_lahir', 'tanggal_lahir', 'pendidikan_terakhir', 'password', 'last_login'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['last_login' => 'datetime', 'password' => 'hashed'];

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function routeNotificationForWebPush(): Collection
    {
        $validator = app(PushEndpointValidator::class);

        return $this->pushSubscriptions->filter(function (PushSubscription $subscription) use ($validator): bool {
            try {
                $validator->validate($subscription->endpoint);

                return true;
            } catch (\Throwable $exception) {
                report($exception);

                return false;
            }
        });
    }

    public function hasAttendanceAccess(): bool
    {
        return in_array($this->role, self::ATTENDANCE_ROLES, true);
    }
}
