<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class MobileSnapshotStatus
{
    public function hasSnapshot(): bool
    {
        return is_file($this->snapshotPath());
    }

    public function syncedAt(): ?CarbonImmutable
    {
        $path = $this->snapshotPath();

        if (! is_file($path)) {
            return null;
        }

        $timestamp = filemtime($path);

        return $timestamp === false ? null : CarbonImmutable::createFromTimestamp($timestamp);
    }

    private function snapshotPath(): string
    {
        return (string) config('mobile.sync.snapshot_path');
    }
}
