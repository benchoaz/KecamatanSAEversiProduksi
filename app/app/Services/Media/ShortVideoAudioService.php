<?php

namespace App\Services\Media;

/**
 * Menyusun perintah FFmpeg mixing audio dinamis (BGM offset, volume dB,
 * voice speed atempo, clip audio mode, auto-ducking sidechaincompress,
 * fade-out, dan loudnorm -16 LUFS). Mudah diuji unit tanpa mengeksekusi biner.
 */
class ShortVideoAudioService
{
    /**
     * @param  array<string, mixed>  $audioCfg
     * @return array<int, string>
     */
    public function buildFinalMuxCommand(
        string $silentConcatMp4,
        string $outputMp4,
        float $durationSec,
        array $audioCfg,
        ?string $bgmAbs = null,
        ?string $voiceAbs = null,
        ?string $assSubtitleAbs = null,
        bool $videoHasAudio = false
    ): array {
        $cmd = ['nice', '-n', '15', 'ffmpeg', '-y', '-hide_banner', '-loglevel', 'error', '-i', $silentConcatMp4];

        $inputIdx = 1;
        $bgmIdx = null;
        $voiceIdx = null;

        if ($bgmAbs && is_file($bgmAbs)) {
            $offset = max(0.0, (float) ($audioCfg['bgm_start_offset_sec'] ?? 0.0));
            $cmd[] = '-stream_loop';
            $cmd[] = '-1';
            if ($offset > 0.01) {
                $cmd[] = '-ss';
                $cmd[] = number_format($offset, 2, '.', '');
            }
            $cmd[] = '-i';
            $cmd[] = $bgmAbs;
            $bgmIdx = $inputIdx++;
        }

        if ($voiceAbs && is_file($voiceAbs)) {
            $cmd[] = '-i';
            $cmd[] = $voiceAbs;
            $voiceIdx = $inputIdx++;
        }

        $filters = [];
        $vMap = '0:v';

        if ($assSubtitleAbs && is_file($assSubtitleAbs)) {
            $escapedAss = str_replace(['\\', ':', "'"], ['\\\\', '\\:', "\\'"], $assSubtitleAbs);
            $filters[] = "[0:v]ass='{$escapedAss}'[vsub]";
            $vMap = '[vsub]';
        }

        $targetLufs = number_format((float) ($audioCfg['target_lufs'] ?? -16.0), 1, '.', '');
        $fadeOutSec = max(0.0, min(3.0, (float) ($audioCfg['fade_out_sec'] ?? 1.5)));
        $fadeStart = max(0.0, round($durationSec - $fadeOutSec, 2));
        $fadeClause = $fadeOutSec > 0.05 ? ",afade=t=out:st={$fadeStart}:d={$fadeOutSec}" : '';

        $clipMode = (string) ($audioCfg['clip_audio_mode'] ?? 'mute');
        $useClipAudio = $videoHasAudio && in_array($clipMode, ['ambient', 'full'], true);
        $clipVol = $clipMode === 'ambient' ? '0.15' : '1.00';

        $bgmVolDb = number_format(max(-28.0, min(-6.0, (float) ($audioCfg['bgm_volume_db'] ?? -14.0))), 1, '.', '');
        $voiceSpeed = max(0.85, min(1.20, (float) ($audioCfg['voice_speed'] ?? 1.0)));
        $ducking = (bool) ($audioCfg['ducking'] ?? true);

        $aMap = null;
        $mixLabels = [];

        if ($useClipAudio) {
            $filters[] = "[0:a]volume={$clipVol}[clipa]";
            $mixLabels[] = '[clipa]';
        }

        if ($voiceIdx !== null) {
            $speedPart = abs($voiceSpeed - 1.0) > 0.02 ? 'atempo='.number_format($voiceSpeed, 2, '.', '').',' : '';
            $filters[] = "[{$voiceIdx}:a]{$speedPart}aformat=sample_rates=44100:channel_layouts=stereo,volume=1.0[voa]";
        }

        if ($bgmIdx !== null) {
            $filters[] = "[{$bgmIdx}:a]aformat=sample_rates=44100:channel_layouts=stereo,atrim=0:{$durationSec},asetpts=PTS-STARTPTS,volume={$bgmVolDb}dB[bgma]";
        }

        if ($voiceIdx !== null && $bgmIdx !== null && $ducking) {
            $filters[] = '[voa]asplit=2[vo_sc][vo_mix]';
            $filters[] = '[bgma][vo_sc]sidechaincompress=threshold=0.03:ratio=6:attack=40:release=300[bgm_duck]';
            $inputs = array_merge($mixLabels, ['[bgm_duck]', '[vo_mix]']);
            $n = count($inputs);
            $filters[] = implode('', $inputs)."amix=inputs={$n}:duration=longest:dropout_transition=2,loudnorm=I={$targetLufs}:TP=-1.0:LRA=11{$fadeClause}[aout]";
            $aMap = '[aout]';
        } elseif ($voiceIdx !== null || $bgmIdx !== null || $useClipAudio) {
            if ($bgmIdx !== null) {
                $mixLabels[] = '[bgma]';
            }
            if ($voiceIdx !== null) {
                $mixLabels[] = '[voa]';
            }
            if (count($mixLabels) === 1) {
                $single = $mixLabels[0];
                $filters[] = "{$single}loudnorm=I={$targetLufs}:TP=-1.0:LRA=11{$fadeClause}[aout]";
            } else {
                $n = count($mixLabels);
                $filters[] = implode('', $mixLabels)."amix=inputs={$n}:duration=longest:dropout_transition=2,loudnorm=I={$targetLufs}:TP=-1.0:LRA=11{$fadeClause}[aout]";
            }
            $aMap = '[aout]';
        }

        if (! empty($filters)) {
            $cmd[] = '-filter_complex';
            $cmd[] = implode(';', $filters);
        }

        $cmd[] = '-map';
        $cmd[] = $vMap;

        if ($aMap !== null) {
            $cmd[] = '-map';
            $cmd[] = $aMap;
            $cmd[] = '-c:a';
            $cmd[] = 'aac';
            $cmd[] = '-b:a';
            $cmd[] = '128k';
            $cmd[] = '-ar';
            $cmd[] = '44100';
            $cmd[] = '-ac';
            $cmd[] = '2';
        } else {
            $cmd[] = '-an';
        }

        $videoCodecArgs = $vMap === '0:v'
            ? ['-c:v', 'copy']
            : ['-c:v', 'libx264', '-preset', 'veryfast', '-crf', '24', '-pix_fmt', 'yuv420p', '-threads', '1'];

        return array_merge($cmd, $videoCodecArgs, [
            '-t', number_format($durationSec, 2, '.', ''),
            '-movflags', '+faststart',
            $outputMp4,
        ]);
    }
}
