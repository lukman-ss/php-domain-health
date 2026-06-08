<?php

declare(strict_types=1);

namespace LukmanSs\PhpDomainHealth\Results;

enum CheckStatus: string
{
    case Ok = 'ok';
    case Info = 'info';
    case Warn = 'warn';
    case Fail = 'fail';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'OK',
            self::Info => 'INFO',
            self::Warn => 'WARN',
            self::Fail => 'FAIL',
        };
    }
}
