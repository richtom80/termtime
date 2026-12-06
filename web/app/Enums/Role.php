<?php

namespace App\Enums;

enum Role: string
{
    case Individual = 'individual';
    case Project = 'project';
    case Accounting = 'accounting';
    case Admin = 'admin';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
