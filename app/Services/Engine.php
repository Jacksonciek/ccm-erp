<?php

namespace App\Services;

use App\Support\EngineDown;
use App\Support\RuleViolation;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/**
 * Jembatan ke mesin Rust: JSON masuk lewat stdin, JSON keluar lewat stdout.
 * Kode keluar 1 = ditolak aturan, selain itu = kerusakan teknis.
 */
class Engine
{
    private ?array $chart = null;

    /** @param  iterable<string>|array  $input  array dikirim sebagai JSON; iterable teks dialirkan apa adanya */
    public function run(string $command, array|\Traversable $input = [], array $args = [], int $timeout = 15): array
    {
        $process = new Process([config('ccm.engine'), $command, ...$args], timeout: $timeout);
        $process->setInput($input instanceof \Traversable ? $input : json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        try {
            $process->run();
        } catch (ExceptionInterface $e) {
            throw new EngineDown('Mesin akuntansi tidak menjawab.', previous: $e);
        }
        $out = json_decode($process->getOutput(), true);

        if ($process->getExitCode() === 1 && isset($out['error'])) {
            throw new RuleViolation($out['error']);
        }
        if (! $process->isSuccessful() || ! is_array($out)) {
            throw new EngineDown('Mesin akuntansi gagal: '.(trim($process->getErrorOutput()) ?: 'tidak ada keterangan').' ('.config('ccm.engine').')');
        }

        return $out;
    }

    /** Bagan akun dibaca dari Rust supaya hanya ada satu sumber. */
    private function chart(): array
    {
        return $this->chart ??= Cache::rememberForever('chart:'.@filemtime(config('ccm.engine')), fn () => $this->run('chart'));
    }

    /** @return array<string, array{code: string, name: string, type: string}> */
    public function accounts(): array
    {
        return array_column($this->chart()['accounts'], null, 'code');
    }

    public function account(string $code): string
    {
        return $this->accounts()[$code]['name'] ?? $code;
    }

    public function kind(string $kind): array
    {
        return $this->chart()['kinds'][$kind] ?? ['name' => $kind, 'prefix' => '??'];
    }

    public function templates(): array
    {
        return array_column($this->chart()['templates'], null, 'key');
    }
}
