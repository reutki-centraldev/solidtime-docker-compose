<?php

declare(strict_types=1);

namespace Extensions\Invoicing\App\Service;

use App\Support\Base64File;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/**
 * Stores the seller logos of the invoice settings and of the invoices (snapshots) on the public disk.
 */
class InvoiceLogoStorage
{
    public function disk(): Filesystem
    {
        return Storage::disk((string) config('filesystems.public'));
    }

    /**
     * Stores a base64 encoded image (validated with App\Rules\Base64ImageRule) and returns the path.
     */
    public function storeBase64(string $organizationId, string $base64): string
    {
        $decoded = Base64File::decode($base64);
        if ($decoded === null) {
            throw new LogicException('Invalid base64 image, the input should have been validated');
        }
        $extension = Base64File::extension($decoded['mime_type']) ?? 'png';
        $path = $this->folder($organizationId).'/'.Str::uuid().'.'.$extension;
        $this->disk()->put($path, $decoded['data'], 'public');

        return $path;
    }

    /**
     * Copies a stored logo (for example the logo of the settings into an invoice snapshot).
     */
    public function copy(string $organizationId, ?string $path): ?string
    {
        if ($path === null || ! $this->disk()->exists($path)) {
            return null;
        }
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $newPath = $this->folder($organizationId).'/'.Str::uuid().($extension !== '' ? '.'.$extension : '');
        $this->disk()->copy($path, $newPath);

        return $newPath;
    }

    public function delete(?string $path): void
    {
        if ($path !== null) {
            $this->disk()->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        return $this->disk()->url($path);
    }

    /**
     * Logo as data URI, used to embed the logo into the PDF without the renderer having to fetch it.
     */
    public function dataUri(?string $path): ?string
    {
        if ($path === null || ! $this->disk()->exists($path)) {
            return null;
        }
        $content = $this->disk()->get($path);
        if ($content === null) {
            return null;
        }
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);

        return 'data:'.($mimeType !== false ? $mimeType : 'image/png').';base64,'.base64_encode($content);
    }

    public function folder(string $organizationId): string
    {
        return 'invoice-logos/'.$organizationId;
    }
}
