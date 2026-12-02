<?php

namespace App\Services\Integrations\NestEngine;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin HTTP client around the NestEngine REST API (FastAPI service running
 * locally on the ERP host). The engine calculates true-shape nesting jobs
 * asynchronously — this client only creates jobs and proxies their status
 * and files; polling until "done" is the caller's job.
 *
 * Contract documented in the NestEngine README and docs/API-v2.md. v1
 * (mono-format) by default: each Laravel-side group carries a single sheet
 * size. v2 (multi-format stock) when remnants are offered next to the sheet.
 */
class NestEngineClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeout = 120,
    ) {}

    public static function fromConfig(): self
    {
        $url = config('services.nestengine.url');
        if (!$url) {
            throw new RuntimeException('NestEngine URL non configurée (NESTENGINE_URL).');
        }
        return new self(rtrim($url, '/'), (int) config('services.nestengine.timeout', 120));
    }

    /**
     * Create a v1 nesting job. Parts reference DXFs by path relative to the
     * engine's NEST_INPUTS_DIR — the caller must have written them there
     * before calling this method.
     *
     * @param array<int, array{id: string, qty: int, dxfFile: string, name?: string, color?: string}> $parts
     * @return string jobId
     */
    public function createJob(float $binW, float $binH, array $parts, array $config = [], int $maxSheets = 50): string
    {
        $payload = [
            'binW'      => $binW,
            'binH'      => $binH,
            'config'    => $config,
            'parts'     => $parts,
            'maxSheets' => $maxSheets,
        ];

        return $this->postJob('/jobs', $payload);
    }

    /**
     * Create a v2 nesting job on a multi-format stock. Each entry is
     * `{id, type, w, h, qty}` (`qty` null = unlimited); the engine never uses
     * more than `qty` of an entry and gives back its `id` in `files[].stockId`
     * and `result.stockConsumption[]`. Results are cutting patterns with a
     * `repeat` count, one DXF / SVG per pattern.
     *
     * @param array<int, array{id: string, type: string, w: float, h: float, qty: ?int}> $stock
     * @param array<int, array<string, mixed>> $parts same shape as createJob()
     * @return string jobId
     */
    public function createStockJob(array $stock, array $parts, array $config = [], int $maxSheets = 50): string
    {
        return $this->postJob('/v2/jobs', [
            'stock'     => array_values($stock),
            'config'    => $config,
            'parts'     => $parts,
            'maxSheets' => $maxSheets,
        ]);
    }

    private function postJob(string $path, array $payload): string
    {
        $response = Http::timeout($this->timeout)
            ->acceptJson()
            ->asJson()
            ->post($this->baseUrl.$path, $payload);

        if (!$response->successful()) {
            throw new RuntimeException(
                "NestEngine createJob failed (HTTP {$response->status()}): {$response->body()}"
            );
        }

        $jobId = $response->json('jobId');
        if (!is_string($jobId) || $jobId === '') {
            throw new RuntimeException('NestEngine: réponse createJob sans jobId.');
        }

        return $jobId;
    }

    /**
     * Whether the engine offers `POST /v2/jobs` (multi-format stock), added in
     * NestEngine 1.1.0. Read from /version (`apiVersion`); an engine without it
     * only knows the single-format v1.
     */
    public function supportsStockJobs(): bool
    {
        try {
            $response = Http::timeout(3)->acceptJson()->get($this->baseUrl.'/version');
        } catch (ConnectionException) {
            return false;
        }

        $version = $response->successful() ? $response->json('apiVersion') : null;

        return is_string($version)
            && preg_match('/^\d+(\.\d+)*$/', $version) === 1
            && version_compare($version, '1.1.0', '>=');
    }

    /**
     * Retrieve the current job meta. Status is one of pending / running /
     * done / error. When done, meta['result'] and meta['files'] are set.
     *
     * @return array<string, mixed>
     */
    public function getJob(string $jobId): array
    {
        $response = Http::timeout($this->timeout)
            ->acceptJson()
            ->get($this->baseUrl."/jobs/$jobId");

        if ($response->status() === 404) {
            throw new RuntimeException("NestEngine: job $jobId introuvable.");
        }
        if (!$response->successful()) {
            throw new RuntimeException(
                "NestEngine getJob failed (HTTP {$response->status()}): {$response->body()}"
            );
        }

        return $response->json();
    }

    /**
     * Fetch the SVG preview of sheet N (1-based). Returns the raw file body.
     */
    public function fetchSvg(string $jobId, int $sheet): string
    {
        return $this->fetchFile($jobId, $sheet, 'svg');
    }

    /**
     * Fetch the DXF of sheet N (1-based). Returns the raw file body.
     */
    public function fetchDxf(string $jobId, int $sheet): string
    {
        return $this->fetchFile($jobId, $sheet, 'dxf');
    }

    private function fetchFile(string $jobId, int $sheet, string $ext): string
    {
        $response = Http::timeout($this->timeout)
            ->get($this->baseUrl."/jobs/$jobId/$ext/$sheet");

        if (!$response->successful()) {
            throw new RuntimeException(
                "NestEngine fetch $ext#$sheet failed (HTTP {$response->status()})"
            );
        }
        return $response->body();
    }

    /**
     * Whether the engine reads SVG parts (`svgFile`). Read from /version
     * (`inputFormats`); an older engine has no such list, reads DXF only, and
     * would reject the whole job on an unknown `svgFile` part.
     */
    public function supportsSvg(): bool
    {
        try {
            $response = Http::timeout(3)->acceptJson()->get($this->baseUrl.'/version');
        } catch (ConnectionException) {
            return false;
        }

        return $response->successful()
            && in_array('svg', (array) $response->json('inputFormats', []), true);
    }

    /**
     * Poll /healthz — used at startup to decide if the toggle is actionable.
     */
    public function isReachable(): bool
    {
        try {
            $response = Http::timeout(3)->get($this->baseUrl.'/healthz');
            return $response->successful();
        } catch (ConnectionException) {
            return false;
        }
    }
}
