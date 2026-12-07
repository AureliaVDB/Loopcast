<?php

namespace App\Services\Access;

use App\Models\Video;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Short-lived links to video files in the private MinIO bucket.
 *
 * The app talks to MinIO as http://minio:9000 (inside Docker), but the browser reaches it
 * through the DDEV router. A signed link is only valid for the host it was signed for, so the
 * link is signed with the public endpoint (AWS_PUBLIC_ENDPOINT). Nothing is sent to MinIO
 * to make the link. A copied link stops working after `minutes`.
 */
final class VideoUrls
{
    public const DISK = 's3';

    public function temporaryUrl(Video $video, int $minutes = 15): ?string
    {
        if ($video->storage_path === null) {
            return null;
        }

        return $this->publicSigner()->temporaryUrl($video->storage_path, now()->addMinutes($minutes));
    }

    private function publicSigner(): Filesystem
    {
        /** @var array<string, mixed> $config */
        $config = config('filesystems.disks.'.self::DISK);

        return Storage::build(['endpoint' => config('loopcast.video_public_endpoint'), 'use_path_style_endpoint' => true] + $config);
    }
}
