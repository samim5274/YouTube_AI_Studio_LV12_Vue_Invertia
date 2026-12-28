<?php

declare(strict_types=1);

namespace App\Services\Media;

/** Splits narration into short cues, timed in proportion to their length within the scene. */
final class SubtitleBuilder
{
    private const MAX_CHARS = 42;

    /** @return list<array{start: int, end: int, text: string}> */
    public function cues(string $narration, int $startMs, int $durationMs): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($narration), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if ($line !== '' && mb_strlen($line.' '.$word) > self::MAX_CHARS) {
                $lines[] = $line;
                $line = '';
            }
            $line = $line === '' ? $word : $line.' '.$word;
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        $total = max(1, array_sum(array_map(mb_strlen(...), $lines)));
        [$cues, $done] = [[], 0];
        foreach ($lines as $text) {
            $start = $startMs + intdiv($done * $durationMs, $total);
            $done += mb_strlen($text);
            $cues[] = ['start' => $start, 'end' => $startMs + intdiv($done * $durationMs, $total), 'text' => $text];
        }

        return $cues;
    }

    /** @param list<array{start: int, end: int, text: string}> $cues */
    public function toSrt(array $cues): string
    {
        $time = fn (int $ms): string => sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3_600_000), intdiv($ms, 60_000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);

        return implode("\n", array_map(
            fn (int $i, array $cue): string => ($i + 1)."\n{$time($cue['start'])} --> {$time($cue['end'])}\n".strip_tags($cue['text'])."\n",
            array_keys($cues), $cues,
        ));
    }
}
