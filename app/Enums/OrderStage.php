<?php

namespace App\Enums;

enum OrderStage: int
{
    case Created = 1;
    case InProgress = 2;
    case Completed = 3;
    case Paid = 4;

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::InProgress => 'In Progress',
            self::Completed => 'Completed',
            self::Paid => 'Paid',
        };
    }

    public function next(): ?self
    {
        return self::tryFrom($this->value + 1);
    }

    public function previous(): ?self
    {
        return self::tryFrom($this->value - 1);
    }
}
