<?php

namespace App\Enums;

enum TeamRole: string
{
    case OWNER = 'owner';
    case ADMIN = 'admin';
    case MEMBER = 'member';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function tryFromPivot(?string $value): ?self
    {
        return $value !== null && $value !== '' ? self::tryFrom($value) : null;
    }

    public function label(): string
    {
        return match ($this) {
            self::OWNER => 'Owner',
            self::ADMIN => 'Admin',
            self::MEMBER => 'Member',
        };
    }

    public function arabicLabel(): string
    {
        return match ($this) {
            self::OWNER => 'مالك',
            self::ADMIN => 'مشرف',
            self::MEMBER => 'عضو',
        };
    }
}
