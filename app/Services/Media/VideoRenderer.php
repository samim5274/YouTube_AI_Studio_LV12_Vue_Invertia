<?php

declare(strict_types=1);

namespace App\Services\Media;

use Closure;

/** Turns narrated scenes into one finished MP4: scene clips, join, then subtitles and loudness. */
final class VideoRenderer
{
    private const FPS = 30;

    private const PAUSE_MS = 350;

    public function __construct(private readonly FFmpeg $ffmpeg, private readonly SubtitleBuilder $subtitles) {}

    /**
     * @param  list<array{audio: string, visual: string, is_video: bool, narration: string, duration_ms: int}>  $scenes
     * @param  Closure(int): void  $progress  percentage, also used as a heartbeat
     * @return array{video: string, subtitles: string}
     */
    public function render(array $scenes, bool $portrait, bool $burnSubtitles, string $workDir, Closure $progress): array
    {
        [$width, $height] = $portrait ? [1080, 1920] : [1920, 1080];
        [$list, $cues, $offset] = ['', [], 0];
        $percent = 0;
        $beat = function () use ($progress, &$percent): void {
            $progress($percent);
        };

        foreach ($scenes as $i => $scene) {
            $length = $scene['duration_ms'] + self::PAUSE_MS;
            $seconds = number_format($length / 1000, 3, '.', '');
            $frames = (int) ceil($length / 1000 * self::FPS);
            // Images drift slowly in alternating directions; clips loop to fill the narration.
            $zoom = $i % 2 === 0 ? "1+0.12*on/{$frames}" : "1.12-0.12*on/{$frames}";
            $filter = $scene['is_video']
                ? "scale={$width}:{$height}:force_original_aspect_ratio=increase,crop={$width}:{$height},fps=".self::FPS.',setsar=1,format=yuv420p'
                : 'scale='.($width * 2).':'.($height * 2).':force_original_aspect_ratio=increase,crop='.($width * 2).':'.($height * 2)
                    .",zoompan=z='{$zoom}':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d={$frames}:s={$width}x{$height}:fps=".self::FPS.',setsar=1,format=yuv420p';

            $this->ffmpeg->run([
                ...($scene['is_video'] ? ['-stream_loop', '-1'] : []), '-i', $scene['visual'], '-i', $scene['audio'],
                '-map', '0:v:0', '-map', '1:a:0', '-vf', $filter, '-af', 'aresample=44100,apad', '-t', $seconds,
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-c:a', 'aac', '-b:a', '192k', '-ac', '2', "scene{$i}.mp4",
            ], $workDir, 900, $beat);

            $list .= "file 'scene{$i}.mp4'\n";
            array_push($cues, ...$this->subtitles->cues($scene['narration'], $offset, $scene['duration_ms']));
            $offset += $length;
            $percent = (int) (($i + 1) / count($scenes) * 70);
            $progress($percent);
        }

        file_put_contents($workDir.'/list.txt', $list);
        file_put_contents($workDir.'/subtitles.srt', $this->subtitles->toSrt($cues));
        $this->ffmpeg->run(['-f', 'concat', '-safe', '1', '-i', 'list.txt', '-c', 'copy', 'joined.mp4'], $workDir, 900, $beat);
        $progress(75);

        // FFmpeg runs inside the work directory, so the filter needs no path escaping.
        $style = 'FontName='.preg_replace('/[^A-Za-z0-9 ]/', '', (string) config('automation.subtitle_font')).',FontSize='.($portrait ? 11 : 18).',Outline=2,Shadow=0,Alignment=2,MarginV='.($portrait ? 70 : 24);
        $this->ffmpeg->run([
            '-i', 'joined.mp4', ...($burnSubtitles ? ['-vf', "subtitles=subtitles.srt:force_style='{$style}'"] : []),
            '-af', 'loudnorm=I=-14:TP=-1.5:LRA=11', '-c:v', ...($burnSubtitles ? ['libx264', '-preset', 'veryfast', '-crf', '20', '-pix_fmt', 'yuv420p'] : ['copy']),
            '-c:a', 'aac', '-b:a', '192k', '-ar', '48000', '-movflags', '+faststart', 'final.mp4',
        ], $workDir, 1800, $beat);
        $progress(95);

        return ['video' => $workDir.'/final.mp4', 'subtitles' => $workDir.'/subtitles.srt'];
    }
}
