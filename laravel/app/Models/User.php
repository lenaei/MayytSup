<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    protected $fillable = ['name', 'password'];
    protected $hidden = ['password'];
    protected $attributes = ['is_admin' => false];
    protected $casts = [
        'password' => 'hashed',
        'is_admin' => 'boolean',
        'is_chat_moderator' => 'boolean',
        'suspended_at' => 'datetime',
        'chat_question_sent_at' => 'datetime',
        'chat_muted_until' => 'datetime',
        'chat_banned_at' => 'datetime',
    ];

    public function isChatStaff(): bool
    {
        return $this->is_admin || ($this->is_chat_moderator && $this->chat_banned_at === null);
    }

    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if ($user->wasChanged(['email', 'password'])) {
                DB::table('password_reset_tokens')->where('user_id', $user->getKey())->delete();
            }
        });
    }

    public function guideProgress(): HasMany
    {
        return $this->hasMany(GuideProgress::class);
    }
}
