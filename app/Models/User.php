<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'username',
        'password',
        'nama_lengkap',
        'id_role',
        'status',
        'foto',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => 'integer',
        ];
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'id_role');
    }

    public function isOwner(): bool
    {
        return $this->role?->role === 'Owner';
    }

    public function hakAkses()
    {
        return $this->hasMany(HakAkses::class, 'id_user');
    }

    public function sewas()
    {
        return $this->hasMany(Sewa::class, 'id_users');
    }

    public function pengembalians()
    {
        return $this->hasMany(Pengembalian::class, 'id_user');
    }

    public function perawatans()
    {
        return $this->hasMany(Perawatan::class, 'id_user');
    }
}
