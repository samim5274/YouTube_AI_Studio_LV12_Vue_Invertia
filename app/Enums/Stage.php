<?php

declare(strict_types=1);

namespace App\Enums;

/** Production stages, in execution order. */
enum Stage: string
{
    case Research = 'research';
    case Script = 'script';
    case Voice = 'voice';
    case Visuals = 'visuals';
    case Render = 'render';
    case Thumbnail = 'thumbnail';
    case Metadata = 'metadata';
    case Quality = 'quality';
    case Publish = 'publish';
    case Confirm = 'confirm';

    public function queue(): string
    {
        return match ($this) {
            self::Research => 'research',
            self::Script, self::Metadata, self::Quality => 'script',
            self::Voice => 'voice',
            self::Visuals, self::Thumbnail => 'video',
            self::Render => 'render',
            self::Publish, self::Confirm => 'publishing',
        };
    }

    public function timeout(): int
    {
        return match ($this) {
            self::Render, self::Publish => 3600,
            self::Visuals => 1800,
            self::Voice => 900,
            default => 300,
        };
    }

    public function next(): ?self
    {
        $cases = self::cases();

        return $cases[array_search($this, $cases, true) + 1] ?? null;
    }

    public function isAfter(self $other): bool
    {
        $cases = self::cases();

        return array_search($this, $cases, true) > array_search($other, $cases, true);
    }
}
