<?php

namespace App\Calling\Mobile;

use App\Models\Call;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Recordings for the phone's player. They are passed on through our own address, so where they are kept is never shown. */
class Recordings
{
    public const BARS = 62;

    private const MINUTES = 60;

    /** @return array<string, mixed> */
    public function link(Call $call): array
    {
        $until = now()->addMinutes(self::MINUTES);
        $waveform = $call->waveform ?? $this->draw($call);

        return [
            'url' => URL::temporarySignedRoute('mobile.recordings.play', $until, ['recording' => $call->id]),
            'expiresAt' => Format::moment($until),
            'contentType' => $this->type($call),
            'length' => (int) $call->duration_seconds,
            'waveform' => $waveform ?? array_fill(0, self::BARS, 0.4),
        ];
    }

    /** Passes the audio on, or just the part the player asked for. */
    public function play(Call $call, Request $request): StreamedResponse
    {
        $range = (string) $request->header('Range');
        $source = Http::withOptions(['stream' => true, 'read_timeout' => 30])->connectTimeout(10)->timeout(300)
            ->when(preg_match('/^bytes=\d*-\d*$/', $range) === 1, fn ($http) => $http->withHeaders(['Range' => $range]))
            ->get($call->recording_url);
        if ($source->status() === 416) {
            abort(416);
        }
        abort_unless($source->successful(), 404);

        $headers = array_filter([
            'Content-Type' => $this->type($call),
            'Accept-Ranges' => 'bytes',
            'Content-Length' => $source->header('Content-Length'),
            'Content-Range' => $source->header('Content-Range'),
            'Cache-Control' => 'private, max-age=3600',
        ]);
        $body = $source->toPsrResponse()->getBody();

        return response()->stream(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(16384);
                flush();
            }
        }, $source->status(), $headers);
    }

    private function type(Call $call): string
    {
        return match (strtolower(pathinfo((string) parse_url((string) $call->recording_url, PHP_URL_PATH), PATHINFO_EXTENSION))) {
            'mp3' => 'audio/mpeg',
            'm4a', 'mp4' => 'audio/mp4',
            'ogg' => 'audio/ogg',
            default => 'audio/wav',
        };
    }

    /**
     * The bars of the player, worked out from the sound the first time it is opened. Only plain WAV can be read
     * here; anything else gets even bars, and a failure never stops the recording from playing.
     *
     * @return list<float>|null
     */
    private function draw(Call $call): ?array
    {
        if ($this->type($call) !== 'audio/wav') {
            return null;
        }
        try {
            $bars = $this->bars(Http::withOptions(['stream' => true, 'read_timeout' => 10])->connectTimeout(5)->timeout(20)
                ->get($call->recording_url)->throw()->toPsrResponse()->getBody());
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        if ($bars) {
            $call->forceFill(['waveform' => $bars])->save();
        }

        return $bars;
    }

    /** @return list<float>|null the loudest moment in each of 62 equal parts, from 0 to 1 */
    private function bars(StreamInterface $sound): ?array
    {
        $riff = $this->take($sound, 12);
        if (! str_starts_with($riff, 'RIFF') || substr($riff, 8, 4) !== 'WAVE') {
            return null;
        }
        $format = null;
        while (strlen($head = $this->take($sound, 8)) === 8) {
            ['id' => $id, 'size' => $size] = unpack('a4id/Vsize', $head);
            if ($id === 'data') {
                break;
            }
            $chunk = $this->take($sound, min($size + $size % 2, 1 << 20));
            $format = $id === 'fmt ' ? unpack('vcoding/vchannels/Vrate/Vbytes/vblock/vbits', $chunk) : $format;
        }
        if (! $format || ($id ?? '') !== 'data' || ! in_array($format['coding'], [1, 0xFFFE], true) || $format['bits'] !== 16 || $size < self::BARS * 2) {
            return null;
        }

        $peaks = array_fill(0, self::BARS, 0);
        // One sample in sixteen is plenty for a drawing. The part read is kept even, as a sample is two bytes.
        for ($at = 0; $at < $size && ($part = $this->take($sound, min(65536, $size - $at))) !== ''; $at += strlen($part)) {
            for ($i = 0; $i + 1 < strlen($part); $i += 32) {
                $value = ord($part[$i]) | (ord($part[$i + 1]) << 8);
                $value = abs($value > 32767 ? $value - 65536 : $value);
                $bar = min(self::BARS - 1, intdiv(($at + $i) * self::BARS, $size));
                $peaks[$bar] = max($peaks[$bar], $value);
            }
        }
        $top = max($peaks);

        return $top > 0 ? array_map(fn (int $peak) => round($peak / $top, 2), $peaks) : null;
    }

    private function take(StreamInterface $stream, int $bytes): string
    {
        $read = '';
        while (strlen($read) < $bytes && ! $stream->eof()) {
            $read .= $stream->read($bytes - strlen($read));
        }

        return $read;
    }
}
