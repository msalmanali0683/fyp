<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Proposal PDFs, phase deliverables and session reports used to be stored on
 * the public disk, which made them downloadable by anyone with the link.
 * Move them to the private disk; they are now served only through
 * ProjectFileController / the report download endpoint after an access check.
 *
 * Paths stay the same, so no database rows change.
 */
return new class extends Migration
{
    private const DIRECTORIES = ['proposals', 'projects', 'session-repository'];

    public function up(): void
    {
        $this->move('public', config('fyp.private_disk', 'local'));
    }

    public function down(): void
    {
        $this->move(config('fyp.private_disk', 'local'), 'public');
    }

    private function move(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        $source = Storage::disk($from);
        $target = Storage::disk($to);

        foreach (self::DIRECTORIES as $directory) {
            if (! $source->exists($directory)) {
                continue;
            }

            foreach ($source->allFiles($directory) as $file) {
                if (! $target->exists($file)) {
                    $stream = $source->readStream($file);

                    if ($stream === null || $stream === false) {
                        continue;
                    }

                    $target->writeStream($file, $stream);

                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                if ($target->exists($file)) {
                    $source->delete($file);
                }
            }

            if ($source->allFiles($directory) === []) {
                $source->deleteDirectory($directory);
            }
        }
    }
};
