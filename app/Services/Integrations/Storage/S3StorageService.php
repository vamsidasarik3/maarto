<?php

namespace App\Services\Integrations\Storage;

use App\Services\Integrations\IntegrationLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class S3StorageService
{
    public const ALLOWED_IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    public const ALLOWED_DOC_MIMES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private readonly IntegrationLogger $logger)
    {
    }

    public function activeDisk(): string
    {
        return (string) config('integrations.s3.disk', config('filesystems.default', 'local'));
    }

    public function isS3Configured(): bool
    {
        return filled(config('integrations.s3.access_key_id'))
            && filled(config('integrations.s3.secret_access_key'))
            && filled(config('integrations.s3.bucket'))
            && filled(config('integrations.s3.region'));
    }

    public function uploadImage(UploadedFile $file, string $directory, bool $private = false): string
    {
        $maxKb = (int) config('integrations.s3.max_image_kb', 5120);
        $this->validateFile($file, self::ALLOWED_IMAGE_MIMES, $maxKb);

        return $this->store($file, $directory, $private ? 'private' : 'public');
    }

    public function uploadDocument(UploadedFile $file, string $directory): string
    {
        $maxKb = (int) config('integrations.s3.max_document_kb', 10240);
        $this->validateFile($file, self::ALLOWED_DOC_MIMES, $maxKb);

        // Documents are ALWAYS stored privately
        return $this->store($file, $directory, 'private');
    }

    public function temporaryUrl(string $path, int $minutes = 0): string
    {
        $ttl = $minutes > 0 ? $minutes : (int) config('integrations.s3.temp_url_minutes', 15);
        $diskName = $this->resolvePrivateDisk();

        if ($diskName === 's3') {
            return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes($ttl));
        }

        return URL::temporarySignedRoute('files.private.download', now()->addMinutes($ttl), [
            'path' => base64_encode($path),
        ]);
    }

    public function delete(string $path, bool $private = false): bool
    {
        $diskName = $private ? $this->resolvePrivateDisk() : $this->resolvePublicDisk();

        try {
            return Storage::disk($diskName)->delete($path);
        } catch (Throwable $e) {
            $this->logger->record('aws_s3', 'delete', 'failed', 0, null, null, $e->getMessage());

            return false;
        }
    }

    private function store(UploadedFile $file, string $directory, string $visibility): string
    {
        $diskName = $visibility === 'private' ? $this->resolvePrivateDisk() : $this->resolvePublicDisk();
        $safeDir = trim(preg_replace('/[^a-zA-Z0-9_\/-]/', '', $directory), '/');
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $filename = Str::uuid()->toString() . '.' . $ext;
        $started = microtime(true);

        try {
            $path = Storage::disk($diskName)->putFileAs($safeDir, $file, $filename, [
                'visibility' => $visibility,
            ]);
            if (! $path) {
                throw new InvalidArgumentException('Storage write returned empty path.');
            }
            $this->logger->record('aws_s3', 'upload_' . $visibility, 'success', (int) round((microtime(true) - $started) * 1000), null, null, null, ['disk' => $diskName]);

            return $path;
        } catch (Throwable $e) {
            $this->logger->record('aws_s3', 'upload_' . $visibility, 'failed', (int) round((microtime(true) - $started) * 1000), null, null, $e->getMessage(), ['disk' => $diskName]);
            throw $e;
        }
    }

    private function validateFile(UploadedFile $file, array $allowedMimes, int $maxKb): void
    {
        $sizeKb = (int) ceil(($file->getSize() ?: 0) / 1024);
        if ($sizeKb <= 0 || $sizeKb > $maxKb) {
            throw new InvalidArgumentException("File size must be between 1 KB and {$maxKb} KB.");
        }

        $mime = strtolower((string) $file->getMimeType());
        if (! in_array($mime, $allowedMimes, true)) {
            throw new InvalidArgumentException("Unsupported file type: {$mime}.");
        }
    }

    private function resolvePublicDisk(): string
    {
        return $this->activeDisk() === 's3' ? 's3' : 'public';
    }

    private function resolvePrivateDisk(): string
    {
        return $this->activeDisk() === 's3' ? 's3' : 'local';
    }
}
