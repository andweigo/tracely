<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\MimeTypeDetection\FinfoMimeTypeDetector;

/** Keeps uploaded files in the stored_files table. */
class DatabaseFiles implements FilesystemAdapter
{
    public function fileExists(string $path): bool
    {
        return $this->row($path)->exists();
    }

    public function directoryExists(string $path): bool
    {
        return DB::table('stored_files')->where('path', 'like', addcslashes($path, '%_\\').'/%')->exists();
    }

    public function write(string $path, string $contents, Config $config): void
    {
        DB::table('stored_files')->upsert([[
            'path' => $path,
            'contents' => $contents,
            'size' => strlen($contents),
            'mime_type' => (new FinfoMimeTypeDetector)->detectMimeType($path, $contents),
            'updated_at' => now(),
        ]], ['path']);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->write($path, (string) stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        return $this->row($path)->value('contents') ?? throw UnableToReadFile::fromLocation($path);
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        $this->row($path)->delete();
    }

    public function deleteDirectory(string $path): void
    {
        DB::table('stored_files')->where('path', 'like', addcslashes($path, '%_\\').'/%')->delete();
    }

    public function createDirectory(string $path, Config $config): void {}

    public function setVisibility(string $path, string $visibility): void {}

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, visibility: 'private');
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->attributes($path);
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->attributes($path);
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->attributes($path);
    }

    public function listContents(string $path, bool $deep): iterable
    {
        foreach (DB::table('stored_files')->where('path', 'like', addcslashes($path, '%_\\').'%')->pluck('path') as $file) {
            yield new FileAttributes($file);
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->row($source)->update(['path' => $destination]);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $this->write($destination, $this->read($source), $config);
    }

    private function row(string $path): Builder
    {
        return DB::table('stored_files')->where('path', $path);
    }

    private function attributes(string $path): FileAttributes
    {
        $row = $this->row($path)->first(['size', 'mime_type', 'updated_at'])
            ?? throw UnableToRetrieveMetadata::create($path, 'metadata', 'file not found');

        return new FileAttributes($path, (int) $row->size, 'private', strtotime($row->updated_at), $row->mime_type);
    }
}
